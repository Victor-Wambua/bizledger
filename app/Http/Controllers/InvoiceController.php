<?php

namespace App\Http\Controllers;

use App\Models\Customer;
use App\Models\Invoice;
use App\Models\PaymentAllocation;
use App\Services\InvoiceService;
use App\Tenancy\CurrentBusiness;
use Illuminate\Http\Request;

class InvoiceController extends Controller
{
    public function index(Request $r)
    {
        $f = $r->query('status', 'all');
        $all = Invoice::with('customer')->orderByDesc('issue_date')->orderByDesc('id')->get();
        $rows = $all->filter(fn ($i) => match ($f) {
            'overdue' => $i->displayStatus() === 'overdue', 'sent' => $i->status === 'sent' && $i->displayStatus() !== 'overdue',
            'part_paid' => $i->status === 'part_paid', 'paid' => $i->status === 'paid', 'draft' => $i->status === 'draft', default => true,
        });
        $counts = ['all' => $all->count(), 'overdue' => $all->filter(fn ($i) => $i->displayStatus() === 'overdue')->count(), 'sent' => $all->where('status', 'sent')->count(), 'part_paid' => $all->where('status', 'part_paid')->count(), 'paid' => $all->where('status', 'paid')->count(), 'draft' => $all->where('status', 'draft')->count()];

        return view('invoices.index', ['rows' => $rows, 'filter' => $f, 'counts' => $counts, 'customers' => Customer::orderBy('name')->get()]);
    }

    public function store(Request $r, InvoiceService $svc)
    {
        $d = $r->validate(['customer' => 'required|string|max:120', 'issue_date' => 'required|date', 'due_date' => 'required|date|after_or_equal:issue_date', 'description' => 'required|string|max:200', 'amount' => 'required|string', 'notes' => 'nullable|string|max:500']);
        $minor = $this->money($d['amount']);
        $inv = $svc->create($d['customer'], $d['issue_date'], $d['due_date'], [['description' => $d['description'], 'quantity' => 1, 'unit_minor' => $minor]], $d['notes'] ?? null);

        return redirect()->route('invoices.show', [app(CurrentBusiness::class)->business(), $inv])->with('ok', 'Invoice saved as a draft.');
    }

    public function show($business, Invoice $invoice)
    {
        $invoice->load(['customer', 'items']);
        $allocs = PaymentAllocation::with('transaction')->where('invoice_id', $invoice->id)->orderBy('id')->get();

        return view('invoices.show', ['inv' => $invoice, 'allocs' => $allocs]);
    }

    public function send($business, Invoice $invoice, InvoiceService $svc)
    {
        $svc->send($invoice);

        return back()->with('ok', 'Marked as sent. (BizLedger does not email invoices yet; share the printed or PDF copy.)');
    }

    public function void(Request $r, $business, Invoice $invoice, InvoiceService $svc)
    {
        $svc->void($invoice, $r->validate(['reason' => 'required|string|min:8|max:300'])['reason']);

        return back()->with('ok', 'Invoice voided. It stays on record.');
    }

    public function statement($business, Customer $customer, InvoiceService $svc)
    {
        return view('invoices.statement', ['s' => $svc->statement($customer)]);
    }
}
