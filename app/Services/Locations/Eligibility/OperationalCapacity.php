<?php

declare(strict_types=1);

namespace App\Services\Locations\Eligibility;

use App\Models\Item;
use App\Models\Location;
use App\Models\LocationCapacitySetting;
use App\Models\LogisticUnit;
use App\Models\StockPallet;
use App\Models\Warehouse;
use App\Services\Locations\LocationIntegrityService;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use LogicException;

final class OperationalCapacity
{
    private const AXES = [
        'product_units' => 'unidades de producto',
        'logistic_units' => 'plazas logísticas',
        'weight_g' => 'peso',
        'volume_cm3' => 'volumen',
        'length_mm' => 'largo',
        'width_mm' => 'ancho',
        'height_mm' => 'altura útil',
    ];

    public function __construct(
        private readonly OperationalOccupation $occupation,
        private readonly LocationAccreditation $accreditation,
        private readonly LocationIntegrityService $integrity,
        private readonly PalletCapacity $palletCapacity,
    ) {}

    /** Caller authorizes access to full warehouse occupancy before invoking. */
    public function snapshot(Warehouse $warehouse): array
    {
        return DB::transaction(function () use ($warehouse): array {
            $rows = $this->snapshotRows($warehouse);

            return [
                'as_of' => now()->toIso8601String(),
                'locations' => $rows->all(),
                'warehouse' => $this->summary($warehouse->name ?: $warehouse->code, $rows),
                'zones' => $rows->groupBy('zone')->map(fn ($group, $zone) => $this->summary((string) $zone, $group))->values()->all(),
                'aisles' => $rows->groupBy(['zone', 'aisle'])->flatMap(fn ($aisles, $zone) => $aisles
                    ->map(fn ($group, $aisle) => $this->summary($zone.' / '.$aisle, $group))->values())->values()->all(),
            ];
        });
    }

    /** Caller authorizes full physical occupancy of the identified locations. */
    public function snapshotLocations(Warehouse $warehouse, array $locationIds): array
    {
        return DB::transaction(fn (): array => $this->snapshotRows($warehouse, $locationIds)->all());
    }

    private function snapshotRows(Warehouse $warehouse, ?array $locationIds = null): Collection
    {
        [$locations, $settings, $occupied, $holds, $pallets] = $this->facts($warehouse, $locationIds, includeInactive: true);

        return $locations->mapWithKeys(function (Location $location) use ($warehouse, $settings, $occupied, $holds, $pallets): array {
            $setting = $settings->get($location->id);
            $facts = $setting?->facts ?? [];
            $amounts = $occupied->get($location->id, $this->occupation->empty());
            $blocked = $this->block($warehouse, $location, $facts, $holds->has($location->id));
            $metrics = $this->metrics($facts, $amounts, $blocked !== null, pallets: $pallets->get($location->id));
            $percent = $this->percent($metrics);
            [$status, $label, $reason] = match (true) {
                $blocked !== null => ['blocked', match ($blocked['reason']) {
                    'held' => 'Reservada',
                    'quarantine' => 'Cuarentena',
                    'inactive' => 'Inactiva',
                    default => 'Bloqueada',
                }, $blocked['message']],
                $percent >= 100 => ['full', 'Saturada', 'Al menos un límite acreditado está agotado.'],
                $percent === null || $this->fact($facts, 'use') === null || $this->pending($facts, $metrics) => ['pending', 'Pendiente', 'Faltan límites, medidas u otro dato de la ficha.'],
                $percent >= 90 => ['high', 'Ocupación elevada', 'Un límite acreditado está al 90 % o más.'],
                $percent >= 75 => ['attention', 'Atención', 'Un límite acreditado está al 75 % o más.'],
                default => ['available', 'Disponible', 'Hay capacidad física residual acreditada.'],
            };

            return [$location->id => [
                'id' => $location->id,
                'code' => $location->code,
                'zone' => filled($location->zone) ? $location->zone : 'Sin zona',
                'aisle' => filled($location->aisle) ? $location->aisle : ($this->fact($facts, 'type') === 'calle' ? $location->code : 'Sin calle'),
                'status' => $status,
                'label' => $label,
                'percent' => $percent,
                'metrics' => $metrics,
                'dimensions' => $this->fact($facts, 'dimensions'),
                'source' => $this->source($facts),
                'revision' => $setting?->version,
                'reason' => $reason,
            ]];
        });
    }

