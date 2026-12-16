<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class InboundNotice extends Model
{
    protected $fillable = [
        'client_id', 'warehouse_id', 'supplier_id', 'booking_id', 'created_by', 'expected_on', 'notes',
        'external_source', 'external_id', 'external_key', 'external_fingerprint',
    ];

    protected $hidden = ['external_key', 'external_fingerprint'];

    protected function casts(): array
    {
        return ['expected_on' => 'date'];
    }

    public function referenceCode(): string
    {
        return 'AV-'.str_pad((string) $this->id, 6, '0', STR_PAD_LEFT);
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }

    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class);
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    public function lines(): HasMany
    {
        return $this->hasMany(InboundNoticeLine::class);
    }

    public function receipts(): HasMany
    {
        return $this->hasMany(GoodsReceipt::class);
    }

    public function history(): HasMany
    {
        return $this->hasMany(AuditLog::class, 'auditable_id')->where('auditable_type', $this->getMorphClass());
    }
}
