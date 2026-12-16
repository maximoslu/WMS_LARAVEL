<?php

declare(strict_types=1);

namespace App\Services\Locations\Eligibility;

use App\Models\Location;
use App\Models\LocationCapacitySetting;
use App\Models\Role;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\OperationalTasks\TaskAccess;
use Closure;
use Illuminate\Support\Arr;

final class LocationAccreditation
{
    public const MEASURES = [
        'product_units' => 'Capacidad en unidades de producto',
        'logistic_units' => 'Plazas para unidades logísticas',
        'weight_g' => 'Peso bruto máximo (g)',
        'volume_cm3' => 'Volumen útil (cm³)',
    ];

    public const FIELDS = [
        'type' => 'Tipo de ubicación',
        'use' => 'Estado operativo',
        ...self::MEASURES,
        'dimensions' => 'Dimensiones y orientación',
        'families' => 'Familias compatibles',
        'clients' => 'Clientes admitidos en la nave',
    ];

    public const USE_OPTIONS = ['available' => 'Disponible', 'blocked' => 'Bloqueada', 'quarantine' => 'Cuarentena'];

    public const ORIENTATIONS = ['upright' => 'Vertical', 'flat' => 'Horizontal'];

    public function __construct(private readonly TaskAccess $access) {}

    public function canConfigure(User $actor, Warehouse $warehouse, bool $lock = false): bool
    {
        if (! $actor->active) {
            return false;
        }
        if ($actor->isSuperAdmin() && $actor->client_id === null) {
            return true;
        }

        return $actor->canAccessRole(Role::ADMINISTRACION)
            && $warehouse->client_id !== null
            && $this->access->allows($actor, (int) $warehouse->client_id, $warehouse->id, $lock);
    }

    public static function allowsNotApplicable(string $field): bool
    {
        return isset(self::MEASURES[$field]) || $field === 'dimensions';
    }

    public function settings(Location $location, bool $currentRead = false): ?LocationCapacitySetting
    {
        return LocationCapacitySetting::query()->whereKey($location->id)
            ->when($currentRead, fn ($query) => $query->sharedLock())->first();
    }

    public function operationalUse(Location $location, bool $currentRead = false): ?LocationUse
    {
        return $this->useFromFacts($this->settings($location, $currentRead)?->facts ?? []);
    }

    /**
     * Preserve the original accreditor for unchanged facts. The caller validates and serializes writes.
     *
     * @param  array<string, array>  $facts
     * @param  array<string, array>  $previous
     * @return array<string, array>
     */
    public function attribute(array $facts, array $previous, User $actor): array
    {
        foreach ($facts as $key => &$fact) {
            if ($fact['status'] === 'pending') {
                $fact = ['status' => 'pending'];

                continue;
            }

            $previousFact = $previous[$key] ?? [];
            if (Arr::sortRecursive(array_intersect_key($previousFact, $fact)) === Arr::sortRecursive($fact)) {
                $fact = $previousFact;

                continue;
            }

            $fact['accredited_by'] = $actor->id;
            $fact['accredited_name'] = $actor->name;
        }

        return $facts;
    }

    /**
     * Read persisted accreditation and independently verified, current physical occupation.
     *
     * @param  Closure(Location, bool): LocationMeasures  $readOccupied
     * @return Closure(Location, bool): ?LocationProfile
     */
    public function reader(Closure $readOccupied): Closure
    {
        return function (Location $location, bool $currentRead) use ($readOccupied): ?LocationProfile {
            $facts = $this->settings($location, $currentRead)?->facts;

            return $facts === null ? null : $this->profile($facts, $readOccupied($location, $currentRead));
        };
    }

    private function profile(array $facts, LocationMeasures $occupied): LocationProfile
    {
        $limits = [];
        foreach (array_keys(self::MEASURES) as $key) {
            if (($facts[$key]['status'] ?? null) !== 'not_applicable') {
                $limits[$key] = $this->value($facts, $key);
            }
        }

        $dimensions = $this->value($facts, 'dimensions');
        $family = $this->value($facts, 'families');

        return new LocationProfile(
            $this->value($facts, 'type'),
            $this->useFromFacts($facts),
            new LocationMeasures($limits, $dimensions['length_mm'] ?? null, $dimensions['width_mm'] ?? null, $dimensions['height_mm'] ?? null),
            $occupied,
            clientIds: $this->value($facts, 'clients'),
            familyCodes: $family === ['*'] ? null : $family,
            anyFamily: $family === ['*'],
            requiresDimensions: ($facts['dimensions']['status'] ?? null) !== 'not_applicable',
            orientation: $dimensions['orientation'] ?? null,
        );
    }

    private function useFromFacts(array $facts): ?LocationUse
    {
        return match ($this->value($facts, 'use')) {
            'available' => LocationUse::Available,
            'blocked' => LocationUse::Blocked,
            'quarantine' => LocationUse::Quarantine,
            default => null,
        };
    }

    private function value(array $facts, string $key): mixed
    {
        return ($facts[$key]['status'] ?? null) === 'accredited' ? $facts[$key]['value'] : null;
    }
}
