<?php

namespace App\Services\Recon;

use App\Exceptions\ForbiddenAction;
use App\Models\ApprovalRequest;
use App\Models\Category;
use App\Models\Expense;
use App\Models\Invoice;
use App\Models\ReconciliationMatch;
use App\Models\Transaction;
use App\Services\AuditService;
use App\Services\InvoiceService;
use App\Services\PeriodService;
use App\Services\TransactionService;
use App\Tenancy\CurrentBusiness;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class ReconciliationService
{
    public function __construct(private AuditService $audit, private InvoiceService $invoices, private PeriodService $periods, private TransactionService $tx, private CurrentBusiness $cur) {}

    /**
     * Score candidates for every unmatched transaction and store proposals (>= threshold).
     * Never confirms anything by itself. Returns number of transactions moved to needs_review.
     */
    public function scan(?int $limit = null): int
    {
        $txs = Transaction::where('recon_state', 'unmatched')->whereNull('transfer_group')->whereNull('reverses_id')->where('kind', '!=', 'reversal')
            ->whereDoesntHave('reversal')->orderBy('posted_on')->when($limit, fn ($q) => $q->limit($limit))->get();
        if ($txs->isEmpty()) {
            return 0;
        }
        $invoices = Invoice::with('customer')->whereIn('status', ['sent', 'part_paid'])->get()->map(fn ($i) => [$i, $i->outstandingMinor()])->filter(fn ($p) => $p[1] > 0);
        $expenses = Expense::whereNull('voided_at')->get();
        $matchedExpenseIds = ReconciliationMatch::where('target_type', 'expense')->where('state', 'confirmed')->pluck('target_id')->flip();
        $moved = 0;
        $auto = 0;
        $catKinds = \App\Models\Category::pluck('kind', 'id')->all();
        $now = now()->toDateTimeString();
        $skip = ReconciliationMatch::whereIn('state', ['proposed', 'pending_approval', 'rejected'])->pluck('transaction_id')->flip();
        // same account + amount + date buckets for duplicate detection (in memory)
        $buckets = [];
        foreach (Transaction::whereNull('transfer_group')->where('kind', '!=', 'reversal')->whereNull('reverses_id')->whereDoesntHave('reversal')->get(['id', 'account_id', 'amount_minor', 'posted_on', 'description', 'reference']) as $o) {
            $buckets[$o->account_id.'|'.$o->amount_minor.'|'.$o->posted_on->toDateString()][] = $o;
        }
        foreach ($txs as $t) {
            if (isset($skip[$t->id])) {
                continue;
            }
            $cands = [];
            if ($t->amount_minor > 0) {
                foreach ($invoices as [$inv, $out]) {
                    $s = Scorer::invoice($t, $inv, $out, $inv->customer->name);
                    if ($s['score'] >= Scorer::THRESHOLD) {
                        $cands[] = ['invoice', $inv->id] + [2 => $s];
                    }
                }
            } else {
                foreach ($expenses as $e) {
                    if (isset($matchedExpenseIds[$e->id]) || abs($t->amount_minor) !== $e->amount_minor && Scorer::nameSimilarity($e->vendor, $t->description) < 0.5) {
                        continue;
                    }
                    $s = Scorer::expense($t, $e);
                    if ($s['score'] >= Scorer::THRESHOLD) {
                        $cands[] = ['expense', $e->id, $s];
                    }
                }
            }
            foreach (array_filter($buckets[$t->account_id.'|'.$t->amount_minor.'|'.$t->posted_on->toDateString()] ?? [], fn ($o) => $o->id < $t->id) as $o) {
                $s = Scorer::duplicate($t, $o);
                if ($s['score'] >= 70) {
                    $cands[] = ['transaction', $o->id, $s];
                }
            }
            if (! $cands && $t->category_source === 'rule' && isset($catKinds[$t->category_id]) && (($catKinds[$t->category_id] === 'income' && $t->amount_minor > 0) || ($catKinds[$t->category_id] === 'expense' && $t->amount_minor < 0))) {
                // Routine line classified by a user-visible rule, with no invoice/receipt candidate: resolved by rule (labelled, undoable).
                DB::table('reconciliation_matches')->insert(['business_id' => $this->cur->id(), 'transaction_id' => $t->id, 'target_type' => 'rule', 'target_id' => 0, 'score' => 0, 'breakdown' => json_encode([['key' => 'rule', 'label' => 'Resolved by categorisation rule; no invoice, receipt or duplicate candidate found', 'points' => 0, 'max' => 0, 'status' => 'warn', 'note' => 'auto']]), 'state' => 'confirmed', 'note' => 'auto: rule', 'decided_at' => $now, 'created_at' => $now, 'updated_at' => $now]);
                DB::table('transactions')->where('id', $t->id)->where('business_id', $this->cur->id())->update(['recon_state' => 'matched']);
                $auto++;

                continue;
            }
            usort($cands, fn ($a, $b) => $b[2]['score'] <=> $a[2]['score']);
            foreach (array_slice($cands, 0, 3) as [$type, $id, $s]) {
                DB::table('reconciliation_matches')->insert(['business_id' => $this->cur->id(), 'transaction_id' => $t->id, 'target_type' => $type, 'target_id' => $id, 'score' => $s['score'], 'breakdown' => json_encode($s['breakdown']), 'state' => 'proposed', 'created_at' => $now, 'updated_at' => $now]);
            }
            if ($cands) {
                $this->tx->setReconState($t, 'needs_review');
                $moved++;
            }
        }
        $this->audit->record('reconcile.scanned', null, null, ['needs_review' => $moved, 'resolved_by_rule' => $auto, 'examined' => $txs->count()]);

        return $moved;
    }

    /** Confirm (accountant/owner) or request approval (bookkeeper). */
    public function confirm(ReconciliationMatch $m, ?int $amountMinor = null): ReconciliationMatch|ApprovalRequest
    {
        if ($this->cur->can('reconcile.approve')) {
            return $this->execute($m, $amountMinor);
        }
        if ($this->cur->can('reconcile.propose')) {
            if ($m->state !== 'proposed') {
                throw new InvalidArgumentException('This match is not awaiting a decision.');
            }
            $m->update(['state' => 'pending_approval']);
            $req = ApprovalRequest::create(['type' => 'match', 'payload' => ['match_id' => $m->id, 'amount_minor' => $amountMinor], 'requested_by' => $this->cur->user()->id, 'reason' => 'Bookkeeper proposes this match']);
            $this->audit->record('reconcile.approval_requested', $m, null, ['approval_id' => $req->id]);

            return $req;
        }
        throw new ForbiddenAction('Your role cannot reconcile.');
    }

    public function decideApproval(ApprovalRequest $req, bool $approve, string $note): ApprovalRequest
    {
        if (! $this->cur->can('approvals.decide.match')) {
            throw new ForbiddenAction('Only an accountant or owner can approve matches.');
        }
        if ($req->type !== 'match' || $req->status !== 'pending') {
            throw new InvalidArgumentException('Request is not pending.');
        }
        DB::transaction(function () use ($req, $approve, $note) {
            $m = ReconciliationMatch::findOrFail($req->payload['match_id']);
            if ($approve) {
                $m->update(['state' => 'proposed']);
                $this->execute($m, $req->payload['amount_minor'] ?? null);
            } else {
                $m->update(['state' => 'proposed']);
            }
            $req->update(['status' => $approve ? 'approved' : 'declined', 'decided_by' => $this->cur->user()->id, 'decided_at' => now(), 'decision_note' => $note]);
            $this->audit->record($approve ? 'approval.approved' : 'approval.declined', $req, null, null, $note);
        });

        return $req;
    }

    private function execute(ReconciliationMatch $m, ?int $amountMinor): ReconciliationMatch
    {
        if (! in_array($m->state, ['proposed', 'pending_approval'], true)) {
            throw new InvalidArgumentException('This match is not awaiting a decision.');
        }
        $t = $m->transaction;
        $this->periods->assertOpen($t->posted_on);

        return DB::transaction(function () use ($m, $t, $amountMinor) {
            if ($m->target_type === 'invoice') {
                $inv = Invoice::findOrFail($m->target_id);
                $alloc = $amountMinor ?? min($t->amount_minor, $inv->outstandingMinor());
                $this->invoices->allocate($t, $inv, $alloc, 'Reconciled via match #'.$m->id);
            } elseif ($m->target_type === 'expense') {
                if (ReconciliationMatch::where('target_type', 'expense')->where('target_id', $m->target_id)->where('state', 'confirmed')->exists()) {
                    throw new InvalidArgumentException('This expense is already matched to another payment.');
                }
            }
            $m->update(['state' => 'confirmed', 'decided_by' => $this->cur->user()->id, 'decided_at' => now()]);
            ReconciliationMatch::where('transaction_id', $t->id)->where('id', '!=', $m->id)->whereIn('state', ['proposed', 'pending_approval'])->update(['state' => 'rejected', 'note' => 'Another candidate was confirmed', 'decided_at' => now()]);
            $this->tx->setReconState($t, 'matched', 'Confirmed match #'.$m->id);
            $this->audit->record('reconcile.confirmed', $m, null, ['target' => $m->target_type.'#'.$m->target_id, 'score' => $m->score]);

            return $m->fresh();
        });
    }

    /** "Not a match" / "genuine second payment": rejects the proposal; the statement line is never changed. */
    public function reject(ReconciliationMatch $m, ?string $note = null): void
    {
        if (! $this->cur->can('reconcile.propose')) {
            throw new ForbiddenAction('Your role cannot reconcile.');
        }
        if (! in_array($m->state, ['proposed', 'pending_approval'], true)) {
            throw new InvalidArgumentException('This match is not awaiting a decision.');
        }
        $m->update(['state' => 'rejected', 'decided_by' => $this->cur->user()->id, 'decided_at' => now(), 'note' => $note]);
        $t = $m->transaction;
        $open = ReconciliationMatch::where('transaction_id', $t->id)->whereIn('state', ['proposed', 'pending_approval'])->exists();
        if (! $open) {
            $this->tx->setReconState($t, 'unmatched', 'All proposals rejected');
        }
        $this->audit->record('reconcile.rejected', $m, null, null, $note);
    }

    /** Undo-by-reversal: confirmed match -> undone; allocations reversed by negative rows. */
    public function undo(ReconciliationMatch $m, string $reason): void
    {
        if (! $this->cur->can('reconcile.approve')) {
            throw new ForbiddenAction('Only an accountant or owner can undo a confirmed match.');
        }
        if ($m->state !== 'confirmed') {
            throw new InvalidArgumentException('Only confirmed matches can be undone.');
        }
        if (mb_strlen(trim($reason)) < 8) {
            throw new InvalidArgumentException('A reason of at least 8 characters is required.');
        }
        $t = $m->transaction;
        $this->periods->assertOpen($t->posted_on);
        DB::transaction(function () use ($m, $t, $reason) {
            if ($m->target_type === 'invoice') {
                $this->invoices->unallocate($t, Invoice::find($m->target_id), $reason);
            }
            $m->update(['state' => 'undone', 'note' => $reason, 'decided_at' => now(), 'decided_by' => $this->cur->user()->id]);
            $this->tx->setReconState($t, 'unmatched', $reason);
            $this->audit->record('reconcile.undone', $m, null, null, $reason);
        });
    }

    /** Manual classification for an unmatched line: e.g. cash sale / owner top-up. Statement line unchanged. */
    public function classify(Transaction $t, Category $cat, string $note): void
    {
        if (! $this->cur->can('reconcile.approve')) {
            throw new ForbiddenAction('Only an accountant or owner can resolve an unmatched line.');
        }
        $this->periods->assertOpen($t->posted_on);
        DB::transaction(function () use ($t, $cat, $note) {
            $this->tx->categorise($t, $cat, true, $note);
            $m = ReconciliationMatch::create(['transaction_id' => $t->id, 'target_type' => 'manual', 'target_id' => 0, 'score' => 100, 'breakdown' => [['key' => 'manual', 'label' => $note, 'points' => 100, 'max' => 100, 'status' => 'ok', 'note' => '']], 'state' => 'confirmed', 'decided_by' => $this->cur->user()->id, 'decided_at' => now(), 'note' => $note]);
            $this->tx->setReconState($t, 'matched', $note);
            $this->audit->record('reconcile.manual', $m, null, ['category' => $cat->name], $note);
        });
    }

    /** Manual link of an unmatched payment to a chosen invoice (validated). */
    public function linkInvoice(Transaction $t, Invoice $inv, int $amountMinor): ReconciliationMatch
    {
        if (! $this->cur->can('reconcile.approve')) {
            throw new ForbiddenAction('Only an accountant or owner can link an invoice.');
        }
        $this->periods->assertOpen($t->posted_on);

        return DB::transaction(function () use ($t, $inv, $amountMinor) {
            ReconciliationMatch::where('transaction_id', $t->id)->whereIn('state', ['proposed', 'pending_approval'])->update(['state' => 'rejected', 'note' => 'Replaced by manual link']);
            $this->invoices->allocate($t, $inv, $amountMinor, 'Manual link');
            $m = ReconciliationMatch::create(['transaction_id' => $t->id, 'target_type' => 'invoice', 'target_id' => $inv->id, 'score' => 100, 'breakdown' => [['key' => 'manual', 'label' => 'Linked manually by a person', 'points' => 100, 'max' => 100, 'status' => 'ok', 'note' => '']], 'state' => 'confirmed', 'decided_by' => $this->cur->user()->id, 'decided_at' => now()]);
            $this->tx->setReconState($t, 'matched', 'Manual link to '.$inv->number);
            $this->audit->record('reconcile.manual_link', $m, null, ['invoice' => $inv->number, 'amount_minor' => $amountMinor]);

            return $m;
        });
    }

    /** Confirm a duplicate flag: post a reversal for the later row. */
    public function flagDuplicate(ReconciliationMatch $m, string $reason): void
    {
        if ($m->target_type !== 'transaction') {
            throw new InvalidArgumentException('Not a duplicate proposal.');
        }
        DB::transaction(function () use ($m, $reason) {
            $this->tx->reverse($m->transaction, 'Duplicate of #'.$m->target_id.': '.$reason);
            $m->update(['state' => 'confirmed', 'decided_by' => $this->cur->user()->id, 'decided_at' => now(), 'note' => 'Flagged duplicate: '.$reason]);
            $this->tx->setReconState($m->transaction, 'matched', 'Flagged duplicate');
            $this->audit->record('reconcile.duplicate_flagged', $m, null, null, $reason);
        });
    }
}
