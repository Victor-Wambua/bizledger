<?php

namespace App\Tenancy;

use App\Models\Business;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use RuntimeException;

trait BelongsToBusiness
{
    public static function bootBelongsToBusiness(): void
    {
        static::addGlobalScope(new BusinessScope);
        static::creating(function ($model) {
            $current = app(CurrentBusiness::class)->id();
            if ($model->business_id === null) {
                if ($current === null) {
                    throw new RuntimeException('No active business: refusing to create tenant-owned record');
                }
                $model->business_id = $current;
            } elseif ($current !== null && (int) $model->business_id !== $current) {
                throw new RuntimeException('Cross-tenant write refused');
            }
        });
        static::updating(function ($model) {
            if ($model->isDirty('business_id')) {
                throw new RuntimeException('business_id is immutable');
            }
        });
    }

    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class)->withoutGlobalScopes();
    }
}
