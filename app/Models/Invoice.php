<?php

namespace App\Models;

use App\Tenancy\BelongsToBusiness;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $customer_id
 * @property string $number
 * @property Carbon $issue_date
 * @property Carbon $due_date
 * @property string $status
 * @property int $total_minor
 * @property-read Customer $customer
 */
class Invoice extends Model
{
    use BelongsToBusiness, NoDelete;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['issue_date' => 'date:Y-m-d', 'due_date' => 'date:Y-m-d', 'sent_at' => 'datetime', 'voided_at' => 'datetime'];
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(InvoiceItem::class);
    }

    public function allocations(): HasMany
    {
        return $this->hasMany(PaymentAllocation::class);
    }

    public function paidMinor(): int
    {
        return (int) $this->allocations()->sum('amount_minor');
    }

    public function outstandingMinor(): int
    {
        return $this->status === 'void' || $this->status === 'draft' ? 0 : $this->total_minor - $this->paidMinor();
    }

    /** Display status including derived "overdue". */
    public function displayStatus(?string $today = null): string
    {
        $today ??= now()->toDateString();
        if (in_array($this->status, ['sent', 'part_paid'], true) && $this->due_date->toDateString() < $today) {
            return 'overdue';
        }

        return $this->status;
    }
}
