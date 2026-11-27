<?php

namespace App\Http\Controllers;

use App\Models\PeriodLock;
use App\Services\Reports\ReportService;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

class ReportController extends Controller
{
    public static function range(Request $r): array
    {
        $month = preg_match('/^\d{4}-\d{2}$/', (string) $r->query('month')) ? $r->query('month') : now()->format('Y-m');
        $from = $month.'-01';
        $to = min(Carbon::parse($from)->endOfMonth()->toDateString(), now()->toDateString() >= $from ? Carbon::parse($from)->endOfMonth()->toDateString() : $from);

        return [$month, $from, $to];
    }

    public function index(Request $r, ReportService $rep, $business = null, $tab = null)
    {
        $this->can('reports.view');
        $tab = in_array($r->route('tab'), ['cash-flow', 'income-expense', 'expense-breakdown', 'outstanding', 'monthly']) ? $r->route('tab') : 'cash-flow';
        [$month, $from, $to] = self::range($r);
        $data = match ($tab) {
            'cash-flow' => $rep->cashFlow($from, $to) + ['weekly' => $rep->weekly($to), 'position' => $rep->cashPosition($to)],
            'income-expense' => $rep->incomeExpense($from, $to),
            'expense-breakdown' => $rep->expenseBreakdown($from, $to),
            'outstanding' => $rep->outstandingInvoices(),
            'monthly' => ['months' => $rep->monthly(6, $to)],
            default => abort(404),
        };

        return view('reports', ['tab' => $tab, 'data' => $data, 'month' => $month, 'from' => $from, 'to' => $to, 'locked' => PeriodLock::where('month', $month)->where('status', 'closed')->exists(), 'months' => collect(range(0, 8))->map(fn ($i) => now()->startOfMonth()->subMonths($i)->format('Y-m'))]);
    }
}
