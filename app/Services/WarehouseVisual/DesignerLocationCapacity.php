<?php

namespace App\Services\WarehouseVisual;

use App\Models\Location;
use App\Models\LocationCapacitySetting;
use App\Models\User;
use App\Services\Audit\AuditLogService;
use App\Services\Locations\Eligibility\PalletCapacity;

final class DesignerLocationCapacity
{
    public const SOURCE = 'designer';

    public function __construct(
        private readonly PalletCapacity $pallets,
        private readonly AuditLogService $audit,
    ) {}

    public function panel(array $locationIds): array
    {
        return $this->pallets->read($locationIds)->all();
    }

    /** The caller already holds the current catalogue and warehouse locks. */
    public function review(array $features, array $links, array $objects): array
    {
        $floors = collect($features)->filter(fn (array $feature): bool => $this->floor($feature));
        if ($floors->isEmpty()) {
            return [];
        }

        $ids = $floors->map(fn (array $feature): ?int => $links[$feature['key']] ?? null)->filter()->values()->all();
        $settings = LocationCapacitySetting::query()->whereIntegerInRaw('location_id', $ids)
            ->orderBy('location_id')->sharedLock()->get()->keyBy('location_id');
        $changes = [];
        $objects = array_column($objects, null, 'id');
        foreach ($floors as $floor) {
            $id = $links[$floor['key']] ?? null;
            $setting = $settings->get($id);
            $previous = $setting?->facts ?? [];
            $geometry = $this->geometry($objects[$floor['object']]);
            $before = $previous['logistic_units'] ?? [];
            $explicit = array_key_exists('pallet_capacity', $floor);
            $managed = ($before['source'] ?? null) === self::SOURCE;
            $changed = $explicit && (! $managed || ($before['value'] ?? null) !== $floor['pallet_capacity']);
            $previousLimit = $managed ? ($before['value'] ?? null) : null;
            if ($id === null || $changed || ! $this->sameGeometry($previous['designer_geometry']['value'] ?? null, $geometry)) {
                $changes[] = ['key' => $floor['key'], 'code' => $floor['code'], 'location_id' => $id,
                    'before' => $previousLimit,
                    'after' => $explicit ? $floor['pallet_capacity'] : $previousLimit,
                    'set_capacity' => $changed || ($id === null && $floor['element'] === 'floor-aisle'),
                    'geometry' => $geometry, 'setting_version' => $setting?->version ?? 0];
            }
        }

        $read = array_column(array_filter($changes, fn (array $change): bool => $change['set_capacity']
            && $change['after'] !== null && $change['location_id'] !== null), 'location_id');
        $occupation = $read === [] ? collect() : $this->pallets->read($read, current: true);

        return array_map(function (array $change) use ($occupation): array {
            $amounts = $occupation->get($change['location_id']);
            $over = $amounts !== null && ($amounts['occupied'] === null || $amounts['committed'] === null
                || $change['after'] < $amounts['occupied'] + $amounts['committed']);
            $requires = $over && ($change['before'] === null || $change['after'] < $change['before']);

            return $change + ['occupied' => $amounts['occupied'] ?? null, 'identified' => $amounts['identified'] ?? 0,
                'committed' => $amounts['committed'] ?? null, 'requires_confirmation' => $requires];
        }, $changes);
    }

    /** New reset locations and regular publications use the same accreditation row. */
    public function apply(User $actor, Location $location, array $change): void
    {
        $settings = LocationCapacitySetting::query()->lockForUpdate()->find($location->id);
        $before = $settings?->facts ?? [];
        $after = $before;
        if (! $this->sameGeometry($before['designer_geometry']['value'] ?? null, $change['geometry'])) {
            $after['designer_geometry'] = $this->attribute($actor, $change['geometry']);
        }
        if (($after['type']['source'] ?? null) === self::SOURCE || ($after['type']['status'] ?? null) !== 'accredited') {
            $type = $change['geometry']['kind'] === 'floor-aisle' ? 'calle' : 'zona';
            if (($after['type']['value'] ?? null) !== $type) {
                $after['type'] = $this->attribute($actor, $type);
            }
        }
        if ($change['set_capacity']) {
            $after['logistic_units'] = $change['after'] === null
                ? ['status' => 'pending', 'source' => self::SOURCE]
                : $this->attribute($actor, $change['after']);
        }
        if ($before === $after) {
            return;
        }

        $settings ??= new LocationCapacitySetting(['location_id' => $location->id]);
        $settings->fill(['facts' => $after, 'version' => ($settings->version ?? 0) + 1])->save();
        $this->audit->record('location_capacity_updated', 'locations', 'Medidas y capacidad confirmadas desde el Diseñador.',
            auditable: $location, user: $actor, oldValues: $before, newValues: $after,
            metadata: ['warehouse_id' => $location->warehouse_id, 'version' => $settings->version]);
    }

    private function floor(array $feature): bool
    {
        return $feature['type'] === 'slot' && in_array($feature['element'] ?? null, ['floor-aisle', 'floor'], true);
    }

    private function sameGeometry(mixed $stored, array $current): bool
    {
        if (! is_array($stored)) {
            return false;
        }

        // MySQL can reorder keys in JSON objects.
        ksort($stored);
        ksort($current);

        return $stored === $current;
    }

    private function geometry(array $floor): array
    {
        return ['kind' => $floor['type'], 'width_mm' => $floor['width'], 'length_mm' => $floor['depth'],
            'height_mm' => $floor['height'] > 0 ? $floor['height'] : null, 'elevation_mm' => $floor['z']];
    }

    private function attribute(User $actor, int|string|array $value): array
    {
        return ['status' => 'accredited', 'source' => self::SOURCE, 'value' => $value, 'date' => now()->toDateString(),
            'accredited_by' => $actor->id, 'accredited_name' => $actor->name];
    }
}
