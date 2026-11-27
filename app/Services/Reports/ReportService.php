<?php

namespace App\Services\Reports;

use App\Models\Account;
use App\Models\Category;
use App\Models\Invoice;
use App\Models\Transaction;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Every figure is computed from the transactions table (cash basis). Reversals are ordinary
 * rows that reduce the side (income or expense) of the line they reverse. Transfers between own accounts are
 * excluded from income/expense. Each method returns the transaction count it summed so a
 * test (and the UI) can prove the report reconciles to the ledger.
 */
class ReportService
{
    public const ASSUMPTIONS = [
        'Cash basis: income is money received and expenses are money paid, on the transaction date.',
        'Transfers between your own accounts are excluded from income and expenses.',
        'Invoices raised but unpaid are NOT income here; they appear under Outstanding.',
        'No VAT, depreciation, stock valuation, accruals or owner equity adjustments are applied: this is a profit ESTIMATE, not a statutory profit.',
        'Reversing entries are included, so corrected items net to their corrected value.',
    ];

    /**
     * Base query: ledger rows excluding own-account transfers.
     *
     * @return Builder<Transaction>
     */
    public function operating(string $from, string $to): Builder
    {
        $transferIds = Category::where('kind', 'transfer')->pluck('id')->all();

        return Transaction::whereBetween('posted_on', [$from, $to])->whereNull('transfer_group')
            ->where(function ($q) use ($transferIds) {
                $q->whereNull('category_id');
                if ($transferIds) {
                    $q->orWhereNotIn('category_id', $transferIds);
                }
            });
    }

    /**
     * Income side: positive normal lines, plus reversals of income (negative).
     *
     * @param  Builder<Transaction>  $q
     * @return Builder<Transaction>
     */
    public function incomeSide(Builder $q): Builder
    {
        return $q->where(fn ($w) => $w->where(fn ($x) => $x->where('transactions.kind', '!=', 'reversal')->where('amount_minor', '>', 0))
            ->orWhere(fn ($x) => $x->where('transactions.kind', 'reversal')->where('amount_minor', '<', 0)));
    }

    /**
     * Expense side: negative normal lines, plus reversals of expenses (positive).
     *
     * @param  Builder<Transaction>  $q
     * @return Builder<Transaction>
     */
    public function expenseSide(Builder $q): Builder
    {
        return $q->where(fn ($w) => $w->where(fn ($x) => $x->where('transactions.kind', '!=', 'reversal')->where('amount_minor', '<', 0))
            ->orWhere(fn ($x) => $x->where('transactions.kind', 'reversal')->where('amount_minor', '>', 0)));
    }

    public function cashPosition(?string $asOf = null): array
    {
        $accounts = Account::orderBy('id')->get();
        $sums = Transaction::when($asOf, fn ($q) => $q->where('posted_on', '<=', $asOf))->select('account_id', DB::raw('sum(amount_minor) s'), DB::raw('count(*) c'))->groupBy('account_id')->get()->keyBy('account_id');
        $rows = $accounts->map(fn ($a) => ['account' => $a, 'balance_minor' => (int) $a->opening_minor + (int) ($sums[$a->id]->s ?? 0), 'transactions' => (int) ($sums[$a->id]->c ?? 0)]);

        return ['accounts' => $rows, 'total_minor' => (int) $rows->sum('balance_minor'), 'transactions' => (int) $rows->sum('transactions'), 'opening_minor' => (int) $accounts->sum('opening_minor')];
    }

    public function cashFlow(string $from, string $to): array
    {
        $op = $this->operating($from, $to);
        $in = (int) $this->incomeSide(clone $op)->sum('amount_minor');
        $out = (int) $this->expenseSide(clone $op)->sum('amount_minor');
        $count = (clone $op)->count();
        $all = Transaction::whereBetween('posted_on', [$from, $to]);
        $transfersNet = (int) (clone $all)->where(function ($q) {
            $q->whereNotNull('transfer_group')->orWhereIn('category_id', Category::where('kind', 'transfer')->pluck('id'));
        })->sum('amount_minor');
        $openingBalance = $this->cashPosition(Carbon::parse($from)->subDay()->toDateString())['total_minor'];
        $closing = $this->cashPosition($to)['total_minor'];

        return ['from' => $from, 'to' => $to, 'in_minor' => $in, 'out_minor' => $out, 'net_minor' => $in + $out, 'transfers_net_minor' => $transfersNet,
            'opening_minor' => $openingBalance, 'closing_minor' => $closing, 'transactions' => $count, 'reconciles' => $closing - $openingBalance === $in + $out + $transfersNet];
    }

    /** Weekly in/out/closing series ending at $end (weeks start Monday). */
    public function weekly(string $end, int $weeks = 10): array
    {
        $endDate = Carbon::parse($end)->endOfWeek(Carbon::SUNDAY);
        $series = [];
        for ($i = $weeks - 1; $i >= 0; $i--) {
            $ws = $endDate->copy()->subWeeks($i)->startOfWeek(Carbon::MONDAY);
            $we = $ws->copy()->endOfWeek(Carbon::SUNDAY);
            $op = $this->operating($ws->toDateString(), $we->toDateString());
            $series[] = [
                'label' => $ws->format('j M'), 'from' => $ws->toDateString(), 'to' => $we->toDateString(),
                'in_minor' => (int) $this->incomeSide(clone $op)->sum('amount_minor'),
                'out_minor' => (int) $this->expenseSide(clone $op)->sum('amount_minor'),
                'closing_minor' => $this->cashPosition(min($we->toDateString(), $end))['total_minor'],
            ];
        }

        return $series;
    }

