<?php

namespace App\Services\Locations;

use App\Models\Location;
use App\Models\User;
use App\Models\Warehouse;
use App\Models\WarehousePlanRevision;
use App\Services\WarehouseVisual\WarehouseDesigner;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

final class LocationManagementSelection
{
    public const FILTER_FIELDS = ['warehouse_id', 'search', 'status', 'aisle', 'rack', 'zone', 'occupancy'];

    public function __construct(
        private readonly LocationRetirement $retirement,
        private readonly WarehouseDesigner $designer,
    ) {}

    public function filters(array $input): array
    {
        $text = static fn (string $key): string => is_scalar($input[$key] ?? null)
            ? mb_substr(trim((string) $input[$key]), 0, 100)
            : '';

        return [
            'warehouse_id' => is_scalar($input['warehouse_id'] ?? null) ? max(0, (int) $input['warehouse_id']) : 0,
            'search' => $text('search'),
            'status' => match ($text('status')) {
                'all', 'inactive', 'virtual' => $text('status'),
                default => 'active',
            },
            'aisle' => $text('aisle'),
            'rack' => $text('rack'),
            'zone' => $text('zone'),
            'occupancy' => match ($text('occupancy')) {
                'occupied', 'empty' => $text('occupancy'),
                default => '',
            },
        ];
    }

    /** @return Builder<Location> */
    public function query(array $filters): Builder
    {
        $search = '%'.strtr($filters['search'], ['!' => '!!', '%' => '!%', '_' => '!_']).'%';
        $query = Location::query()->catalog()
            ->whereHas('warehouse', fn (Builder $warehouses) => $warehouses->where('active', true))
            ->when($filters['warehouse_id'], fn (Builder $locations, int $id) => $locations->where('warehouse_id', $id))
            ->when($filters['search'] !== '', fn (Builder $locations) => $locations->where(
                fn (Builder $fields) => $fields->whereRaw("UPPER(code) LIKE UPPER(?) ESCAPE '!'", [$search])
                    ->orWhereRaw("UPPER(name) LIKE UPPER(?) ESCAPE '!'", [$search])
                    ->orWhereHas('codeAliases', fn (Builder $aliases) => $aliases
                        ->whereColumn('location_code_aliases.warehouse_id', 'locations.warehouse_id')
                        ->whereRaw("UPPER(location_code_aliases.code) LIKE UPPER(?) ESCAPE '!'", [$search]))
            ))
            ->when($filters['status'] === 'active', fn (Builder $locations) => $locations->where('active', true))
            ->when($filters['status'] === 'inactive', fn (Builder $locations) => $locations->where('active', false))
            ->when($filters['status'] === 'virtual', fn (Builder $locations) => $locations->whereRaw('1 = 0'))
            ->when($filters['occupancy'] === 'occupied', fn (Builder $locations) => $locations->whereHas(
                'stockPallets', fn (Builder $stock) => $stock->withPhysicalStock()
            ))
            ->when($filters['occupancy'] === 'empty', fn (Builder $locations) => $locations->whereDoesntHave(
                'stockPallets', fn (Builder $stock) => $stock->withPhysicalStock()
            ));

        foreach (['aisle', 'rack', 'zone'] as $field) {
            $query->when($filters[$field] !== '', fn (Builder $locations) => $locations
                ->whereRaw("UPPER($field) = UPPER(?)", [$filters[$field]]));
        }

        return $query;
    }

