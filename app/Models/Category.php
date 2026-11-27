<?php

namespace App\Models;

use App\Tenancy\BelongsToBusiness;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property string $name
 * @property string $kind
 */
class Category extends Model
{
    use BelongsToBusiness;

    protected $guarded = [];
}