    /**
     * Caller resolves authorized client, warehouse and catalog candidates. Only
     * decisions are returned, never quantities from another client's stock.
     *
     * @param  list<int>|null  $candidateIds
     */
    public function recommend(Warehouse $warehouse, Item $item, LocationMeasures $load, ?Location $origin = null, ?array $candidateIds = null): array
    {
        if ($warehouse->client_id !== null && (int) $warehouse->client_id !== (int) $item->client_id) {
            return [];
        }

        return DB::transaction(function () use ($warehouse, $item, $load, $origin, $candidateIds): array {
            [$locations, $settings, $occupied, $holds, $pallets] = $this->facts($warehouse, $candidateIds, $origin?->id);
            $protected = DB::table('pilot_active_locations')->whereIntegerInRaw('location_id', $locations->modelKeys())->pluck('location_id')->flip();

            return $locations->map(function (Location $location) use ($warehouse, $item, $load, $origin, $settings, $occupied, $holds, $protected, $pallets): array {
                $setting = $settings->get($location->id);
                $facts = $setting?->facts ?? [];
                $amounts = $occupied->get($location->id, $this->occupation->empty());
                $tally = $pallets->get($location->id);
                $decision = $protected->has($location->id)
                    ? $this->decision('rejected', 'pilot', 'La ubicación pertenece a un circuito de almacén protegido.')
                    : $this->assess($warehouse, $location, $facts, $amounts, $holds->has($location->id), $item, $load, pallets: $tally);
                if (! $this->clientAllowed($warehouse, $facts, (int) $item->client_id)) {
                    $decision = $this->decision('rejected', 'out_of_scope', 'La ubicación queda fuera del ámbito solicitado.');
                }
                $postLoad = $this->percent($this->metrics($facts, $amounts, false, $load, $tally));
                $afterPallets = $tally === null || $tally['available'] === null || $load->pallets === null
                    ? null : $tally['available'] - $load->pallets;
                $warning = null;
                if ($decision['status'] !== 'rejected' && $afterPallets !== null && $afterPallets >= 0
                    && $afterPallets <= floor($tally['max'] / 4)) {
                    $warning = match ($afterPallets) {
                        0 => 'La calle quedará sin plazas disponibles para palés.',
                        1 => 'Quedará 1 plaza disponible para palés.',
                        default => "Quedarán {$afterPallets} plazas disponibles para palés.",
                    };
                    $decision['message'] .= ' '.$warning;
                }
                $sameZone = $origin && $location->warehouse_id === $origin->warehouse_id && filled($origin->zone) && $location->zone === $origin->zone;
                $sameAisle = $sameZone && filled($origin->aisle) && $location->aisle === $origin->aisle;
                if ($decision['status'] === 'eligible' && $sameZone) {
                    $decision['message'] .= $sameAisle ? ' Está en la misma calle.' : ' Está en la misma zona.';
                }

                return [
                    'id' => $location->id,
                    'code' => $location->code,
                    ...$decision,
                    'warning' => $warning,
                    'pallets_available' => $tally['available'] ?? null,
                    'revision' => $setting?->version,
                    'source' => $this->source($facts, $decision['metric']),
                    'rank' => [
                        ['eligible' => 0, 'review' => 1, 'rejected' => 2][$decision['status']],
                        match (true) {
                            $sameAisle => 0, $sameZone => 1, default => 2
                        },
                        -($postLoad ?? 0),
                        $location->code,
                        $location->id,
                    ],
                ];
            })->reject(fn (array $candidate) => $candidate['reason'] === 'out_of_scope')
                ->sortBy('rank')->values()->map(function (array $candidate): array {
                    unset($candidate['rank']);

                    return $candidate;
                })->all();
        });
    }

    public function canRelease(Location $origin, Item $item): bool
    {
        $warehouse = $origin->warehouse;
        $facts = $this->accreditation->settings($origin)?->facts ?? [];
        $held = DB::table('stock_putaways')->where('held_location_id', $origin->id)->exists();

        return $this->clientAllowed($warehouse, $facts, (int) $item->client_id)
            && $this->block($warehouse, $origin, $facts, $held) === null;
    }

