<?php

namespace App\Models;

use App\Tenancy\BelongsToBusiness;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property string $ability
 */
class ApiToken extends Model
{
    use BelongsToBusiness;

    protected $guarded = [];

    protected $hidden = ['token_hash'];
}
