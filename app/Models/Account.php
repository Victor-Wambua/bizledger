<?php

namespace App\Models;

use App\Tenancy\BelongsToBusiness;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property string $name
 * @property string $kind
 * @property int $opening_minor
 */
class Account extends Model
{
    use BelongsToBusiness;

    protected $guarded = [];

    public function transactions(): HasMany
    {
        return $this->hasMany(Transaction::class);
    }

    public function balanceMinor(?string $asOf = null): int
    {
        $q = Transaction::where('account_id', $this->id);
        if ($asOf) {
            $q->where('posted_on', '<=', $asOf);
        }

        return (int) $this->opening_minor + (int) $q->sum('amount_minor');
    }
}