    /** The caller locks the source and destination and keeps the transaction open through the write. */
    public function assertAdmission(
        Location $location,
        Item $item,
        LocationMeasures $load,
        string $errorKey,
        bool $quarantine = false,
        bool $requireAccredited = false,
    ): void {
        if ($location->getConnection()->transactionLevel() === 0) {
            throw new LogicException('La admisión requiere una transacción con la ubicación bloqueada.');
        }

        $warehouse = Warehouse::query()->whereKey($location->warehouse_id)->sharedLock()->firstOrFail();
        $facts = $this->accreditation->settings($location, currentRead: true)?->facts ?? [];
        $held = DB::table('stock_putaways')->where('held_location_id', $location->id)->sharedLock()->first(['operational_task_id']) !== null;
        $amounts = $this->occupation->empty();
        if (array_filter(array_keys(LocationAccreditation::MEASURES), fn ($axis) => $this->fact($facts, $axis) !== null) !== []) {
            $amounts = $this->occupation->read([$location->id], current: true)->get($location->id, $amounts);
        }
        $pallets = PalletCapacity::limit($facts) === null ? null : $this->palletCapacity->read([$location->id], current: true)->get($location->id);
        $decision = $this->assess($warehouse, $location, $facts, $amounts, $held, $item, $load, $quarantine, $pallets);
        if ($decision['status'] === 'rejected' || ($requireAccredited && $decision['status'] !== 'eligible')
            || in_array($decision['reason'], ['measure_missing', 'family_missing', 'orientation_missing'], true)) {
            throw ValidationException::withMessages([$errorKey => $decision['message']]);
        }
    }

    public function receiptLoad(Item $item, int $quantity, ?int $logisticUnits = null, ?bool $unitHandled = null, ?int $pallets = null): LocationMeasures
    {
        $unitHandled ??= (int) $item->units_per_pallet === 0 && $logisticUnits === null;

        return $this->occupation->article($item->catalog ?? [], max(0, $quantity), $logisticUnits, $unitHandled, $pallets);
    }

    /** @param  list<string>|null  $logisticUnitCodes */
    public function stockLoad(StockPallet $batch, ?int $quantity = null, ?array $logisticUnitCodes = null, ?int $pallets = null): LocationMeasures
    {
        $quantity ??= (int) $batch->quantity_units;
        if ($quantity <= 0) {
            return new LocationMeasures(physicalLoadKnown: false);
        }

        $labels = $batch->logisticUnits()->inStock()->when($logisticUnitCodes !== null, fn ($query) => $query->whereIn('code', $logisticUnitCodes))
            ->orderBy('id')->when($batch->getConnection()->transactionLevel() > 0, fn ($query) => $query->sharedLock())->get(['id', 'contents']);
        $identified = $quantity > 0 && $labels->sum(fn (LogisticUnit $unit) => $unit->quantity()) === $quantity;
        $pallets ??= PalletCapacity::labelledPallets($quantity, $labels)['occupied']
            ?? ($quantity === (int) $batch->quantity_units && $logisticUnitCodes === null ? $batch->evidencedPallets() : null);

        return $this->receiptLoad($batch->item, $quantity, $identified ? $labels->count() : null,
            $this->occupation->unitHandled($batch) && $labels->isEmpty(), $pallets);
    }

    private function facts(Warehouse $warehouse, ?array $candidateIds = null, ?int $exclude = null, bool $includeInactive = false): array
    {
        $locations = $warehouse->locations()->catalog()
            ->when($candidateIds !== null, fn ($query) => $query->whereIntegerInRaw('id', $candidateIds))
            ->when($exclude !== null, fn ($query) => $query->whereKeyNot($exclude))
            ->orderBy('code')->orderBy('id')->get();
        if (! $includeInactive) {
            $locations = $this->integrity->canonicalActiveLocations($locations);
        }
        $ids = $locations->modelKeys();
        $settings = LocationCapacitySetting::query()->whereIntegerInRaw('location_id', $ids)->get()->keyBy('location_id');
        $occupied = $this->occupation->read($ids);
        $holds = DB::table('stock_putaways')->whereIntegerInRaw('held_location_id', $ids)->pluck('held_location_id')->flip();

        $managed = $settings->filter(fn (LocationCapacitySetting $setting): bool => PalletCapacity::managed($setting->facts))->keys();

        return [$locations, $settings, $occupied, $holds, $this->palletCapacity->read($managed->all())];
    }

    private function clientAllowed(Warehouse $warehouse, array $facts, int $clientId): bool
    {
        $accredited = $this->fact($facts, 'clients');

        return ($warehouse->client_id === null || (int) $warehouse->client_id === $clientId)
            && ($accredited === null || in_array($clientId, $accredited, true));
    }

