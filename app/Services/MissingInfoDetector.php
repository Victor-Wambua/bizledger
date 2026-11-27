<?php

namespace App\Services;

use App\Models\Expense;
use App\Models\Invoice;
use App\Models\Transaction;

/** Surfaces records missing information the user should supply. Read-only. */
class MissingInfoDetector
{
    public function summary(): array
    {
        $txBase = Transaction::whereNull('reverses_id')->where('kind', '!=', 'reversal');

        return [
            'uncategorised' => (clone $txBase)->whereNull('category_id')->count(),
            'no_reference' => (clone $txBase)->where('kind', 'import')->where(fn ($q) => $q->whereNull('reference')->orWhere('reference', ''))->count(),
            'expenses_without_receipt' => Expense::whereNull('voided_at')->whereDoesntHave('receipts')->count(),
            'expenses_without_category' => Expense::whereNull('voided_at')->whereNull('category_id')->count(),
            'invoices_overdue' => Invoice::whereIn('status', ['sent', 'part_paid'])->where('due_date', '<', now()->toDateString())->count(),
        ];
    }
}
