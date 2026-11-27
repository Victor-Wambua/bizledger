<?php

namespace App\Http\Controllers;

use App\Models\Category;
use App\Models\Expense;
use App\Models\Receipt;
use App\Models\ReconciliationMatch;
use App\Services\ExpenseService;
use App\Tenancy\CurrentBusiness;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class ExpenseController extends Controller
{
    public function index()
    {
        $rows = Expense::with(['category', 'receipts'])->orderByDesc('expense_date')->orderByDesc('id')->paginate(30);
        $matched = ReconciliationMatch::where('target_type', 'expense')->where('state', 'confirmed')->pluck('target_id')->flip();

        return view('expenses.index', ['rows' => $rows, 'matched' => $matched, 'categories' => Category::where('kind', 'expense')->orderBy('name')->get()]);
    }

    public function store(Request $r, ExpenseService $svc)
    {
        $d = $r->validate(['vendor' => 'required|string|max:120', 'expense_date' => 'required|date', 'amount' => 'required|string', 'category_id' => 'required|integer', 'notes' => 'nullable|string|max:300', 'receipt' => 'nullable|file|max:5120']);
        $cat = Category::findOrFail($d['category_id']);
        $svc->create($d['vendor'], $d['expense_date'], $this->money($d['amount']), $cat->id, $d['notes'] ?? null, $r->file('receipt'));

        return redirect()->route('expenses.index', app(CurrentBusiness::class)->business())->with('ok', 'Expense saved'.($r->hasFile('receipt') ? ' with its receipt.' : '.'));
    }

    public function void(Request $r, $business, Expense $expense, ExpenseService $svc)
    {
        $svc->void($expense, $r->validate(['reason' => 'required|string|min:8|max:300'])['reason']);

        return back()->with('ok', 'Expense voided; it stays on record.');
    }

    /** Authorised, private download (never a public URL). */
    public function receipt($business, Receipt $receipt)
    {
        $this->can('expenses.view');
        abort_unless(Storage::disk('private')->exists($receipt->path), 404);

        return response()->file(Storage::disk('private')->path($receipt->path), ['Content-Type' => $receipt->mime, 'X-Content-Type-Options' => 'nosniff', 'Content-Disposition' => 'inline; filename="'.addslashes($receipt->original_name).'"']);
    }
}
