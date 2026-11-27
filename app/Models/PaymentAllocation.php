<?php

namespace App\Models;

use App\Tenancy\BelongsToBusiness;
use Illuminate\Database\Eloquent\Model;
use LogicException;

/** Append-only. Undo is a negative row referencing the original. */
class PaymentAllocation extends Model
{
    use BelongsToBusiness;

    protected $guarded = [];

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Allocations are append-only'));
        static::deleting(fn () => throw new LogicException('Allocations are append-only'));
    }

    public function invoice()
    {
        return $this->belongsTo(Invoice::class);
    }

    public function transaction()
    {
        return $this->belongsTo(Transaction::class);
    }
}
