<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ReturnLine extends Model
{
    public const STATES = [
        'expected' => 'Esperada', 'pending' => 'Pendiente de inspección', 'inspected' => 'Inspeccionada',
        'missing' => 'Faltante', 'accepted' => 'Reincorporada', 'held' => 'En cuarentena', 'rejected' => 'Rechazada',
    ];

    public const CLASSIFICATIONS = [
        'conforming' => 'Conforme', 'damaged' => 'Dañada', 'reprocess' => 'Reprocesado',
        'discard' => 'Merma', 'unidentified' => 'Sin identificar',
    ];

    protected $guarded = [];

    protected $hidden = ['evidence_path', 'evidence_mime', 'evidence_hash', 'operation_key', 'creation_hash', 'observations'];

    protected function casts(): array
    {
        return ['observations' => 'array'];
    }

    public function returnCase(): BelongsTo
    {
        return $this->belongsTo(ReturnCase::class);
    }

    public function receipt(): BelongsTo
    {
        return $this->belongsTo(GoodsReceipt::class, 'goods_receipt_id');
    }

    public function movement(): BelongsTo
    {
        return $this->belongsTo(InventoryMovement::class, 'inventory_movement_id');
    }

    public function inspector(): BelongsTo
    {
        return $this->belongsTo(User::class, 'inspected_by');
    }
}
