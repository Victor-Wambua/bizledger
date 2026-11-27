<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Tenancy\CurrentBusiness;
use Illuminate\Database\Eloquent\Model;

class AuditService
{
    public function record(string $action, ?Model $entity = null, ?array $before = null, ?array $after = null, ?string $reason = null): AuditLog
    {
        $cur = app(CurrentBusiness::class);

        return AuditLog::create([
            'business_id' => $cur->id(),
            'user_id' => $cur->user()?->id,
            'action' => $action,
            'entity_type' => $entity ? class_basename($entity) : null,
            'entity_id' => $entity?->getKey(),
            'before' => $before,
            'after' => $after,
            'reason' => $reason,
            'ip' => app()->bound('request') ? request()->ip() : null,
        ]);
    }
}
