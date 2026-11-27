<?php

namespace App\Models;

use App\Tenancy\BelongsToBusiness;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use LogicException;

/** Append-only audit trail. Updates and deletes are refused. */
/**
 * @property int $id
 * @property Carbon $created_at
 * @property string $action
 * @property-read User|null $user
 */
class AuditLog extends Model
{
    use BelongsToBusiness;

    public $timestamps = false;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['before' => 'array', 'after' => 'array', 'created_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Audit log is append-only'));
        static::deleting(fn () => throw new LogicException('Audit log is append-only'));
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class)->withoutGlobalScopes();
    }
}
