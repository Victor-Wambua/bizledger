<?php

namespace App\Models;

use App\Tenancy\BelongsToBusiness;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;
use LogicException;

/**
 * A ledger line. Financial fields are immutable after creation; corrections are made by
 * posting a reversal plus a replacement (TransactionService). Only classification metadata
 * (category, recon_state, transfer_group) may change, and only through audited services.
 */
/**
 * @property int $id
 * @property int $business_id
 * @property int $account_id
 * @property Carbon $posted_on
 * @property string|null $posted_time
 * @property string $description
 * @property string|null $reference
 * @property int $amount_minor
 * @property string $kind
 * @property int|null $reverses_id
 * @property int|null $replaces_id
 * @property int|null $category_id
 * @property string|null $category_source
 * @property string $recon_state
 * @property string|null $transfer_group
 * @property string $origin
 * @property array<string,mixed>|null $raw
 * @property-read Account $account
 * @property-read Category|null $category
 */
class Transaction extends Model
{
    use BelongsToBusiness, NoDelete;

    protected $guarded = [];

    protected $attributes = ['recon_state' => 'unmatched', 'kind' => 'import'];

    public const IMMUTABLE = ['account_id', 'posted_on', 'posted_time', 'description', 'reference', 'amount_minor', 'currency', 'kind', 'reverses_id', 'replaces_id', 'fingerprint', 'import_batch_id', 'raw', 'counterparty'];

    protected function casts(): array
    {
        return ['raw' => 'array', 'posted_on' => 'date:Y-m-d', 'amount_minor' => 'integer'];
    }

    protected static function booted(): void
    {
        static::updating(function (self $t) {
            foreach (self::IMMUTABLE as $f) {
                if ($t->isDirty($f)) {
                    throw new LogicException("Transaction field {$f} is immutable; post a correction instead.");
                }
            }
        });
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class);
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function reversal(): HasOne
    {
        return $this->hasOne(self::class, 'reverses_id');
    }

    public function isReversed(): bool
    {
        return $this->reversal()->exists();
    }

    public function monthKey(): string
    {
        return $this->posted_on->format('Y-m');
    }
}
