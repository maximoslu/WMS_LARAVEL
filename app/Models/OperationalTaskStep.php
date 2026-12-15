<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class OperationalTaskStep extends Model
{
    public const CONFIRMED = 'confirmed';

    public const KINDS = ['check', 'physical', 'reservation'];

    public $timestamps = false;

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'position' => 'integer',
            'required' => 'boolean',
            'started_at' => 'immutable_datetime',
            'confirmed_at' => 'immutable_datetime',
            'evidence' => 'array',
        ];
    }
}
