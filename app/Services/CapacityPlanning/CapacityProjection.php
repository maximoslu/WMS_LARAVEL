<?php

namespace App\Services\CapacityPlanning;

use Carbon\CarbonImmutable;

final class CapacityProjection
{
    private const LIMITS = ['logistic_units', 'product_units', 'weight_g', 'volume_cm3'];

    public function project(array $input, array $snapshot, ?int $warehouseClientId, ?array $plan): array
    {
        $mapped = collect($plan['geometry']['features'] ?? [])->where('type', 'slot')->keyBy('location_id');
        $slots = [];
        foreach ($snapshot['locations'] as $id => $location) {
            [$places, $reason] = $this->available($input, $location, $warehouseClientId, $mapped->get($id), filled($plan['scenario'] ?? null));
            $slots[$id] = [
                'id' => $id,
                'code' => $location['code'],
                'zone' => $location['zone'],
                'observed' => $location['logistic_units'],
                'available' => $places,
                'reason' => $reason,
                'accredited' => $this->value($location['facts'], 'logistic_units'),
                'product_units' => $location['product_units'],
                'mapped' => $mapped->has($id),
            ];
        }
        uasort($slots, fn ($a, $b) => $b['available'] <=> $a['available'] ?: strnatcmp($a['code'], $b['code']));
        $baseline = array_sum(array_column($slots, 'available'));
        $stock = (int) $input['initial'];
        $peakStock = $stock;
        $firstSaturation = null;
        $backlog = [0, 0];
        $days = [];
        $start = CarbonImmutable::parse($input['starts_on']);

        for ($offset = 0; $offset < (int) $input['days']; $offset++) {
            $stock += (int) $input['receipts'];
            $peakStock = max($stock, $peakStock);
            $peak = $this->load($input, $stock);
            $placement = $this->allocate($peak, $slots, (bool) $input['mix_lots']);
            $date = $start->addDays($offset)->toDateString();
            if ($placement['unplaced'] > 0) {
                $firstSaturation ??= $date;
            }
            $shipped = min($stock, (int) $input['shipments']);
            $stock -= $shipped;
            $outOfStock = (int) $input['shipments'] - $shipped;
            $work = $this->work($input, $backlog);
            $backlog = $work['carry'];
            $perZone = [];
            foreach ($placement['allocated'] as $id => $quantity) {
                $zone = $slots[$id]['zone'];
                $perZone[$zone] = ($perZone[$zone] ?? 0) + $quantity;
            }
            $days[] = [
                'date' => $date,
                'peak_places' => array_sum($peak),
                'closing_places' => array_sum($this->load($input, $stock)),
                'unplaced' => $placement['unplaced'],
                'out_of_stock' => $outOfStock,
                'zones' => $perZone,
                'work' => $work,
            ];
        }

        $peak = $this->load($input, $peakStock);
        $placement = $this->allocate($peak, $slots, (bool) $input['mix_lots']);
        $zones = [];
        foreach ($slots as $id => &$slot) {
            $slot['projected'] = $placement['allocated'][$id] ?? 0;
            $zone = $slot['zone'];
            $zones[$zone] ??= ['zone' => $zone, 'available' => 0, 'projected' => 0, 'measured_slots' => 0, 'known_occupied' => 0, 'unknown_occupation' => 0];
            $zones[$zone]['available'] += $slot['available'];
            $zones[$zone]['projected'] += $slot['projected'];
            $zones[$zone]['measured_slots'] += (int) $slot['mapped'];
            $zones[$zone]['known_occupied'] += $slot['observed'] ?? 0;
            $zones[$zone]['unknown_occupation'] += (int) ($slot['observed'] === null);
        }
        unset($slot);

        return [
            'warehouse_id' => $snapshot['warehouse_id'],
            'as_of' => $snapshot['as_of'],
            'coverage' => $snapshot['coverage'],
            'available' => $baseline,
            'conditional_available' => collect($slots)->where('reason', 'conditional')->sum('available'),
            'initial_places' => array_sum($this->load($input, (int) $input['initial'])),
            'peak_places' => array_sum($peak),
            'peak_footprint_m2' => round(array_sum($peak) * $input['length_mm'] * $input['width_mm'] / 1000000, 2),
            'peak_unplaced' => $placement['unplaced'],
            'first_saturation' => $firstSaturation,
            'locations' => $slots,
            'zones' => array_values($zones),
            'days' => $days,
            'plan' => $plan,
        ];
    }

    /**
     * Equal distribution of the forecast across the declared lots.
     * A partial unit container still uses one physical place.
     */
    private function load(array $input, int $quantity): array
    {
        $lots = (int) $input['lots'];
        $base = intdiv($quantity, $lots);
        $remaining = $quantity % $lots;
        $perPlace = $input['mode'] === 'units' ? (int) $input['units_per_pallet'] : 1;

        return array_map(fn (int $index): int => (int) ceil(($base + ($index < $remaining ? 1 : 0)) / $perPlace), range(0, $lots - 1));
    }

    private function allocate(array $lots, array $slots, bool $mix): array
    {
        $available = array_filter(array_column($slots, 'available', 'id'));
        if ($mix) {
            $lots = [array_sum($lots)];
        }
        rsort($lots);
        $keys = array_keys($available);
        $cursor = 0;
        $allocated = [];
        $unplaced = 0;
        // Largest places are assigned first. Under lot segregation, unused remainder stays dedicated to its lot.
        foreach ($lots as $lot) {
            while ($lot > 0 && $cursor < count($keys)) {
                $id = $keys[$cursor++];
                $assigned = min($lot, $available[$id]);
                $allocated[$id] = $assigned;
                $lot -= $assigned;
            }
            $unplaced += $lot;
        }

        return compact('allocated', 'unplaced');
    }

