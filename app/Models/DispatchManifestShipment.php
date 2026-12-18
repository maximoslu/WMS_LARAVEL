<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class DispatchManifestShipment extends Model
{
    protected $fillable = [
        'goods_dispatch_id', 'assigned_by', 'previous_transport', 'delivered_to', 'delivered_by', 'delivered_at',
    ];

    protected function casts(): array
    {
        return ['previous_transport' => 'array', 'delivered_at' => 'immutable_datetime'];
    }

    public function dispatch(): BelongsTo
    {
        return $this->belongsTo(GoodsDispatch::class, 'goods_dispatch_id');
    }

    public function manifest(): BelongsTo
    {
        return $this->belongsTo(DispatchManifest::class, 'dispatch_manifest_id');
    }

    public function units(): HasMany
    {
        return $this->hasMany(DispatchManifestUnit::class);
    }

    public function incidents(): HasMany
    {
        return $this->hasMany(DispatchDeliveryIncident::class)->latest('id');
    }

    public function carrier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'carrier_user_id');
    }

    public function stage(): string
    {
        return match (true) {
            $this->delivered_at !== null => 'Entregado',
            $this->dispatch->sent_at !== null => 'Expedido',
            $this->manifest->signed_at !== null => 'Cargado',
            $this->units->contains(fn (DispatchManifestUnit $unit) => $unit->verified_at !== null) => 'Carga parcial',
            default => 'Preparado',
        };
    }
}
