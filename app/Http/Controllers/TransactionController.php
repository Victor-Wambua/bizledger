<?php

namespace App\Http\Controllers;

use App\Models\Account;
use App\Models\ApprovalRequest;
use App\Models\AuditLog;
use App\Models\Category;
use App\Models\Transaction;
use App\Services\PeriodService;
use App\Services\RecurringDetector;
use App\Services\TransactionService;
use Illuminate\Http\Request;

class TransactionController extends Controller
{
    public static function filtered(Request $r)
    {
        $q = Transaction::with(['account', 'category'])->withExists('reversal as reversed');
        if ($s = trim((string) $r->query('q'))) {
            $q->where(fn ($w) => $w->where('description', 'like', '%'.str_replace(['%', '_'], ['\%', '\_'], $s).'%')->orWhere('reference', 'like', '%'.str_replace(['%', '_'], ['\%', '\_'], $s).'%'));
        }
        if ($r->filled('account')) {
            $q->where('account_id', (int) $r->query('account'));
        }
        if ($r->filled('state')) {
            $q->where('recon_state', $r->query('state'));
        }
        if ($r->query('category') === 'none') {
            $q->whereNull('category_id');
        } elseif ($r->filled('category')) {
            $q->where('category_id', (int) $r->query('category'));
        }
        if ($r->filled('month') && preg_match('/^\d{4}-\d{2}$/', $r->query('month'))) {
            $q->whereBetween('posted_on', [$r->query('month').'-01', date('Y-m-t', strtotime($r->query('month').'-01'))]);
        }
        if ($r->filled('from') && strtotime($r->query('from'))) {
            $q->where('posted_on', '>=', $r->query('from'));
        }
        if ($r->filled('to') && strtotime($r->query('to'))) {
            $q->where('posted_on', '<=', $r->query('to'));
        }

        return $q->orderByDesc('posted_on')->orderByDesc('id');
    }

    public function index(Request $r)
    {
        $q = self::filtered($r);
        $count = (clone $q)->count();
        $net = (int) (clone $q)->sum('amount_minor');

        return view('transactions.index', [
            'rows' => $q->paginate(40)->withQueryString(), 'count' => $count, 'net' => $net,
            'accounts' => Account::all(), 'categories' => Category::orderBy('name')->get(),
        ]);
    }

    public function show($business, Transaction $transaction, PeriodService $periods)
    {
        $transaction->load(['account', 'category']);
        $history = AuditLog::where('entity_type', 'Transaction')->where('entity_id', $transaction->id)->with('user')->orderByDesc('id')->get();
        $chain = Transaction::where('reverses_id', $transaction->id)->orWhere('replaces_id', $transaction->id)->orWhere('id', $transaction->reverses_id)->orWhere('id', $transaction->replaces_id)->get();

        return view('transactions.show', ['t' => $transaction, 'history' => $history, 'locked' => $periods->isClosed($transaction->posted_on), 'categories' => Category::orderBy('name')->get(), 'chain' => $chain, 'reversed' => $transaction->isReversed()]);
    }

    public function storeCash(Request $r, TransactionService $svc)
    {
        $d = $r->validate(['account_id' => 'required|integer', 'date' => 'required|date', 'direction' => 'required|in:in,out', 'amount' => 'required|string', 'description' => 'required|string|max:200', 'category_id' => 'nullable|integer']);
        $acct = Account::findOrFail($d['account_id']);
        $minor = abs($this->money($d['amount']));
        $cat = isset($d['category_id']) ? Category::findOrFail($d['category_id'])->id : null;
        $svc->recordCash($acct, $d['date'], $d['direction'] === 'in' ? $minor : -$minor, $d['description'], $cat);

        return back()->with('ok', 'Cash entry recorded.');
    }

    public function categorise(Request $r, $business, Transaction $transaction, TransactionService $svc)
    {
        $d = $r->validate(['category_id' => 'required|integer', 'learn' => 'nullable|boolean']);
        $svc->categorise($transaction, Category::findOrFail($d['category_id']), $r->boolean('learn', true));

        return back()->with('ok', 'Category saved and recorded in the audit log.');
    }

    public function reverse(Request $r, $business, Transaction $transaction, TransactionService $svc)
    {
        $d = $r->validate(['reason' => 'required|string|min:8|max:300']);
        $svc->reverse($transaction, $d['reason']);

        return back()->with('ok', 'A reversing entry was posted. The original line is unchanged.');
    }

    public function correct(Request $r, $business, Transaction $transaction, TransactionService $svc)
    {
        $d = $r->validate(['reason' => 'required|string|min:8|max:300', 'amount' => 'required|string', 'description' => 'required|string|max:200', 'posted_on' => 'required|date']);
        $new = $svc->correct($transaction, ['amount_minor' => $this->money($d['amount']), 'description' => $d['description'], 'posted_on' => $d['posted_on']], $d['reason']);
        if ($new instanceof ApprovalRequest) {
            return redirect()->route('approvals', $business)->with('ok', 'This correction is large, so it was sent to the owner for approval. Nothing has changed yet.');
        }

        return redirect()->route('transactions.show', [$business, $new])->with('ok', 'Corrected: reversal and replacement posted, history preserved.');
    }

    public function recurring(RecurringDetector $det)
    {
        return view('transactions.recurring', ['items' => $det->detect()]);
    }
}
