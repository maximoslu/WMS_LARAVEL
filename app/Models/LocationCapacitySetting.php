<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

final class LocationCapacitySetting extends Model
{
    protected $primaryKey = 'location_id';

    public $incrementing = false;

    protected $fillable = ['location_id', 'version', 'facts'];

    protected function casts(): array
    {
        return ['facts' => 'array', 'version' => 'integer'];
    }
}
