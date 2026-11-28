<?php

namespace App\Http\Controllers;

use App\Models\Account;
use App\Models\ApprovalRequest;
use App\Models\Category;
use App\Models\PeriodLock;
use App\Models\Transaction;
use App\Services\MissingInfoDetector;
use App\Services\Reports\ReportService;
use App\Tenancy\CurrentBusiness;
use Illuminate\Support\Carbon;

class DashboardController extends Controller
{
    public function __invoke(ReportService $rep, MissingInfoDetector $miss, CurrentBusiness $cur)
    {
        $today = now()->toDateString();
        $mStart = Carbon::parse($today)->startOfMonth()->toDateString();
        $pos = $rep->cashPosition();
        $has = Transaction::exists();
        $mtd = $rep->incomeExpense($mStart, $today);
        $owed = $rep->outstandingInvoices($today);
        $info = $miss->summary();

        $accounts = Account::orderBy('name')->get();

        return view('dashboard', [
            'accounts' => $accounts, 'cashAccount' => $accounts->firstWhere('kind', 'cash'),
            'incomeCategories' => Category::where('kind', 'income')->orderBy('name')->get(),
            'has' => $has, 'pos' => $pos, 'mtd' => $mtd, 'owed' => $owed, 'weekly' => $has ? $rep->weekly($today) : [],
            'needs' => [
                'reconcile' => Transaction::where('recon_state', 'needs_review')->whereNull('transfer_group')->whereNull('reverses_id')->where('kind', '!=', 'reversal')->count(),
                'unmatched' => Transaction::where('recon_state', 'unmatched')->whereNull('transfer_group')->whereNull('reverses_id')->where('kind', '!=', 'reversal')->count(),
                'categorise' => $info['uncategorised'], 'overdue' => $info['invoices_overdue'],
                'approvals' => ApprovalRequest::where('status', 'pending')->count(),
                'open_month' => PeriodLock::where('status', 'closed')->count() === 0,
            ],
            'info' => $info, 'month_start' => $mStart, 'today' => $today,
        ]);
    }
}
