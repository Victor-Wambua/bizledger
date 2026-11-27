<?php

namespace App\Services;

use App\Exceptions\ForbiddenAction;
use App\Models\Expense;
use App\Tenancy\CurrentBusiness;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class ExpenseService
{
    public function __construct(private AuditService $audit, private PeriodService $periods, private CurrentBusiness $cur, private ReceiptStorage $storage) {}

    public function create(string $vendor, string $date, int $amountMinor, ?int $categoryId, ?string $notes = null, ?UploadedFile $receipt = null): Expense
    {
        if (! $this->cur->can('expenses.manage')) {
            throw new ForbiddenAction('Your role cannot record expenses.');
        }
        if (trim($vendor) === '') {
            throw new InvalidArgumentException('Vendor is required.');
        }
        if ($amountMinor <= 0) {
            throw new InvalidArgumentException('Amount must be above zero.');
        }
        $this->periods->assertOpen($date);
        $stored = $receipt ? $this->storage->store($receipt, $this->cur->id()) : null;

        return DB::transaction(function () use ($vendor, $date, $amountMinor, $categoryId, $notes, $stored) {
            $e = Expense::create(['vendor' => trim($vendor), 'expense_date' => $date, 'amount_minor' => $amountMinor, 'currency' => $this->cur->business()->currency, 'category_id' => $categoryId, 'notes' => $notes, 'created_by' => $this->cur->user()?->id]);
            if ($stored) {
                $e->receipts()->create($stored + ['uploaded_by' => $this->cur->user()?->id]);
            }
            $this->audit->record('expense.created', $e, null, ['vendor' => $vendor, 'amount_minor' => $amountMinor, 'receipt' => (bool) $stored]);

            return $e;
        });
    }

    public function void(Expense $e, string $reason): Expense
    {
        if (! $this->cur->can('expenses.manage')) {
            throw new ForbiddenAction('Your role cannot void expenses.');
        }
        if (mb_strlen(trim($reason)) < 8) {
            throw new InvalidArgumentException('A reason of at least 8 characters is required.');
        }
        $this->periods->assertOpen($e->expense_date);
        $e->update(['voided_at' => now(), 'void_reason' => $reason]);
        $this->audit->record('expense.voided', $e, null, null, $reason);

        return $e;
    }
}
