<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ReturnCase extends Model
{
    public const STATES = [
        'requested' => 'Solicitada', 'authorized' => 'Autorizada', 'inspection' => 'En inspección',
        'closed' => 'Resuelta', 'declined' => 'Denegada',
    ];

    protected $guarded = [];

    protected $hidden = ['creation_hash', 'portal_request_key'];

    protected function casts(): array
    {
        return [
            'requires_client_decision' => 'boolean',
            'authorized_at' => 'datetime', 'arrived_at' => 'datetime', 'closed_at' => 'datetime',
        ];
    }

    public function lines(): HasMany
    {
        return $this->hasMany(ReturnLine::class)->orderBy('id');
    }

    public function events(): HasMany
    {
        return $this->hasMany(ReturnEvent::class)->orderBy('id');
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }

    public function dispatch(): BelongsTo
    {
        return $this->belongsTo(GoodsDispatch::class, 'goods_dispatch_id');
    }
}
