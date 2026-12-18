<?php

namespace App\Services\Integrations;

use App\Http\Middleware\IntegrationLabEnabled;
use App\Models\IntegrationConnection;
use App\Models\IntegrationOperation;
use App\Models\Role;
use App\Models\User;
use App\Services\Audit\AuditLogService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

final class ClientIntegrationCatalog
{
    public const PROVIDERS = [
        'erp_lab' => ['name' => 'ERP de laboratorio', 'contract' => 'u10-erp-v1'],
        'shop_lab' => ['name' => 'Tienda de laboratorio', 'contract' => 'u10-shop-v1'],
        'carrier_lab' => ['name' => 'Transportista de laboratorio', 'contract' => 'u10-carrier-v1'],
    ];

    public function __construct(private readonly AuditLogService $audit) {}

    /**
     * Internal read contract. The caller must authorize the portal capability for this client.
     */
    public function connections(int $authorizedClientId): array
    {
        abort_unless(IntegrationLabEnabled::enabled(), 404);

        return IntegrationConnection::query()->where('client_id', $authorizedClientId)
            ->with(['client', 'actor.role'])->withCount('variants')->orderBy('name')->orderBy('id')->get()->map(fn (IntegrationConnection $connection): array => [
                'id' => $connection->id,
                'name' => $connection->name,
                'provider' => $connection->provider,
                'provider_name' => self::PROVIDERS[$connection->provider]['name'],
                'contract' => self::PROVIDERS[$connection->provider]['contract'],
                'validation' => 'tested_in_lab',
                'simulated' => true,
                'store_code' => $connection->store_code,
                'store_name' => $connection->store_name,
                'sync_enabled' => $connection->sync_enabled,
                'variants_count' => $connection->variants_count,
                'last_synced_at' => $connection->last_synced_at?->toISOString(),
                'expires_at' => $connection->expires_at->toISOString(),
                'revoked' => $connection->revoked_at !== null,
                'availability' => match ($connection->availability()) {
                    'active' => 'active', 'expired' => 'expired', 'revoked' => 'revoked', default => 'unavailable',
                },
            ])->all();
    }

    public function orderSync(int $authorizedClientId, int $connectionId): array
    {
        abort_unless(IntegrationLabEnabled::enabled(), 404);
        $connection = IntegrationConnection::query()->where('client_id', $authorizedClientId)->findOrFail($connectionId);

        return $connection->operations()
            ->whereIn('kind', [IntegrationOperation::ORDER, IntegrationOperation::SHOP_CHANGE, IntegrationOperation::SHOP_CANCEL])
            ->latest('id')->limit(50)->get()->map(fn (IntegrationOperation $operation): array => [
                'external_id' => $operation->payload['order'] ?? $operation->external_id, 'kind' => $operation->kind,
                'status' => $operation->status, 'updated_at' => $operation->updated_at->toISOString(),
            ])->all();
    }

    /**
     * The portal calls this for the authorized account holder only. Its delegated access is read-only.
     */
    public function configureStore(User $holder, int $connectionId, array $input): void
    {
        abort_unless(IntegrationLabEnabled::enabled(), 404);
        abort_unless($holder->active && $holder->hasRole(Role::CLIENTE) && $holder->client?->active && $holder->getAttribute('portal_permissions') === null, 403);
        $data = Validator::make($input, [
            'store_name' => ['required', 'string', 'max:100'],
            'sync_enabled' => ['required', 'boolean'],
        ])->validate();

        DB::transaction(function () use ($holder, $connectionId, $data): void {
            $connection = IntegrationConnection::query()->where('client_id', $holder->client_id)
                ->where('provider', 'shop_lab')->lockForUpdate()->findOrFail($connectionId);
            abort_unless($connection->isUsable(), 409);
            $connection->update($data);
            $this->audit->record(
                event: 'integration_store_configured', module: 'integrations', description: 'Preferencias de tienda de laboratorio actualizadas.',
                auditable: $connection, user: $holder, clientId: $connection->client_id, newValues: $data,
            );
        }, 3);
    }
}