    /** Income & expense by category + profit estimate. */
    public function incomeExpense(string $from, string $to): array
    {
        $rows = $this->operating($from, $to)->leftJoin('categories', 'categories.id', '=', 'transactions.category_id')
            ->select(DB::raw("coalesce(categories.name,'Uncategorised') as category"), DB::raw("sum(case when (transactions.kind <> 'reversal' and amount_minor > 0) or (transactions.kind = 'reversal' and amount_minor < 0) then amount_minor else 0 end) as income"), DB::raw("sum(case when (transactions.kind <> 'reversal' and amount_minor < 0) or (transactions.kind = 'reversal' and amount_minor > 0) then -amount_minor else 0 end) as expense"), DB::raw('count(*) as n'))
            ->groupBy(DB::raw("coalesce(categories.name,'Uncategorised')"))->orderBy('category')->toBase()->get();
        $income = (int) $rows->sum('income');
        $expense = (int) $rows->sum('expense');

        return ['from' => $from, 'to' => $to, 'categories' => $rows->map(fn ($r) => ['category' => $r->category, 'income_minor' => (int) $r->income, 'expense_minor' => (int) $r->expense, 'count' => (int) $r->n])->all(),
            'income_minor' => $income, 'expense_minor' => $expense, 'profit_estimate_minor' => $income - $expense, 'transactions' => (int) $rows->sum('n'), 'assumptions' => self::ASSUMPTIONS];
    }

    public function monthly(int $months, string $asOf): array
    {
        $out = [];
        $end = Carbon::parse($asOf)->startOfMonth();
        for ($i = $months - 1; $i >= 0; $i--) {
            $m = $end->copy()->subMonths($i);
            $r = $this->incomeExpense($m->toDateString(), $m->copy()->endOfMonth()->toDateString());
            $out[] = ['month' => $m->format('Y-m'), 'label' => $m->format('M Y'), 'income_minor' => $r['income_minor'], 'expense_minor' => $r['expense_minor'], 'net_minor' => $r['profit_estimate_minor'], 'transactions' => $r['transactions']];
        }
        foreach ($out as $k => &$row) {
            $prev = $out[$k - 1] ?? null;
            $row['income_change_pct'] = ($prev && $prev['income_minor'] > 0) ? round(($row['income_minor'] - $prev['income_minor']) / $prev['income_minor'] * 100, 1) : null;
            $row['expense_change_pct'] = ($prev && $prev['expense_minor'] > 0) ? round(($row['expense_minor'] - $prev['expense_minor']) / $prev['expense_minor'] * 100, 1) : null;
        }

        return $out;
    }

    /** Expense share by category, compared with the same span of the preceding period. */
    public function expenseBreakdown(string $from, string $to, ?string $prevFrom = null, ?string $prevTo = null): array
    {
        $cur = collect($this->incomeExpense($from, $to)['categories'])->filter(fn ($c) => $c['expense_minor'] > 0);
        $days = (int) Carbon::parse($from)->diffInDays($to) + 1;
        $pf = $prevFrom ?? Carbon::parse($from)->subDays($days)->toDateString();
        $pt = $prevTo ?? Carbon::parse($from)->subDay()->toDateString();
        $prev = collect($this->incomeExpense($pf, $pt)['categories'])->keyBy('category');
        $total = (int) $cur->sum('expense_minor');
        $rows = $cur->map(fn ($c) => $c + ['share_pct' => $total ? round($c['expense_minor'] / $total * 100, 1) : 0, 'previous_minor' => (int) ($prev[$c['category']]['expense_minor'] ?? 0), 'change_minor' => $c['expense_minor'] - (int) ($prev[$c['category']]['expense_minor'] ?? 0)])->sortByDesc('expense_minor')->values()->all();

        return ['from' => $from, 'to' => $to, 'previous_from' => $pf, 'previous_to' => $pt, 'rows' => $rows, 'total_minor' => $total, 'transactions' => (int) $cur->sum('count')];
    }

    public function outstandingInvoices(?string $asOf = null): array
    {
        $asOf ??= now()->toDateString();
        $rows = [];
        $buckets = ['current' => 0, '1-30' => 0, '31-60' => 0, '60+' => 0];
        foreach (Invoice::with('customer')->whereIn('status', ['sent', 'part_paid'])->orderBy('due_date')->get() as $i) {
            $out = $i->outstandingMinor();
            if ($out <= 0) {
                continue;
            }
            $late = (int) Carbon::parse($i->due_date)->diffInDays($asOf, false);
            $b = $late <= 0 ? 'current' : ($late <= 30 ? '1-30' : ($late <= 60 ? '31-60' : '60+'));
            $buckets[$b] += $out;
            $rows[] = ['invoice' => $i, 'customer' => $i->customer->name, 'number' => $i->number, 'due' => $i->due_date->toDateString(), 'days_late' => max(0, $late), 'total_minor' => $i->total_minor, 'outstanding_minor' => $out, 'bucket' => $b];
        }

        return ['rows' => $rows, 'buckets' => $buckets, 'total_minor' => array_sum($buckets), 'as_of' => $asOf];
    }
}
