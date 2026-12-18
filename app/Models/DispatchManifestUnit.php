<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DispatchManifestUnit extends Model
{
    public $timestamps = false;

    protected $fillable = ['code', 'kind', 'source_reference', 'quantity_units', 'verified_by', 'pda_device_id', 'verified_at'];

    protected function casts(): array
    {
        return ['verified_at' => 'immutable_datetime'];
    }

    public function shipment(): BelongsTo
    {
        return $this->belongsTo(DispatchManifestShipment::class, 'dispatch_manifest_shipment_id');
    }
}
