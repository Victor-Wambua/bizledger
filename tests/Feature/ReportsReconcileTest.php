<?php

use App\Models\Invoice;
use App\Models\Transaction;
use App\Services\InvoiceService;
use App\Services\Reports\ReportService;
use App\Services\TransactionService;
use App\Services\TransferDetector;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    $this->owner = mkUser();
    $this->biz = mkBusiness($this->owner);
    actAs($this->owner, $this->biz);
    $this->rep = app(ReportService::class);
});

/** Random ledger: incomes, expenses, reversals, corrections and own-account transfers. Returns expected figures computed independently. */
function randomLedger(int $seed, int $n = 120): array
{
    mt_srand($seed);
    $accounts = ['Bank', 'Till', 'Cash'];
    $cats = ['Sales' => 1, 'Invoice payment' => 1, 'Rent' => -1, 'Utilities' => -1, 'Stock purchases' => -1, 'Transport & fuel' => -1];
    $rows = [];
    for ($i = 0; $i < $n; $i++) {
        $d = date('Y-m-d', strtotime('2026-11-01 +'.mt_rand(0, 29).' days'));
        $roll = mt_rand(1, 100);
        if ($roll <= 15) { // transfer pair
            $amt = mt_rand(1000, 90000);
            [$a, $b] = [$accounts[mt_rand(0, 2)], null];
            $b = array_values(array_diff($accounts, [$a]))[mt_rand(0, 1)];
            $rows[] = tx($d, -$amt, 'Transfer out', $a);
            $rows[] = tx($d, $amt, 'Transfer in', $b);

            continue;
        }
        $c = array_keys($cats)[mt_rand(0, 5)];
        $rows[] = tx($d, $cats[$c] * mt_rand(100, 500000), "Item $i", $accounts[mt_rand(0, 2)], mt_rand(1, 10) === 1 ? null : $c);
    }
    app(TransferDetector::class)->detect();
    $svc = app(TransactionService::class);
    foreach (array_rand($rows, 8) as $k) {
        $r = Transaction::find($rows[$k]->id);
        if ($r->transfer_group === null && $r->kind === 'import') {
            mt_rand(0, 1) ? $svc->reverse($r, 'Property test reversal') : $svc->correct($r, ['amount_minor' => $r->amount_minor + 777, 'posted_on' => '2026-11-30'], 'Property test correction');
        }
    }

    return $rows;
}

it('income and expense totals equal an independent sum over the same rows (property, 25 random ledgers)', function () {
    foreach (range(1, 25) as $seed) {
        DB::table('transactions')->delete();
        randomLedger($seed);
        $r = $this->rep->incomeExpense('2026-11-01', '2026-11-30');
        $all = DB::table('transactions')->where('business_id', $this->biz->id)->whereBetween('posted_on', ['2026-11-01', '2026-11-30'])->whereNull('transfer_group')->get();
        $transferCat = cat('Transfer')->id;
        $op = $all->filter(fn ($t) => $t->category_id !== $transferCat);
        // documented rule: a reversal reduces the side (income/expense) of the line it reverses
        $incomeSide = fn ($t) => $t->kind === 'reversal' ? $t->amount_minor < 0 : $t->amount_minor > 0;
        $income = (int) $op->filter($incomeSide)->sum('amount_minor');
        $expense = (int) -$op->reject($incomeSide)->sum('amount_minor');
        expect($r['income_minor'])->toBe($income, "seed $seed")
            ->and($r['expense_minor'])->toBe($expense)
            ->and($r['income_minor'] - $r['expense_minor'])->toBe((int) $op->sum('amount_minor'))
            ->and($r['transactions'])->toBe($op->count())
            ->and($r['profit_estimate_minor'])->toBe($r['income_minor'] - $r['expense_minor']);
        // category rows sum to the grand totals
        expect(array_sum(array_column($r['categories'], 'income_minor')))->toBe($r['income_minor'])
            ->and(array_sum(array_column($r['categories'], 'expense_minor')))->toBe($r['expense_minor'])
            ->and(array_sum(array_column($r['categories'], 'count')))->toBe($r['transactions']);
    }
});

it('cash flow identity holds: closing - opening = in + out + transfers (property)', function () {
    foreach (range(100, 120) as $seed) {
        DB::table('transactions')->delete();
        randomLedger($seed);
        $c = $this->rep->cashFlow('2026-11-05', '2026-11-25');
        expect($c['reconciles'])->toBeTrue("seed $seed")
            ->and($c['closing_minor'] - $c['opening_minor'])->toBe($c['in_minor'] + $c['out_minor'] + $c['transfers_net_minor']);
        $pos = $this->rep->cashPosition();
        $direct = 100000 + (int) DB::table('transactions')->where('business_id', $this->biz->id)->sum('amount_minor');
        expect($pos['total_minor'])->toBe($direct);
    }
});

