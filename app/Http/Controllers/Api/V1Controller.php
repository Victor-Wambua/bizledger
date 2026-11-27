<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Account;
use App\Models\Invoice;
use App\Models\Transaction;
use App\Services\Assistant\AssistantEngine;
use App\Services\InvoiceService;
use App\Services\Reports\ReportService;
use App\Services\TransactionService;
use App\Tenancy\CurrentBusiness;
use Illuminate\Http\Request;

class V1Controller extends Controller
{
    private function need(string $perm): void
    {
        abort_unless(app(CurrentBusiness::class)->can($perm), 403, 'Token or role does not allow this.');
    }

    public function business(CurrentBusiness $cur)
    {
        return ['data' => $cur->business()->only(['id', 'name', 'type', 'currency', 'fy_start_month']) + ['role' => $cur->role()]];
    }

    public function accounts()
    {
        $this->need('business.view');

        return ['data' => Account::all()->map(fn ($a) => ['id' => $a->id, 'name' => $a->name, 'kind' => $a->kind, 'currency' => $a->currency, 'balance_minor' => $a->balanceMinor()])];
    }

    public function transactions(Request $r)
    {
        $this->need('transactions.view');
        $r->validate(['from' => 'nullable|date', 'to' => 'nullable|date', 'per_page' => 'nullable|integer|between:1,200']);
        $p = \App\Http\Controllers\TransactionController::filtered($r)->paginate((int) $r->query('per_page', 50));

        return ['data' => collect($p->items())->map(fn ($t) => ['id' => $t->id, 'date' => $t->posted_on->toDateString(), 'account_id' => $t->account_id, 'description' => $t->description, 'reference' => $t->reference, 'amount_minor' => $t->amount_minor, 'currency' => $t->currency, 'category' => $t->category?->name, 'reconciliation' => $t->recon_state, 'origin' => $t->origin]), 'meta' => ['page' => $p->currentPage(), 'per_page' => $p->perPage(), 'total' => $p->total()]];
    }

    public function storeCash(Request $r, TransactionService $svc)
    {
        $d = $r->validate(['account_id' => 'required|integer', 'date' => 'required|date', 'amount_minor' => 'required|integer|not_in:0', 'description' => 'required|string|max:200']);
        $t = $svc->recordCash(Account::findOrFail($d['account_id']), $d['date'], $d['amount_minor'], $d['description']);

        return response()->json(['data' => ['id' => $t->id]], 201);
    }

    public function invoices()
    {
        $this->need('invoices.view');

        return ['data' => Invoice::with('customer')->orderBy('number')->get()->map(fn ($i) => ['id' => $i->id, 'number' => $i->number, 'customer' => $i->customer->name, 'status' => $i->displayStatus(), 'issue_date' => $i->issue_date->toDateString(), 'due_date' => $i->due_date->toDateString(), 'total_minor' => $i->total_minor, 'outstanding_minor' => $i->outstandingMinor()])];
    }

    public function storeInvoice(Request $r, InvoiceService $svc)
    {
        $d = $r->validate(['customer' => 'required|string|max:120', 'issue_date' => 'required|date', 'due_date' => 'required|date|after_or_equal:issue_date', 'items' => 'required|array|min:1', 'items.*.description' => 'required|string|max:200', 'items.*.quantity' => 'nullable|integer|min:1', 'items.*.unit_minor' => 'required|integer|min:1']);
        $inv = $svc->create($d['customer'], $d['issue_date'], $d['due_date'], $d['items']);

        return response()->json(['data' => ['id' => $inv->id, 'number' => $inv->number, 'status' => $inv->status, 'total_minor' => $inv->total_minor]], 201);
    }

    public function cashFlow(Request $r, ReportService $rep)
    {
        $this->need('reports.view');
        $d = $r->validate(['from' => 'required|date', 'to' => 'required|date|after_or_equal:from']);

        return ['data' => $rep->cashFlow($d['from'], $d['to'])];
    }

    public function incomeExpense(Request $r, ReportService $rep)
    {
        $this->need('reports.view');
        $d = $r->validate(['from' => 'required|date', 'to' => 'required|date|after_or_equal:from']);

        return ['data' => $rep->incomeExpense($d['from'], $d['to'])];
    }

    public function assistant(Request $r, AssistantEngine $engine)
    {
        $this->need('assistant.use');
        $a = $engine->ask($r->validate(['question' => 'required|string|max:200'])['question']);

        return ['data' => ['supported' => $a->supported, 'intent' => $a->intent, 'answer' => $a->sentence, 'figures_minor' => $a->figures, 'queries' => $a->queries, 'records' => $a->rows, 'note' => $a->note]];
    }
}
