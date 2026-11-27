<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Invoice;
use App\Services\AuditService;
use App\Services\ExportService;
use App\Services\Reports\ReportService;
use Illuminate\Http\Request;

class ExportController extends Controller
{
    public function download(Request $r, $business, string $what, string $fmt, ExportService $ex, ReportService $rep)
    {
        $this->can('export');
        [$headers, $rows, $title] = match ($what) {
            'transactions' => $this->transactions($r),
            'income-expense' => $this->incomeExpense($r, $rep),
            'cash-flow' => $this->cashFlow($r, $rep),
            'outstanding' => $this->outstanding($rep),
            'invoices' => $this->invoices(),
            'audit' => $this->audit(),
            default => abort(404),
        };
        if (in_array($what, ['income-expense', 'cash-flow', 'expense-breakdown', 'outstanding'], true)) {
            $this->can('reports.view');
        }
        app(AuditService::class)->record('export.downloaded', null, null, ['what' => $what, 'format' => $fmt, 'rows' => count($rows)]);
        $name = 'bizledger-'.$what.'-'.now()->format('Ymd').'.'.$fmt;

        return match ($fmt) {
            'csv' => $ex->csv($name, $headers, $rows),
            'xlsx' => $ex->xlsx($name, $headers, $rows, $title),
            'pdf' => $ex->pdf($name, view('exports.table', ['title' => $title, 'headers' => $headers, 'rows' => $rows, 'biz' => $business])->render()),
            default => abort(404),
        };
    }

    private function transactions(Request $r): array
    {
        $rows = TransactionController::filtered($r)->get()->map(fn ($t) => [$t->posted_on->toDateString(), $t->account->name, $t->description, $t->reference, number_format($t->amount_minor / 100, 2, '.', ''), $t->category?->name, $t->recon_state, $t->origin])->all();

        return [['Date', 'Account', 'Description', 'Reference', 'Amount', 'Category', 'Reconciliation', 'Origin'], $rows, 'Transactions'];
    }

    private function incomeExpense(Request $r, ReportService $rep): array
    {
        [, $from, $to] = ReportController::range($r);
        $d = $rep->incomeExpense($from, $to);
        $rows = array_map(fn ($c) => [$c['category'], number_format($c['income_minor'] / 100, 2, '.', ''), number_format($c['expense_minor'] / 100, 2, '.', ''), $c['count']], $d['categories']);
        $rows[] = ['TOTAL (profit estimate '.number_format($d['profit_estimate_minor'] / 100, 2, '.', '').')', number_format($d['income_minor'] / 100, 2, '.', ''), number_format($d['expense_minor'] / 100, 2, '.', ''), $d['transactions']];

        return [['Category', 'Income', 'Expense', 'Transactions'], $rows, "Income and expenses {$from} to {$to}"];
    }

    private function cashFlow(Request $r, ReportService $rep): array
    {
        [, $from, $to] = ReportController::range($r);
        $d = $rep->cashFlow($from, $to);
        $f = fn ($m) => number_format($m / 100, 2, '.', '');

        return [['Line', 'Amount'], [['Opening cash', $f($d['opening_minor'])], ['Money in', $f($d['in_minor'])], ['Money out', $f($d['out_minor'])], ['Transfers between own accounts (net)', $f($d['transfers_net_minor'])], ['Closing cash', $f($d['closing_minor'])]], "Cash flow {$from} to {$to}"];
    }

    private function outstanding(ReportService $rep): array
    {
        $d = $rep->outstandingInvoices();

        return [['Invoice', 'Customer', 'Due', 'Days late', 'Total', 'Outstanding'], array_map(fn ($x) => [$x['number'], $x['customer'], $x['due'], $x['days_late'], number_format($x['total_minor'] / 100, 2, '.', ''), number_format($x['outstanding_minor'] / 100, 2, '.', '')], $d['rows']), 'Outstanding invoices'];
    }

    private function invoices(): array
    {
        $rows = Invoice::with('customer')->orderBy('number')->get()->map(fn ($i) => [$i->number, $i->customer->name, $i->issue_date->toDateString(), $i->due_date->toDateString(), $i->displayStatus(), number_format($i->total_minor / 100, 2, '.', ''), number_format($i->outstandingMinor() / 100, 2, '.', '')])->all();

        return [['Number', 'Customer', 'Issued', 'Due', 'Status', 'Total', 'Outstanding'], $rows, 'Invoices'];
    }

    private function audit(): array
    {
        $rows = AuditLog::with('user')->orderByDesc('id')->limit(5000)->get()->map(fn ($a) => [$a->created_at->toDateTimeString(), $a->user?->name, $a->action, $a->entity_type.'#'.$a->entity_id, $a->reason])->all();

        return [['When', 'Who', 'Action', 'Record', 'Reason'], $rows, 'Audit log'];
    }
}
