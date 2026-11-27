<?php

namespace App\Services;

use App\Exceptions\ForbiddenAction;
use App\Models\Account;
use App\Models\ApprovalRequest;
use App\Models\Category;
use App\Models\PaymentAllocation;
use App\Models\Transaction;
use App\Tenancy\CurrentBusiness;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class TransactionService
{
    public function __construct(private AuditService $audit, private PeriodService $periods, private CurrentBusiness $cur, private Categoriser $cat) {}

    public static function fingerprint(int $accountId, string $date, int $amountMinor, string $description, ?string $reference, int $ordinal = 0): string
    {
        $norm = preg_replace('/\s+/', ' ', mb_strtolower(trim($description)));

        return sha1(implode('|', [$accountId, $date, $amountMinor, $norm, mb_strtolower(trim((string) $reference)), $ordinal]));
    }

    /** Cash-book entry (manual). */
    public function recordCash(Account $account, string $date, int $amountMinor, string $description, ?int $categoryId = null, ?string $reference = null): Transaction
    {
        $this->must('transactions.cash');
        if ($amountMinor === 0) {
            throw new InvalidArgumentException('Amount cannot be zero.');
        }
        if (trim($description) === '') {
            throw new InvalidArgumentException('Description is required.');
        }
        $this->periods->assertOpen($date);

        return DB::transaction(function () use ($account, $date, $amountMinor, $description, $categoryId, $reference) {
            $t = Transaction::create([
                'account_id' => $account->id, 'posted_on' => $date, 'description' => $description, 'reference' => $reference,
                'amount_minor' => $amountMinor, 'currency' => $account->currency, 'kind' => 'cash',
                'category_id' => $categoryId, 'category_source' => $categoryId ? 'user' : null,
                'fingerprint' => self::fingerprint($account->id, $date, $amountMinor, $description, $reference, random_int(1, PHP_INT_MAX) % 1000000),
                'origin' => 'user-submitted', 'created_by' => $this->cur->user()?->id,
            ]);
            $this->audit->record('transaction.created', $t, null, ['amount_minor' => $amountMinor, 'kind' => 'cash']);

            return $t;
        });
    }

    /** Change category (metadata) — audited, period-locked, optionally trains a rule. */
    public function categorise(Transaction $t, Category $category, bool $learn = true, ?string $reason = null): Transaction
    {
        $this->must('transactions.categorise');
        $this->periods->assertOpen($t->posted_on);
        $before = ['category_id' => $t->category_id, 'category_source' => $t->category_source];
        $t->update(['category_id' => $category->id, 'category_source' => 'user']);
        $this->audit->record('transaction.categorised', $t, $before, ['category_id' => $category->id], $reason);
        if ($learn) {
            $rule = $this->cat->learn($t, $category);
            if ($rule) {
                $this->audit->record('rule.learned', $rule, null, ['pattern' => $rule->pattern, 'category_id' => $category->id]);
            }
        }

        return $t;
    }

    /** Reversing entry: dated today (open period), opposite amount, same category. Original is untouched. */
    public function reverse(Transaction $t, string $reason, ?string $postedOn = null): Transaction
    {
        $this->must('transactions.correct');
        $this->requireReason($reason);
        if ($t->reverses_id !== null) {
            throw new InvalidArgumentException('A reversal cannot itself be reversed; post a new correction.');
        }
        if ($t->isReversed()) {
            throw new InvalidArgumentException('Transaction is already reversed.');
        }
        if ((int) PaymentAllocation::where('transaction_id', $t->id)->sum('amount_minor') !== 0) {
            throw new InvalidArgumentException('This payment is allocated to an invoice. Undo the match first.');
        }
        $date = $postedOn ?? now()->toDateString();
        $this->periods->assertOpen($date);

        return DB::transaction(function () use ($t, $reason, $date) {
            $r = Transaction::create([
                'account_id' => $t->account_id, 'posted_on' => $date, 'description' => 'REVERSAL of #'.$t->id.': '.$t->description,
                'reference' => $t->reference, 'amount_minor' => -$t->amount_minor, 'currency' => $t->currency, 'kind' => 'reversal',
                'reverses_id' => $t->id, 'category_id' => $t->category_id, 'category_source' => 'user', 'recon_state' => 'matched',
                'fingerprint' => self::fingerprint($t->account_id, $date, -$t->amount_minor, 'reversal '.$t->id, null),
                'origin' => $t->origin, 'created_by' => $this->cur->user()?->id,
            ]);
            $this->audit->record('transaction.reversed', $t, null, ['reversal_id' => $r->id], $reason);

            return $r;
        });
    }

    /** Correct = reverse + post replacement with new values (full chain kept). */
    public function correct(Transaction $t, array $changes, string $reason, bool $approved = false): Transaction|ApprovalRequest
    {
        $this->must('transactions.correct');
        $this->requireReason($reason);
        $delta = abs((int) ($changes['amount_minor'] ?? $t->amount_minor) - $t->amount_minor);
        if (! $approved && $delta > config('approvals.correction_threshold_minor') && ! $this->cur->can('approvals.decide.correction')) {
            $req = ApprovalRequest::create(['type' => 'correction', 'payload' => ['transaction_id' => $t->id, 'changes' => $changes], 'reason' => $reason, 'requested_by' => $this->cur->user()->id]);
            $this->audit->record('correction.approval_requested', $req, null, ['transaction_id' => $t->id, 'delta_minor' => $delta], $reason);

            return $req;
        }
        $date = $changes['posted_on'] ?? $t->posted_on->toDateString();
        $this->periods->assertOpen($date);

        return DB::transaction(function () use ($t, $changes, $reason, $date) {
            $this->reverse($t, 'Correction: '.$reason);
            $amount = (int) ($changes['amount_minor'] ?? $t->amount_minor);
            $desc = $changes['description'] ?? $t->description;
            $n = Transaction::create([
                'account_id' => $t->account_id, 'posted_on' => $date, 'description' => $desc, 'reference' => $t->reference,
                'amount_minor' => $amount, 'currency' => $t->currency, 'kind' => 'adjustment', 'replaces_id' => $t->id,
                'category_id' => $changes['category_id'] ?? $t->category_id, 'category_source' => 'user',
                'fingerprint' => self::fingerprint($t->account_id, $date, $amount, $desc, $t->reference, (int) $t->id),
                'origin' => $t->origin, 'created_by' => $this->cur->user()?->id,
            ]);
            $this->audit->record('transaction.corrected', $t, ['amount_minor' => $t->amount_minor, 'description' => $t->description], ['replacement_id' => $n->id, 'amount_minor' => $amount, 'description' => $desc], $reason);

            return $n;
        });
    }

    /** Owner decides a large-correction request. Approval executes the correction (reversal + replacement). */
    public function decideCorrection(ApprovalRequest $req, bool $approve, string $note): ApprovalRequest
    {
        $this->must('approvals.decide.correction');
        $this->requireReason($note);
        if ($req->type !== 'correction' || $req->status !== 'pending') {
            throw new InvalidArgumentException('Request is not pending.');
        }
        DB::transaction(function () use ($req, $approve, $note) {
            if ($approve) {
                $this->correct(Transaction::findOrFail($req->payload['transaction_id']), $req->payload['changes'], (string) $req->reason, true);
            }
            $req->update(['status' => $approve ? 'approved' : 'declined', 'decided_by' => $this->cur->user()->id, 'decided_at' => now(), 'decision_note' => $note]);
            $this->audit->record($approve ? 'approval.approved' : 'approval.declined', $req, null, null, $note);
        });

        return $req;
    }

    public function setReconState(Transaction $t, string $state, ?string $reason = null): void
    {
        $before = ['recon_state' => $t->recon_state];
        if ($t->recon_state === $state) {
            return;
        }
        $t->update(['recon_state' => $state]);
        $this->audit->record('transaction.recon_state', $t, $before, ['recon_state' => $state], $reason);
    }

    private function must(string $perm): void
    {
        if (! $this->cur->can($perm)) {
            throw new ForbiddenAction("Your role cannot do this ({$perm}).");
        }
    }

    private function requireReason(string $r): void
    {
        if (mb_strlen(trim($r)) < 8) {
            throw new InvalidArgumentException('A reason of at least 8 characters is required.');
        }
    }
}
