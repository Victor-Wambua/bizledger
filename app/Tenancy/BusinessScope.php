<?php

namespace App\Tenancy;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;

/**
 * The single tenant scope. Fails CLOSED: with no active business nothing is returned.
 */
class BusinessScope implements Scope
{
    public function apply(Builder $builder, Model $model): void
    {
        $id = app(CurrentBusiness::class)->id();
        if ($id === null) {
            $builder->whereRaw('1 = 0');

            return;
        }
        $builder->where($model->getTable().'.business_id', $id);
    }
}