    private function block(Warehouse $warehouse, Location $location, array $facts, bool $held, bool $quarantine = false): ?array
    {
        $use = $this->fact($facts, 'use');

        return match (true) {
            ! $warehouse->active || ! $location->active || $location->retired() => $this->decision('rejected', 'inactive', 'La nave o la ubicación está inactiva.'),
            $held => $this->decision('rejected', 'held', 'Hay una instrucción física vigente para esta ubicación.'),
            $use === 'blocked' => $this->decision('rejected', 'blocked', 'La ficha acredita la ubicación como bloqueada.'),
            $use === 'quarantine' && ! $quarantine => $this->decision('rejected', 'quarantine', 'La ubicación está reservada a cuarentena.'),
            default => null,
        };
    }

    private function assess(Warehouse $warehouse, Location $location, array $facts, array $occupied, bool $held, Item $item, LocationMeasures $load, bool $quarantine = false, ?array $pallets = null): array
    {
        if (! $this->clientAllowed($warehouse, $facts, (int) $item->client_id)) {
            return $this->decision('rejected', 'out_of_scope', 'La ubicación queda fuera del ámbito solicitado.');
        }
        $blocked = $this->block($warehouse, $location, $facts, $held, $quarantine);
        if ($blocked !== null) {
            return $blocked;
        }

        $family = trim((string) ($item->catalog['family'] ?? ''));
        $families = $this->fact($facts, 'families');
        if ($families !== null && $families !== ['*'] && $family !== '' && ! in_array($family, $families, true)) {
            return $this->decision('rejected', 'family_mismatch', 'La familia del artículo es incompatible con la ubicación.');
        }
        $unknown = $families !== null && $families !== ['*'] && $family === ''
            ? $this->decision('review', 'family_missing', 'Falta la familia del artículo para comprobar la compatibilidad.') : null;

        $dimensions = $this->fact($facts, 'dimensions');
        if ($dimensions !== null) {
            foreach ($load->dimensions() as $axis => $measure) {
                if ($measure !== null && $measure > ($dimensions[$axis] ?? PHP_INT_MAX)) {
                    return $this->decision('rejected', 'dimension_exceeded', 'La mercancía supera '.$this->axis($axis).' de la ubicación.', $axis);
                }
                if ($measure === null || ! isset($dimensions[$axis])) {
                    $unknown ??= $this->missing($axis);
                } elseif (! $load->physicalLoadKnown) {
                    $unknown ??= $this->missingPackaging($axis);
                }
            }
            if (($dimensions['orientation'] ?? 'upright') !== 'upright') {
                $unknown ??= $this->decision('review', 'orientation_missing', 'Falta una medida de carga en la orientación acreditada.');
            }
        }

        $limits = 0;
        foreach (array_keys(LocationAccreditation::MEASURES) as $axis) {
            $limit = $this->fact($facts, $axis);
            if ($limit === null) {
                continue;
            }
            $limits++;
            if ($axis === 'logistic_units' && PalletCapacity::managed($facts)) {
                $restriction = $this->palletCapacity->restriction($pallets, $load->pallets);
                if (($restriction['status'] ?? null) === 'rejected') {
                    return $restriction;
                }
                $unknown ??= $restriction;

                continue;
            }
            $current = $occupied[$axis];
            $incoming = $load->amounts[$axis] ?? null;
            if (($incoming !== null && $incoming > $limit)
                || ($current !== null && $current >= $limit)
                || ($current !== null && $incoming !== null && $incoming > $limit - $current)) {
                return $this->decision('rejected', 'insufficient_capacity', 'No queda capacidad suficiente en '.$this->axis($axis).'.', $axis);
            }
            if ($current === null || $incoming === null) {
                $unknown ??= $this->missing($axis);
            } elseif (! $load->physicalLoadKnown && in_array($axis, ['weight_g', 'volume_cm3'], true)) {
                $unknown ??= $this->missingPackaging($axis);
            }
        }

        if ($unknown !== null) {
            return $unknown;
        }

        if ($limits === 0 || $this->fact($facts, 'use') !== 'available' || $this->fact($facts, 'type') === null
            || $families === null || ($warehouse->client_id === null && $this->fact($facts, 'clients') === null)
            || $this->pending($facts, $this->metrics($facts, $occupied, false, pallets: $pallets))) {
            return $this->decision('review', 'capacity_pending', 'Falta completar la ficha de capacidad o compatibilidad.');
        }

        return $this->decision('eligible', 'within_limits', 'La familia es compatible y queda capacidad para la carga según la ficha vigente.');
    }

