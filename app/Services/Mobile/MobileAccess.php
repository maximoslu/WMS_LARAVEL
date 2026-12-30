<?php

namespace App\Services\Mobile;

use App\Models\GoodsReceipt;
use App\Models\OperationalTaskScope;
use App\Models\Role;
use App\Models\User;
use App\Services\GoodsReceipts\InboundNotices;
use App\Services\Stock\PutawayPilot;
use Illuminate\Database\Eloquent\Builder;

final class MobileAccess
{
    public function __construct(
        private readonly InboundNotices $notices,
        private readonly PutawayPilot $putaway,
    ) {}

    public function capabilities(User $user): array
    {
        if (! $this->canReadDocuments($user)) {
            return [];
        }

        $capability = ['key' => 'documents.read'];
        if ($user->hasRole(Role::CLIENTE)) {
            $capability['clientIds'] = [(string) $user->client_id];
        } elseif (! $this->globalExecutive($user)) {
            $scopes = $this->documentScopes($user)->limit(1000)->get(['client_id', 'warehouse_id']);
            $capability['clientIds'] = $scopes->pluck('client_id')->unique()->map(fn ($id) => (string) $id)->values()->all();
            $capability['warehouseIds'] = $scopes->pluck('warehouse_id')->unique()->map(fn ($id) => (string) $id)->values()->all();
        }

        $keys = match (true) {
            $this->portalOwner($user) => [
                'portal.overview', 'stock.read', 'orders.read', 'receipts.read',
                'shipments.read', 'incidents.read', 'experience.read',
            ],
            $this->globalExecutive($user) => [
                'executive.read', 'stock.read', 'orders.read', 'receipts.read',
                'shipments.read', 'incidents.read', 'alerts.read', 'receipts.confirm', 'receipts.history',
                'tasks.read', 'placements.read', 'notifications.inbound',
            ],
            default => [
                'stock.read', 'receipts.read', 'incidents.read', 'alerts.read', 'receipts.confirm',
                'receipts.history', 'tasks.read', 'placements.read', 'notifications.inbound',
            ],
        };
        if (! $this->globalExecutive($user) && $this->canReadExecutive($user)) {
            $keys[] = 'executive.read';
        }
        if ($user->hasRole(Role::ALMACEN) && $this->hasOperationalScope($user)) {
            $keys[] = 'tasks.acquire';
        }
        if ($this->canRelocateStock($user)) {
            $keys[] = 'stock.relocate';
        }
        if ($this->putaway->enabled() && in_array('tasks.read', $keys, true)) {
            $keys[] = 'putaway.read';
        }
        $scope = array_diff_key($capability, ['key' => true]);

        return [$capability, ...array_map(fn (string $key): array => ['key' => $key] + $scope, $keys)];
    }

    public function canReadDocuments(User $user): bool
    {
        if (! $user->active || $user->portal_permissions !== null) {
            return false;
        }

        return $this->portalOwner($user) || $this->hasOperationalScope($user);
    }

    public function portalOwner(User $user): bool
    {
        return $user->active && $user->hasRole(Role::CLIENTE) && $user->portal_permissions === null
            && $user->client?->active === true;
    }

    public function globalExecutive(User $user): bool
    {
        return $user->active && $user->isSuperAdmin() && $user->client_id === null && $user->portal_permissions === null;
    }

    public function canReadExecutive(User $user): bool
    {
        return $this->globalExecutive($user)
            || ($user->canAccessRole(Role::ADMINISTRACION) && $this->hasOperationalScope($user));
    }

    public function hasOperationalScope(User $user): bool
    {
        return $user->active && $user->portal_permissions === null && $user->canAccessRole(Role::ALMACEN)
            && ($this->globalExecutive($user) || $this->documentScopes($user)->exists());
    }

    public function canRelocateStock(User $user): bool
    {
        return app()->environment('local', 'testing') && config('mobile.relocations_enabled') === true
            && $this->hasOperationalScope($user);
    }

    public function firstOperationalScope(User $user): ?OperationalTaskScope
    {
        return $this->documentScopes($user)->orderBy('client_id')->orderBy('warehouse_id')->first();
    }

    public function visibleReceiptDocuments(User $user): Builder
    {
        return $this->visibleReceipts($user)->whereNotNull('document_path')
            ->whereIn('document_mime', ['application/pdf', 'text/plain']);
    }

    public function visibleReceipts(User $user): Builder
    {
        if ($user->hasRole(Role::CLIENTE)) {
            $query = GoodsReceipt::query()->where('client_id', $user->client_id)->whereNotNull('document_path')->where('document_path', '<>', '');
        } else {
            // Conserva la política de avisos de entrada. Las entradas heredadas de un
            // operario requieren que todas sus líneas correspondan a una nave autorizada.
            $query = $this->notices->visibleReceipts($user);
            if ($user->client_id !== null) {
                $query->where('client_id', $user->client_id);
            }
            if (! $this->globalExecutive($user)) {
                $warehouses = $this->documentScopes($user)->select('warehouse_id')
                    ->whereColumn('operational_task_scopes.client_id', 'goods_receipts.client_id');
                $query->whereIn('client_id', $this->documentScopes($user)->select('client_id'))
                    ->where(fn (Builder $receipts) => $receipts->whereNotNull('inbound_notice_id')
                        ->orWhere(fn (Builder $legacy) => $legacy->whereHas('lines')
                            ->whereDoesntHave('lines', fn (Builder $lines) => $lines
                                ->whereDoesntHave('location', fn (Builder $locations) => $locations->whereIn('warehouse_id', $warehouses)))));
            }
        }

        return $query->whereHas('client', fn (Builder $client) => $client->where('active', true))
            ->where(fn (Builder $receipts) => $receipts->whereNull('inbound_notice_id')
                ->orWhereHas('inboundNotice', fn (Builder $notice) => $notice
                    ->whereColumn('inbound_notices.client_id', 'goods_receipts.client_id')));
    }

    private function documentScopes(User $user): Builder
    {
        return OperationalTaskScope::query()->where('user_id', $user->id)->where('enabled', true)
            ->when($user->client_id !== null, fn (Builder $scope) => $scope->where('client_id', $user->client_id))
            ->whereExists(fn ($clients) => $clients->selectRaw('1')->from('clients')->where('active', true)
                ->whereColumn('id', 'operational_task_scopes.client_id'))
            ->whereExists(fn ($warehouses) => $warehouses->selectRaw('1')->from('warehouses')->where('active', true)
                ->whereColumn('id', 'operational_task_scopes.warehouse_id')
                ->where(fn ($allowed) => $allowed->whereNull('client_id')
                    ->orWhereColumn('client_id', 'operational_task_scopes.client_id')));
    }
}
