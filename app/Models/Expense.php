<?php

namespace App\Models;

use App\Tenancy\BelongsToBusiness;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $vendor
 * @property Carbon $expense_date
 * @property int $amount_minor
 * @property Carbon|null $voided_at
 * @property-read Collection<int,Receipt> $receipts
 */
class Expense extends Model
{
    use BelongsToBusiness, NoDelete;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['expense_date' => 'date:Y-m-d', 'voided_at' => 'datetime'];
    }

    public function receipts(): HasMany
    {
        return $this->hasMany(Receipt::class);
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }
}