    public function run(User $actor, string $action, array $filters, array $selection, ?string $token, bool $confirmStock): array
    {
        abort_unless($actor->canManageWarehouseStructures(), 403);

        return DB::transaction(function () use ($actor, $action, $filters, $selection, $token, $confirmStock): array {
            $site = $this->lockSelectionWarehouse($filters['warehouse_id'], $selection);
            $query = $this->query(array_replace($filters, ['warehouse_id' => $site->id]));
            $selectionIds = $selection['all'] ? $selection['excluded'] : $selection['ids'];
            $this->designer->assertLinkOwnership($site, $selectionIds);
            $matching = (clone $query)->whereIntegerInRaw('id', $selectionIds)->orderBy('id')->lockForUpdate()->get();
            abort_unless($matching->count() === count($selectionIds), $token === null ? 422 : 409,
                'La selección cambió o contiene ubicaciones fuera del catálogo filtrado de esta nave.');
            $locations = $selection['all']
                ? $query->whereIntegerNotInRaw('id', $selectionIds)->orderBy('id')->lockForUpdate()->get()
                : $matching;
            abort_if($locations->isEmpty(), $token === null ? 422 : 409, 'La selección ya no contiene ubicaciones físicas.');
            $impact = $this->retirement->impact($locations);
            $active = $action === 'activate';
            $changing = $locations->filter(fn (Location $location): bool => $location->active !== $active);
            if ($action !== 'retire') {
                $guarded = DB::table('pilot_location_write_guards')->whereIn('location_id', $changing->modelKeys())
                    ->orderBy('location_id')->lockForUpdate()->pluck('location_id');
                $impact['blockers'] = $guarded->isEmpty() ? [] : ['Ubicaciones protegidas por un piloto' => $guarded->count()];
                $impact['blocking_dispatches'] = [];
            }
            $versions = array_map(
                fn (string $scenario) => WarehousePlanRevision::query()->where('warehouse_id', $site->id)->where('scenario', $scenario)
                    ->latest('version')->lockForUpdate()->first(['version'])?->version,
                ['', WarehouseDesigner::DRAFT],
            );
            $digest = hash('sha256', json_encode([
                $actor->id, $site->id, $action, $locations->map->getAttributes()->all(), $impact['fingerprint'], $impact['blockers'], $versions,
            ], JSON_THROW_ON_ERROR));

            if ($token === null) {
                unset($impact['fingerprint']);

                return $impact + ['token' => Crypt::encryptString(now()->addMinutes(15)->timestamp.':'.$digest)];
            }

            try {
                [$expires, $expected] = array_pad(explode(':', Crypt::decryptString($token), 2), 2, '');
            } catch (DecryptException) {
                abort(409, 'La confirmación no es válida. Revisa de nuevo la selección.');
            }
            abort_unless(now()->timestamp <= (int) $expires && hash_equals($digest, $expected),
                409, 'La selección, el plano o su impacto cambiaron. Revisa de nuevo antes de confirmar.');

            if ($action === 'retire') {
                $this->retirement->retire($actor, $locations, $confirmStock);
                $this->designer->removeCatalogLocations($actor, $site, $locations->modelKeys());

                return ['message' => sprintf('Se retiraron %d ubicaciones y se trasladaron %d partidas a SIN UBICAR.', $impact['locations'], $impact['batches'])];
            }

            abort_if($impact['blockers'] !== [], 422, 'Desmarca las ubicaciones protegidas por el piloto y repite la revisión.');
            $changed = $site->locations()->whereIntegerInRaw('id', $changing->modelKeys())->where('active', ! $active)
                ->update(['active' => $active]);

            return ['message' => sprintf('Ubicaciones %s: %d.', $active ? 'activadas' : 'desactivadas', $changed)];
        }, 3);
    }

    private function lockSelectionWarehouse(int $warehouseId, array $selection): Warehouse
    {
        if ($selection['all']) {
            abort_unless($warehouseId > 0 && $selection['ids'] === [], 422,
                'Selecciona una nave antes de actuar sobre todas las ubicaciones del filtro.');
        } else {
            abort_if($selection['ids'] === [] || $selection['excluded'] !== [], 422,
                'Selecciona ubicaciones físicas de una sola nave.');
            if ($warehouseId === 0) {
                $warehouses = Location::query()->whereIntegerInRaw('id', $selection['ids'])
                    ->select('warehouse_id')->distinct()->limit(2)->pluck('warehouse_id');
                abort_unless($warehouses->count() === 1, 422, 'Selecciona ubicaciones de una sola nave.');
                $warehouseId = (int) $warehouses->first();
            }
        }

        return Warehouse::query()->where('active', true)->lockForUpdate()->findOrFail($warehouseId);
    }
}
