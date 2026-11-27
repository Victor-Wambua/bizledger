<?php

namespace App\Models;

use App\Tenancy\BelongsToBusiness;
use Illuminate\Database\Eloquent\Model;

class Expense extends Model
{
    use BelongsToBusiness, NoDelete;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['expense_date' => 'date:Y-m-d', 'voided_at' => 'datetime'];
    }

    public function receipts()
    {
        return $this->hasMany(Receipt::class);
    }

    public function category()
    {
        return $this->belongsTo(Category::class);
    }
}
