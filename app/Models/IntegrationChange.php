<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class IntegrationChange extends Model
{
    public $timestamps = false;

    protected $fillable = ['topic', 'entity_id', 'fingerprint', 'payload', 'observed_at'];

    protected function casts(): array
    {
        return ['payload' => 'array', 'observed_at' => 'datetime'];
    }
}
