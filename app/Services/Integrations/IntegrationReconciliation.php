<?php

namespace App\Services\Integrations;

use App\Http\Middleware\IntegrationLabEnabled;
use App\Models\IntegrationConnection;
use App\Models\IntegrationShopVariant;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

final class IntegrationReconciliation
{
    public function __construct(
        private readonly IntegrationReadModels $reads,
        private readonly IntegrationStock $stock,
    ) {}

    public function run(?int $only = null): array
    {
        abort_unless(IntegrationLabEnabled::enabled(), 404);

        $totals = ['changes' => 0, 'discrepancies' => 0];
        $connections = IntegrationConnection::query()->whereNull('revoked_at')->where('expires_at', '>', now())
            ->when($only !== null, fn (Builder $query) => $query->whereKey($only));
        foreach ($connections->lazyById() as $connection) {
            $result = DB::transaction(fn (): array => $this->reconcile($connection->id), 3);
            $totals['changes'] += $result['changes'];
            $totals['discrepancies'] += $result['discrepancies'];
        }

        return $totals;
    }

    private function reconcile(int $id): array
    {
        $connection = IntegrationConnection::query()->lockForUpdate()->findOrFail($id);
        $result = ['changes' => 0, 'discrepancies' => 0];
        if (! $connection->isUsable()) {
            return $result;
        }

        if ($connection->permits('changes.read')) {
            foreach (IntegrationReadModels::SCOPES as $topic => $scope) {
                if ($connection->permits($scope)) {
                    $result['changes'] += $this->publishTopic($connection, $topic);
                }
            }
        }

        if ($connection->provider === 'shop_lab' && $connection->sync_enabled && $connection->permits('shop.manage')) {
            $variants = $connection->variants()->with(['item' => fn ($query) => $query->where('client_id', $connection->client_id)]);
            foreach ($variants->lazyById() as $variant) {
                $result['discrepancies'] += (int) $this->reconcileVariant($variant);
            }
            $connection->update(['last_synced_at' => now()]);
        }

        return $result;
    }

    private function publishTopic(IntegrationConnection $connection, string $topic): int
    {
        $latest = $connection->changes()->where('topic', $topic)->selectRaw('MAX(id)')->groupBy('entity_id');
        $previous = $connection->changes()->whereIn('id', $latest)->get()->keyBy('entity_id');
        $changes = 0;
        foreach ($this->reads->query($topic, $connection->client_id)->lazyById() as $row) {
            $payload = $this->reads->record($topic, $row);
            $changes += (int) $this->publish($connection, $topic, $row->id, $payload, $previous->pull($row->id)?->fingerprint);
        }

        foreach ($previous as $id => $old) {
            $changes += (int) $this->publish($connection, $topic, $id, ['deleted' => true], $old->fingerprint);
        }

        return $changes;
    }

    private function publish(IntegrationConnection $connection, string $topic, int $entity, array $data, ?string $previous): bool
    {
        $fingerprint = hash('sha256', json_encode($data, JSON_THROW_ON_ERROR));
        if ($previous === $fingerprint) {
            return false;
        }
        $connection->changes()->create([
            'topic' => $topic, 'entity_id' => $entity, 'payload' => $data, 'fingerprint' => $fingerprint, 'observed_at' => now(),
        ]);

        return true;
    }

    private function reconcileVariant(IntegrationShopVariant $variant): bool
    {
        $expected = $variant->item?->active ? $this->stock->forItem($variant->item)['available'] : 0;
        if ($variant->simulated_available === $expected) {
            return false;
        }

        $variant->update([
            'last_discrepancy' => $variant->simulated_available,
            'simulated_available' => $expected,
            'reconciled_at' => now(),
        ]);

        return true;
    }
}
