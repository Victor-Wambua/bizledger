<?php

namespace App\Models;

use App\Tenancy\BelongsToBusiness;
use Illuminate\Database\Eloquent\Model;

class Invoice extends Model
{
    use BelongsToBusiness, NoDelete;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['issue_date' => 'date:Y-m-d', 'due_date' => 'date:Y-m-d', 'sent_at' => 'datetime', 'voided_at' => 'datetime'];
    }

    public function customer()
    {
        return $this->belongsTo(Customer::class);
    }

    public function items()
    {
        return $this->hasMany(InvoiceItem::class);
    }

    public function allocations()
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
