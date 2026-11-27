<?php

namespace App\Models;

use App\Tenancy\BelongsToBusiness;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/** Append-only. Undo is a negative row referencing the original. */
/**
 * @property int $id
 * @property int $amount_minor
 * @property-read Transaction $transaction
 * @property-read Invoice $invoice
 */
class PaymentAllocation extends Model
{
    use BelongsToBusiness;

    protected $guarded = [];

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Allocations are append-only'));
        static::deleting(fn () => throw new LogicException('Allocations are append-only'));
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    public function transaction(): BelongsTo
    {
        return $this->belongsTo(Transaction::class);
    }
}