    private function available(array $input, array $row, ?int $siteClient, ?array $feature, bool $alternative): array
    {
        $client = isset($input['client_id']) ? (int) $input['client_id'] : null;
        $facts = $row['facts'];
        $admitted = $this->value($facts, 'clients');
        $plannedPermission = $client === null && $siteClient === null && $input['allow_future_scope'];
        if (! $row['active'] || $row['held'] || in_array($row['use'], ['quarantine', 'blocked'], true)) {
            return [0, 'blocked'];
        }
        if ($siteClient !== null && $siteClient !== $client) {
            return [0, 'dedicated'];
        }
        if (! $plannedPermission && (($admitted === null && $siteClient === null)
            || ($admitted !== null && ! in_array($client, $admitted, true)))) {
            return [0, 'scope'];
        }
        if (($input['zone'] ?? '') !== '' && strcasecmp($input['zone'], $row['zone']) !== 0
            || ($input['excluded_zone'] ?? '') !== '' && strcasecmp($input['excluded_zone'], $row['zone']) === 0
            || ($alternative && $feature === null)) {
            return [0, 'layout'];
        }
        if ($row['use'] !== 'available' || $this->value($facts, 'type') === null) {
            return [0, 'unknown'];
        }
        if ($this->value($facts, 'type') !== $input['location_type']) {
            return [0, 'type'];
        }
        $families = $this->value($facts, 'families');
        if ($families === null) {
            return [0, 'unknown'];
        }
        if ($families !== ['*'] && ! in_array($input['family'] ?? null, $families, true)) {
            return [0, 'family'];
        }
        if ($row['logistic_units'] === null) {
            return [0, 'unidentified'];
        }
        if ($row['physical_stock'] && (! $input['mix_lots'] || $row['stock_client_ids'] !== [$client])) {
            return [0, 'segregation'];
        }

        $dimensions = $this->value($facts, 'dimensions');
        if ($dimensions === null && ($facts['dimensions']['status'] ?? null) !== 'not_applicable') {
            return [0, 'unknown'];
        }
        foreach (['length_mm', 'width_mm', 'height_mm'] as $axis) {
            if ($dimensions !== null && (! isset($dimensions[$axis]) || $input[$axis] > $dimensions[$axis])) {
                return [0, 'dimensions'];
            }
        }
        if (($dimensions['orientation'] ?? $input['orientation']) !== $input['orientation']
            || ($feature !== null && ($input['height_mm'] > $feature['height']
                || $input['length_mm'] > $feature['width'] || $input['width_mm'] > $feature['depth']))) {
            return [0, 'dimensions'];
        }

        $volume = (int) ceil($input['length_mm'] * $input['width_mm'] * $input['height_mm'] / 1000);
        $load = ['logistic_units' => 1, 'product_units' => (int) $input['units_per_pallet'], 'weight_g' => $input['weight_g'] ?? null, 'volume_cm3' => $volume];
        $occupation = [
            'logistic_units' => $row['logistic_units'],
            'product_units' => $row['product_units'],
            'weight_g' => $row['physical_stock'] ? null : 0,
            'volume_cm3' => $row['physical_stock'] ? null : 0,
        ];
        $places = null;
        foreach (self::LIMITS as $axis) {
            if ($axis !== 'logistic_units' && ($facts[$axis]['status'] ?? null) === 'not_applicable') {
                continue;
            }
            $limit = $this->value($facts, $axis);
            if ($limit === null || $occupation[$axis] === null || ! $load[$axis]) {
                return [0, 'unknown'];
            }
            $available = intdiv(max(0, $limit - $occupation[$axis]), $load[$axis]);
            $places = $places === null ? $available : min($places, $available);
        }

        return [$places ?? 0, $places > 0 ? ($plannedPermission ? 'conditional' : 'eligible') : 'full'];
    }

    private function value(array $facts, string $key): mixed
    {
        return ($facts[$key]['status'] ?? null) === 'accredited' ? $facts[$key]['value'] : null;
    }

    private function work(array $input, array $carry): array
    {
        $resources = min((int) $input['workers'], (int) $input['equipment']);
        $shift = $resources * (int) $input['shift_minutes'];
        $cut = $resources * min((int) $input['cutoff_minutes'], (int) $input['shift_minutes']);
        $distance = isset($input['route_m'], $input['route_reference']) ? (float) $input['route_m'] : null;
        $travel = $distance === null ? 0 : $distance / (float) $input['speed_m_min'];
        $unload = (float) $input['unload_minutes'] + $travel;
        $pick = (float) $input['pick_minutes'] + $travel;
        $perPlace = $input['mode'] === 'units' ? (int) $input['units_per_pallet'] : 1;
        $in = (int) ceil($input['receipts'] / $perPlace) + $carry[0];
        $out = (int) ceil($input['shipments'] / $perPlace) + $carry[1];
        // The modeled shift prioritizes inbound work, then outbound moves before the cut and to close.
        $received = min($in, (int) floor($shift / $unload));
        $byCut = min($out, (int) floor(max(0, $cut - $in * $unload) / $pick));
        $completed = min($out, (int) floor(max(0, $shift - $received * $unload) / $pick));

        return [
            'minutes' => round($in * $unload + $out * $pick, 1),
            'available_minutes' => $shift,
            'minimum_pairs_before_cut' => (int) ceil(($in * $unload + $out * $pick) / min($input['shift_minutes'], $input['cutoff_minutes'])),
            'late_at_cut' => $out - $byCut,
            'carry' => [$in - $received, $out - $completed],
            'basis' => $distance === null ? 'handling_only' : 'declared_route',
        ];
    }
}
