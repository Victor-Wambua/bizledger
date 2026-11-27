<?php

namespace App\Models;

use App\Tenancy\BelongsToBusiness;
use Illuminate\Database\Eloquent\Model;

class PeriodLock extends Model
{
    use BelongsToBusiness, NoDelete;

    protected $guarded = [];

    protected $attributes = ['status' => 'closed'];
}
