<?php

namespace App\Models;

use App\Tenancy\BelongsToBusiness;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property string $path
 * @property string $mime
 * @property string $original_name
 */
class Receipt extends Model
{
    use BelongsToBusiness, NoDelete;

    protected $guarded = [];
}