it('linked transfers net to zero and never appear as income or expense', function () {
    tx('2026-11-05', -50000, 'Sweep out', 'Till');
    tx('2026-11-05', 50000, 'Sweep in', 'Bank');
    tx('2026-11-06', 10000, 'Real sale', 'Till', 'Sales');
    expect(app(TransferDetector::class)->detect())->toBe(1);
    $r = $this->rep->incomeExpense('2026-11-01', '2026-11-30');
    $c = $this->rep->cashFlow('2026-11-01', '2026-11-30');
    expect($r['income_minor'])->toBe(10000)->and($r['expense_minor'])->toBe(0)->and($c['transfers_net_minor'])->toBe(0)->and($c['in_minor'])->toBe(10000);
});

it('a correction changes the report by exactly the delta and a reversal removes the line', function () {
    $t = tx('2026-11-05', 10000, 'Sale', 'Till', 'Sales');
    tx('2026-11-06', -4000, 'Rent', 'Bank', 'Rent');
    $before = $this->rep->incomeExpense('2026-11-01', '2026-11-30');
    app(TransactionService::class)->correct($t, ['amount_minor' => 12500, 'posted_on' => '2026-11-07'], 'Sale was undercounted');
    $after = $this->rep->incomeExpense('2026-11-01', '2026-11-30');
    expect($after['income_minor'] - $before['income_minor'])->toBe(2500)->and($after['expense_minor'])->toBe($before['expense_minor']);
    app(TransactionService::class)->reverse(Transaction::where('amount_minor', 12500)->first(), 'Customer returned the goods');
    expect($this->rep->incomeExpense('2026-11-01', '2026-11-30')['income_minor'])->toBe(0);
});

it('uncategorised lines are reported under "Uncategorised", not dropped', function () {
    tx('2026-11-05', -999, 'Mystery', 'Bank');
    $r = $this->rep->incomeExpense('2026-11-01', '2026-11-30');
    expect(collect($r['categories'])->firstWhere('category', 'Uncategorised')['expense_minor'])->toBe(999);
});

it('expense breakdown shares sum to 100 and compare with the previous equal period', function () {
    tx('2026-10-25', -3000, 'Fuel', 'Bank', 'Transport & fuel');
    tx('2026-11-03', -6000, 'Fuel', 'Bank', 'Transport & fuel');
    tx('2026-11-04', -4000, 'Rent', 'Bank', 'Rent');
    $b = $this->rep->expenseBreakdown('2026-11-01', '2026-11-10');
    expect($b['total_minor'])->toBe(10000)->and(round(array_sum(array_column($b['rows'], 'share_pct')), 1))->toBe(100.0);
    $fuel = collect($b['rows'])->firstWhere('category', 'Transport & fuel');
    expect($fuel['share_pct'])->toBe(60.0)->and($fuel['previous_minor'])->toBe(3000)->and($fuel['change_minor'])->toBe(3000)
        ->and($b['previous_from'])->toBe('2026-10-22')->and($b['previous_to'])->toBe('2026-10-31');
});

it('outstanding invoices equal total minus allocations with ageing buckets that sum up', function () {
    $svc = app(InvoiceService::class);
    foreach ([['A', 10000, '2026-11-20'], ['B', 20000, '2026-10-20'], ['C', 30000, '2026-08-01']] as [$n, $amt, $due]) {
        $svc->send($svc->create($n, '2026-07-01', $due, [['description' => 'x', 'unit_minor' => $amt]]));
    }
    $svc->create('Draft Co', '2026-11-01', '2026-11-30', [['description' => 'x', 'unit_minor' => 99999]]); // draft: not owed
    $t = tx('2026-11-10', 5000, 'pay', 'Bank');
    $svc->allocate($t, Invoice::where('number', 'INV-1002')->first(), 5000);
    $o = $this->rep->outstandingInvoices('2026-11-27');
    expect($o['total_minor'])->toBe(10000 + 15000 + 30000)->and(array_sum($o['buckets']))->toBe($o['total_minor'])
        ->and($o['buckets'])->toBe(['current' => 0, '1-30' => 10000, '31-60' => 15000, '60+' => 30000]);
});

it('monthly trend rows equal the single-month report for the same month', function () {
    tx('2026-10-05', 7000, 'a', 'Bank', 'Sales');
    tx('2026-11-05', 9000, 'b', 'Bank', 'Sales');
    tx('2026-11-06', -1000, 'c', 'Bank', 'Rent');
    $m = $this->rep->monthly(2, '2026-11-27');
    $nov = $this->rep->incomeExpense('2026-11-01', '2026-11-30');
    expect($m[1]['income_minor'])->toBe($nov['income_minor'])->and($m[1]['net_minor'])->toBe(8000)->and($m[1]['income_change_pct'])->toBe(28.6);
});

it('the report page shows the same figure as the service and links to the underlying transactions', function () {
    tx('2026-11-05', 123400, 'Sale', 'Bank', 'Sales');
    $res = $this->actingAs($this->owner)->get(route('reports', [$this->biz, 'income-expense', 'month' => '2026-11']));
    $res->assertOk()->assertSee('KES 1,234.00')->assertSee('Reconciles to 1 transactions');
    $this->get(route('transactions.index', [$this->biz, 'from' => '2026-11-01', 'to' => '2026-11-30']))->assertOk()->assertSee('data-testid="tx-count">1<', false);
});