    private function axis(string $axis): string
    {
        return self::AXES[$axis];
    }

    private function missing(string $axis): array
    {
        return $this->decision('review', 'measure_missing', 'Falta un dato de '.$this->axis($axis).' para comprobar el límite acreditado.', $axis);
    }

    private function missingPackaging(string $axis): array
    {
        return $this->decision('review', 'measure_missing', 'Falta la medida del palé o bulto completo para comprobar el límite acreditado.', $axis);
    }

    private function decision(string $status, string $reason, string $message, ?string $metric = null): array
    {
        return compact('status', 'reason', 'message', 'metric');
    }

    private function fact(array $facts, string $key): mixed
    {
        return ($facts[$key]['status'] ?? null) === 'accredited' ? ($facts[$key]['value'] ?? null) : null;
    }

    private function source(array $facts, ?string $axis = null): ?string
    {
        $key = in_array($axis, ['length_mm', 'width_mm', 'height_mm'], true) ? 'dimensions' : $axis;

        return $facts[$key]['source'] ?? collect($facts)->firstWhere('status', 'accredited')['source'] ?? null;
    }

    private function pending(array $facts, array $metrics): bool
    {
        return ($facts['dimensions']['status'] ?? 'pending') === 'pending'
            || collect($metrics)->contains(fn (array $metric) => $metric['applicable'] && $metric['available'] === null);
    }

    private function metrics(array $facts, array $occupied, bool $blocked, ?LocationMeasures $incoming = null, ?array $pallets = null): array
    {
        $metrics = [];
        foreach (array_keys(LocationAccreditation::MEASURES) as $axis) {
            $applicable = ($facts[$axis]['status'] ?? null) !== 'not_applicable';
            $total = $this->fact($facts, $axis);
            $used = $applicable ? $occupied[$axis] : null;
            if ($axis === 'logistic_units' && $pallets !== null) {
                $used = $pallets['occupied'];
            }
            if ($incoming !== null && $used !== null) {
                $amount = $axis === 'logistic_units' && $pallets !== null ? $incoming->pallets : ($incoming->amounts[$axis] ?? null);
                $used = $amount === null || $amount > PHP_INT_MAX - $used ? null : $used + $amount;
            }
            $metrics[$axis] = [
                'applicable' => $applicable,
                'total' => $total,
                'occupied' => $used,
                'available' => $total === null || $used === null ? null : ($blocked ? 0 : max(0, $total - $used)),
                'source' => $facts[$axis]['source'] ?? null,
                'date' => $facts[$axis]['date'] ?? null,
            ];
            if ($axis === 'logistic_units' && $pallets !== null) {
                $metrics[$axis]['committed'] = $pallets['committed'];
                $metrics[$axis]['available'] = $pallets['available'] === null || ($incoming !== null && $incoming->pallets === null)
                    ? null : ($blocked ? 0 : max(0, $pallets['available'] - ($incoming?->pallets ?? 0)));
            }
        }

        return $metrics;
    }

    private function percent(array $metrics): ?int
    {
        return collect($metrics)->map(function (array $metric): ?int {
            if ($metric['total'] === null || $metric['occupied'] === null) {
                return null;
            }
            if ($metric['total'] === 0) {
                return 100;
            }

            return (int) min(PHP_INT_MAX - 1024, floor(100.0 * $metric['occupied'] / $metric['total']));
        })->max();
    }

    private function summary(string $label, Collection $rows): array
    {
        $metrics = [];
        foreach (array_keys(LocationAccreditation::MEASURES) as $axis) {
            $applicable = $rows->pluck('metrics.'.$axis)->where('applicable', true);
            $configured = $applicable->whereNotNull('total');
            $complete = $configured->whereNotNull('available');
            $metrics[$axis] = [
                'total' => $complete->isEmpty() ? null : $complete->sum('total'),
                'occupied' => $complete->isEmpty() ? null : $complete->sum('occupied'),
                'available' => $complete->isEmpty() ? null : $complete->sum('available'),
                'configured_count' => $configured->count(),
                'complete_count' => $complete->count(),
                'applicable_count' => $applicable->count(),
            ];
        }

        return ['label' => $label, 'locations_count' => $rows->count(), 'metrics' => $metrics];
    }
}
