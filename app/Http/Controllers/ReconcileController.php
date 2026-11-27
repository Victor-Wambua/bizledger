<?php

namespace App\Http\Controllers;

use App\Models\ApprovalRequest;
use App\Models\Category;
use App\Models\Expense;
use App\Models\Invoice;
use App\Models\ReconciliationMatch;
use App\Models\Transaction;
use App\Services\PeriodService;
use App\Services\Recon\ReconciliationService;
use App\Services\Recon\Scorer;
use App\Services\TransactionService;
use App\Services\TransferDetector;
use Illuminate\Http\Request;

class ReconcileController extends Controller
{
    public function index(Request $r)
    {
        $tab = in_array($r->query('tab'), ['review', 'unmatched', 'matched']) ? $r->query('tab') : 'review';
        $base = Transaction::with('account')->whereNull('reverses_id')->where('kind', '!=', 'reversal')->whereNull('transfer_group');
        $counts = [
            'review' => (clone $base)->where('recon_state', 'needs_review')->count(),
            'unmatched' => (clone $base)->where('recon_state', 'unmatched')->count(),
            'matched' => (clone $base)->where('recon_state', 'matched')->count(),
        ];
        $state = ['review' => 'needs_review', 'unmatched' => 'unmatched', 'matched' => 'matched'][$tab];
        $list = (clone $base)->where('recon_state', $state)->orderByDesc('posted_on')->orderByDesc('id')->limit(60)->get();
        $sel = $r->filled('t') ? (clone $base)->with('account')->find($r->query('t')) : $list->first();
        $matches = $sel ? ReconciliationMatch::where('transaction_id', $sel->id)->orderByDesc('score')->orderByDesc('id')->get() : collect();
        $targets = [];
        foreach ($matches as $m) {
            $targets[$m->id] = match ($m->target_type) {
                'invoice' => Invoice::with('customer')->find($m->target_id),
                'expense' => Expense::find($m->target_id),
                'transaction' => Transaction::with('account')->find($m->target_id),
                default => null,
            };
        }
        $best = $matches->first(fn ($m) => in_array($m->state, ['proposed', 'pending_approval', 'confirmed']));

        return view('reconcile', [
            'tab' => $tab, 'counts' => $counts, 'list' => $list, 'sel' => $sel, 'matches' => $matches, 'targets' => $targets, 'best' => $best,
            'openInvoices' => Invoice::with('customer')->whereIn('status', ['sent', 'part_paid'])->get()->filter(fn ($i) => $i->outstandingMinor() > 0),
            'categories' => Category::orderBy('name')->get(), 'band' => fn ($s) => Scorer::band($s),
            'pending' => ApprovalRequest::with('requester')->where('type', 'match')->where('status', 'pending')->get(),
            'otherAccountTx' => $sel ? Transaction::with('account')->where('account_id', '!=', $sel->account_id)->whereNull('transfer_group')->where('amount_minor', -$sel->amount_minor)->get() : collect(),
        ]);
    }

    public function scan(ReconciliationService $svc)
    {
        $this->can('reconcile.propose');
        $n = $svc->scan();

        return back()->with('ok', "Matching finished: {$n} transactions need your review.");
    }

    public function confirm(Request $r, $business, ReconciliationMatch $match, ReconciliationService $svc)
    {
        $amount = $r->filled('amount') ? $this->money($r->input('amount')) : null;
        $res = $svc->confirm($match, $amount);

        return back()->with('ok', $res instanceof ApprovalRequest ? 'Sent to your accountant for approval.' : 'Match approved. You can undo it from the Matched tab.');
    }

    public function reject(Request $r, $business, ReconciliationMatch $match, ReconciliationService $svc)
    {
        $svc->reject($match, $r->input('note'));

        return back()->with('ok', 'Marked as not a match. The statement line is unchanged.');
    }

    public function undo(Request $r, $business, ReconciliationMatch $match, ReconciliationService $svc)
    {
        $d = $r->validate(['reason' => 'required|string|min:8|max:300']);
        $svc->undo($match, $d['reason']);

        return back()->with('ok', 'Match undone by reversal. History kept.');
    }

    public function duplicate(Request $r, $business, ReconciliationMatch $match, ReconciliationService $svc)
    {
        $d = $r->validate(['reason' => 'required|string|min:8|max:300']);
        $svc->flagDuplicate($match, $d['reason']);

        return back()->with('ok', 'Duplicate flagged: a reversing entry was posted.');
    }

    public function classify(Request $r, $business, Transaction $transaction, ReconciliationService $svc)
    {
        $d = $r->validate(['category_id' => 'required|integer', 'note' => 'required|string|min:4|max:200']);
        $svc->classify($transaction, Category::findOrFail($d['category_id']), $d['note']);

        return back()->with('ok', 'Recorded. The statement line is unchanged.');
    }

    public function link(Request $r, $business, Transaction $transaction, ReconciliationService $svc)
    {
        $d = $r->validate(['invoice_id' => 'required|integer', 'amount' => 'required|string']);
        $svc->linkInvoice($transaction, Invoice::findOrFail($d['invoice_id']), $this->money($d['amount']));

        return back()->with('ok', 'Payment linked to the invoice.');
    }

    public function transfer(Request $r, $business, Transaction $transaction, TransferDetector $det)
    {
        $this->can('reconcile.approve');
        $other = Transaction::findOrFail($r->validate(['other_id' => 'required|integer'])['other_id']);
        abort_if($other->amount_minor !== -$transaction->amount_minor || $other->account_id === $transaction->account_id, 422, 'These two lines do not form a transfer.');
        $det->link($transaction, $other, null, true);

        return back()->with('ok', 'Linked as a transfer between your accounts.');
    }

    public function decide(Request $r, $business, ApprovalRequest $approval, ReconciliationService $svc, PeriodService $periods)
    {
        $d = $r->validate(['decision' => 'required|in:approve,decline', 'note' => 'required|string|min:8|max:300']);
        if ($approval->type === 'period_reopen') {
            $periods->decideReopen($approval, $d['decision'] === 'approve', $d['note']);
        } elseif ($approval->type === 'correction') {
            app(TransactionService::class)->decideCorrection($approval, $d['decision'] === 'approve', $d['note']);
        } else {
            $svc->decideApproval($approval, $d['decision'] === 'approve', $d['note']);
        }

        return back()->with('ok', 'Decision recorded.');
    }
}
