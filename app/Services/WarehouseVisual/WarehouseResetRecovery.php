<?php

namespace App\Services\WarehouseVisual;

use App\Models\InventoryMovement;
use App\Models\Location;
use App\Models\StockPallet;
use App\Models\User;
use App\Models\Warehouse;
use App\Models\WarehousePlanRevision;
use App\Services\Inventory\InventoryMovementService;
use App\Services\Locations\LocationIntegrityService;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use RuntimeException;

final class WarehouseResetRecovery
{
    public function __construct(
        private readonly LocationIntegrityService $locations,
        private readonly InventoryMovementService $movements,
    ) {}

    public function run(int $reference, bool $apply): array
    {
        return DB::transaction(function () use ($reference, $apply): array {
            $record = WarehousePlanRevision::query()->where('scenario', WarehouseLocationReset::BACKUP)->findOrFail($reference);
            $site = Warehouse::query()->lockForUpdate()->findOrFail($record->warehouse_id);
            $before = json_decode(Crypt::decryptString($record->geometry['payload']), true, flags: JSON_THROW_ON_ERROR);
            $drafts = WarehousePlanRevision::query()->where('warehouse_id', $site->id)->where('scenario', WarehouseDesigner::DRAFT);
            $published = WarehousePlanRevision::currentPublished($site->id);
            $draft = (clone $drafts)->latest('version')->first();
            $this->require($before['format'] === 1 && (int) $before['warehouse'] === $site->id
                && $published?->version === $record->version && $draft?->version === $before['draft_version'] + 1,
                'El plano cambió después del reinicio.');
            $this->require(($before['affected_tasks'] ?? 0) === 0,
                'El reinicio afectó a tareas operativas. La recuperación requiere una conciliación operativa.');

            $activeIds = array_values(array_filter(array_column($published->geometry['features'], 'location_id')));
            $catalog = $site->locations()->orderBy('id')->lockForUpdate()->pluck('id')->map(fn ($id) => (int) $id)->all();
            sort($activeIds);
            $this->require($catalog === $activeIds, 'El catálogo cambió después del reinicio.');
            foreach ($catalog as $id) {
                $this->require(array_sum($this->locations->referenceCounts($id)) === 0, 'Hay referencias operativas a las ubicaciones nuevas.');
            }

            $previous = WarehousePlanRevision::query()->where('warehouse_id', $site->id)->where('scenario', '')
                ->where('version', $before['published_version'])->first();
            $originalIds = array_column($before['locations'], 'id');
            $linkedIds = [
                ...array_column($before['draft']['links'] ?? [], 'location_id'),
                ...array_filter(array_column($previous?->geometry['features'] ?? [], 'location_id')),
            ];
            $this->require(! Location::query()->whereIntegerInRaw('id', $linkedIds)->where('warehouse_id', '!=', $site->id)->exists(),
                'El plano del respaldo contiene vínculos a otra nave.');
            $oldLocations = Location::query()->where('warehouse_id', $site->id)->whereIn('id', $originalIds)
                ->orderBy('id')->lockForUpdate()->get(['id', 'code', 'active', 'catalog_version'])->keyBy('id');
            foreach ($before['locations'] as $location) {
                $current = $oldLocations->get($location['id']);
                $this->require($current?->retired() && ! $current->active && $current->code === $location['code'],
                    'Una ubicación histórica cambió después del reinicio.');
            }

            $stock = DB::table('stock_pallets')->whereIn('id', array_column($before['stock'], 'id'))
                ->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            foreach ($before['stock'] as $batch) {
                $expected = array_replace($batch, ['location_id' => null, 'location_text' => null, 'unlocated_warehouse_id' => $site->id]);
                $current = (array) $stock->get($batch['id']);
                if (array_key_exists('pallet_count_evidenced', $current) && ! array_key_exists('pallet_count_evidenced', $expected)) {
                    $expected['pallet_count_evidenced'] = false;
                }
                $this->require($expected == $current, 'Alguna partida cambió después del reinicio.');
            }
            $operation = $before['retirement_operation'] ?? null;
            $this->require(! DB::table('inventory_movements')->where('id', '>', $before['last_movement'])
                ->whereIn('stock_pallet_id', $stock->keys())->when($operation, fn ($query) => $query->where('correlation_id', '<>', $operation))
                ->lockForUpdate()->first(), 'Hay movimientos posteriores al reinicio.');
            $this->require(! DB::table('stock_reservations')->whereIn('stock_pallet_id', $stock->keys())
                ->where('remaining_units', '>', 0)->lockForUpdate()->first(), 'Hay reservas activas.');

            $items = DB::table('items')->whereIn('id', array_column($before['defaults'], 'id'))
                ->orderBy('id')->lockForUpdate()->get(['id', 'default_location_id'])->keyBy('id');
            foreach ($before['defaults'] as $item) {
                $this->require($items->has($item['id']) && $items->get($item['id'])->default_location_id === null,
                    'Una ubicación por defecto cambió después del reinicio.');
            }

            $plan = ['warehouse' => $site->code, 'locations' => count($originalIds), 'stock' => $stock->count(),
                'defaults' => $items->count(), 'retired' => count($catalog)];
            if (! $apply) {
                return $plan;
            }

            DB::table('locations')->where('warehouse_id', $site->id)->whereIn('id', $catalog)
                ->update(['active' => false, 'catalog_version' => DB::raw('id')]);
            foreach ($before['locations'] as $location) {
                DB::table('locations')->where('warehouse_id', $site->id)->where('id', $location['id'])
                    ->update(['active' => $location['active'], 'catalog_version' => 0]);
            }
            foreach ($before['stock'] as $batch) {
                DB::table('stock_pallets')->where('id', $batch['id'])->update([
                    'location_id' => $batch['location_id'], 'location_text' => $batch['location_text'],
                    'unlocated_warehouse_id' => $batch['unlocated_warehouse_id'],
                ]);
            }
            if ($operation !== null) {
                $actor = User::query()->findOrFail($record->created_by);
                $originalMovements = InventoryMovement::query()->where('correlation_id', $operation)->orderBy('id')->get()->keyBy('stock_pallet_id');
                foreach (StockPallet::query()->whereKey($stock->keys())->with(['item', 'client', 'location.warehouse'])->orderBy('id')->get() as $batch) {
                    $after = $this->movements->snapshot($batch);
                    $movement = $originalMovements->get($batch->id);
                    $this->require($movement instanceof InventoryMovement, 'Falta el movimiento original de retirada.');
                    $this->movements->record(array_replace($after, ['location_id' => null]), $after, InventoryMovement::TRANSFER,
                        'location-reset-recovery:'.$record->id.':'.$batch->id, $operation,
                        user: $actor, metadata: ['reason' => 'location_reset_recovery'], reversalOfId: $movement->id);
                }
            }
            foreach ($before['defaults'] as $item) {
                DB::table('items')->where('id', $item['id'])->update(['default_location_id' => $item['default_location_id']]);
            }

            WarehousePlanRevision::create([
                'warehouse_id' => $site->id, 'scenario' => '', 'version' => $published->version + 1,
                'created_by' => $record->created_by,
                'geometry' => ($previous?->geometry ?? array_replace($published->geometry, ['features' => []])) + ['recovered_from' => $record->id],
            ]);
            WarehousePlanRevision::create([
                'warehouse_id' => $site->id, 'scenario' => WarehouseDesigner::DRAFT, 'version' => $draft->version + 1,
                'created_by' => $record->created_by, 'geometry' => ['document' => $before['draft'], 'recovered_from' => $record->id],
            ]);

            return $plan;
        }, 3);
    }

    private function require(bool $valid, string $message): void
    {
        if (! $valid) {
            throw new RuntimeException($message);
        }
    }
}
