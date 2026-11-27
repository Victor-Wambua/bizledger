<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** Profiles with business_id NULL are shipped presets visible to all; others are tenant-owned. */
class ImportProfile extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['mapping' => 'array'];
    }

    protected static function booted(): void
    {
        static::addGlobalScope('tenant', function (Builder $b) {
            $id = app(\App\Tenancy\CurrentBusiness::class)->id();
            $b->where(function ($q) use ($id) {
                $q->whereNull('import_profiles.business_id');
                if ($id !== null) {
                    $q->orWhere('import_profiles.business_id', $id);
                }
            });
        });
        static::creating(function ($m) {
            if ($m->business_id === null && app(\App\Tenancy\CurrentBusiness::class)->id() !== null) {
                $m->business_id = app(\App\Tenancy\CurrentBusiness::class)->id();
            }
        });
    }
}
