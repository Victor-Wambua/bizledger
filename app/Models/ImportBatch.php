<?php

namespace App\Models;

use App\Tenancy\BelongsToBusiness;
use Illuminate\Database\Eloquent\Model;

class ImportBatch extends Model
{
    use BelongsToBusiness, NoDelete;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['problems' => 'array'];
    }

    public function account()
    {
        return $this->belongsTo(Account::class);
    }
}
