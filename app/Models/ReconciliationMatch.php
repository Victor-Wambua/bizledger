<?php

namespace App\Models;

use App\Tenancy\BelongsToBusiness;
use Illuminate\Database\Eloquent\Model;

class ReconciliationMatch extends Model
{
    use BelongsToBusiness, NoDelete;

    protected $guarded = [];

    protected $attributes = ['state' => 'proposed'];

    protected function casts(): array
    {
        return ['breakdown' => 'array', 'decided_at' => 'datetime'];
    }

    public function transaction()
    {
        return $this->belongsTo(Transaction::class);
    }
}
