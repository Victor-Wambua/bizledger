<?php

namespace App\Models;

use App\Tenancy\BelongsToBusiness;
use Illuminate\Database\Eloquent\Model;

class InvoiceItem extends Model
{
    use BelongsToBusiness, NoDelete;

    protected $guarded = [];
}
