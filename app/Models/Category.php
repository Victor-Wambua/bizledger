<?php

namespace App\Models;

use App\Tenancy\BelongsToBusiness;
use Illuminate\Database\Eloquent\Model;

class Category extends Model
{
    use BelongsToBusiness;

    protected $guarded = [];
}
