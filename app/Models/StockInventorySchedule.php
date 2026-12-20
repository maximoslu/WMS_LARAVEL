<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class StockInventorySchedule extends Model
{
    protected $fillable = ['created_by', 'scope', 'interval_days', 'next_date', 'active', 'last_result'];

    protected function casts(): array
    {
        return ['scope' => 'array', 'next_date' => 'immutable_date', 'active' => 'boolean'];
    }
}
