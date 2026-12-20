<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class IntegrationConnection extends Model
{
    public const SCOPES = ['items.read', 'stock.read', 'orders.read', 'orders.write', 'shipments.read', 'transport.write', 'webhooks.read', 'buyer.grants', 'receipts.read', 'returns.read', 'changes.read', 'shop.manage', 'connections.read', 'receipts.write', 'returns.write'];

    protected $attributes = ['provider' => 'erp_lab', 'sync_enabled' => false];

    protected $fillable = ['client_id', 'actor_id', 'name', 'token_hash', 'scopes', 'webhook_secret', 'simulate_failure', 'expires_at', 'revoked_at', 'provider', 'store_code', 'store_name', 'sync_enabled', 'last_synced_at'];

    protected $hidden = ['token_hash', 'webhook_secret'];

    protected function casts(): array
    {
        return [
            'scopes' => 'array',
            'webhook_secret' => 'encrypted',
            'simulate_failure' => 'boolean',
            'sync_enabled' => 'boolean',
            'last_synced_at' => 'datetime',
            'expires_at' => 'datetime',
            'revoked_at' => 'datetime',
        ];
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }

    public function operations(): HasMany
    {
        return $this->hasMany(IntegrationOperation::class, 'connection_id');
    }

    public function variants(): HasMany
    {
        return $this->hasMany(IntegrationShopVariant::class, 'connection_id');
    }

    public function changes(): HasMany
    {
        return $this->hasMany(IntegrationChange::class, 'connection_id');
    }

    public function permits(string $scope): bool
    {
        return in_array($scope, $this->scopes, true);
    }

    public function isUsable(): bool
    {
        return $this->availability() === 'active';
    }

    public function availability(): string
    {
        return match (true) {
            $this->revoked_at !== null => 'revoked',
            ! $this->expires_at->isFuture() => 'expired',
            ! $this->client?->active => 'client_inactive',
            ! $this->actor?->active || ! $this->actor->canAccessRole(Role::ADMINISTRACION)
                || ($this->actor->client_id !== null && (int) $this->actor->client_id !== (int) $this->client_id) => 'issuer_unavailable',
            default => 'active',
        };
    }
}
