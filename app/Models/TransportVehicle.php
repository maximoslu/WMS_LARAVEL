<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

final class TransportVehicle extends Model
{
    protected $fillable = [
        'plate', 'vehicle_type', 'owner_name', 'owner_tax_id', 'monge', 'pallet_capacity', 'payload_kg', 'active',
    ];

    protected $casts = ['monge' => 'boolean', 'active' => 'boolean'];

    public static function mongeOptions(): array
    {
        return self::query()->where('monge', true)->where('active', true)
            ->orderBy('plate')->pluck('vehicle_type', 'plate')->all();
    }
}
