<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StockInventoryReading extends Model
{
    protected $fillable = ['user_id', 'version', 'round', 'physical_units', 'scans'];

    protected function casts(): array
    {
        return ['scans' => 'array'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
