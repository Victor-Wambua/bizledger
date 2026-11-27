<?php

namespace App\Models;

use App\Tenancy\BelongsToBusiness;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $transaction_id
 * @property string $target_type
 * @property int $target_id
 * @property int $score
 * @property array<int,array<string,mixed>> $breakdown
 * @property string $state
 * @property-read Transaction $transaction
 */
class ReconciliationMatch extends Model
{
    use BelongsToBusiness, NoDelete;

    protected $guarded = [];

    protected $attributes = ['state' => 'proposed'];

    protected function casts(): array
    {
        return ['breakdown' => 'array', 'decided_at' => 'datetime'];
    }

    public function transaction(): BelongsTo
    {
        return $this->belongsTo(Transaction::class);
    }
}
