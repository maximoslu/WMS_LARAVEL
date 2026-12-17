<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;

class DispatchManifest extends Model
{
    protected $fillable = [
        'transport_service_id', 'client_id', 'warehouse_id', 'departure_date', 'cutoff_at',
        'vehicle_type', 'vehicle_plate', 'trailer_plate', 'created_by', 'signed_name', 'signed_by', 'signed_at',
    ];

    protected function casts(): array
    {
        return ['departure_date' => 'date', 'cutoff_at' => 'immutable_datetime', 'signed_at' => 'immutable_datetime'];
    }

    public function transportService(): BelongsTo
    {
        return $this->belongsTo(DispatchTransportService::class);
    }

    public function shipments(): HasMany
    {
        return $this->hasMany(DispatchManifestShipment::class);
    }

    public function units(): HasManyThrough
    {
        return $this->hasManyThrough(DispatchManifestUnit::class, DispatchManifestShipment::class);
    }
}
