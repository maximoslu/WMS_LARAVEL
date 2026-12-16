<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class InboundNoticeLine extends Model
{
    public $timestamps = false;

    protected $fillable = ['item_id', 'expected_units'];

    protected function casts(): array
    {
        return ['expected_units' => 'integer'];
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class);
    }
}
