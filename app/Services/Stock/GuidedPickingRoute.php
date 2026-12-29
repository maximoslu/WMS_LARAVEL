<?php

namespace App\Services\Stock;

use App\Models\Location;
use Illuminate\Support\Collection;

final class GuidedPickingRoute
{
    /** @param  Collection<int, Location>  $locations */
    public function improve(Collection $plans, Collection $locations): Collection
    {
        $located = fn (array $step): bool => isset($step['plan']['location_id'])
            && $locations->has($step['plan']['location_id']);
        $candidate = $plans->chunkWhile(
            fn (array $step, int $position, Collection $chunk) => $located($step) && $located($chunk->last()),
        )->flatMap(fn (Collection $chunk) => $chunk->count() < 2 ? $chunk : $this->group($chunk, $locations))->values();

        $before = $this->transitions($plans, $locations);
        $after = $this->transitions($candidate, $locations);
        foreach ($before as $axis => $count) {
            if ($after[$axis] > $count) {
                return $plans;
            }
        }

        return $after === $before ? $plans : $candidate;
    }

    private function group(Collection $chunk, Collection $locations): Collection
    {
        $sorted = $chunk->sort(fn (array $a, array $b) => $this->compare(
            $locations[$a['plan']['location_id']],
            $locations[$b['plan']['location_id']],
        ));
        $plannedByItem = $chunk->groupBy('plan.item_id', preserveKeys: true);
        foreach ($sorted->groupBy('plan.item_id', preserveKeys: true) as $item => $steps) {
            // Keep the original reservation sequence, including repeated lines for the same article.
            if ($steps->keys()->all() !== $plannedByItem[$item]->keys()->all()) {
                return $chunk;
            }
        }

        return $sorted;
    }

    private function compare(Location $a, Location $b): int
    {
        foreach (['zone', 'aisle', 'rack', 'level', 'position', 'code'] as $field) {
            $left = trim((string) $a->{$field});
            $right = trim((string) $b->{$field});
            $order = (($left === '') <=> ($right === '')) ?: strnatcasecmp($left, $right);
            if ($order !== 0) {
                return $order;
            }
        }

        return $a->id <=> $b->id;
    }

    /** @return array{visits: int, zone_changes: int, aisle_changes: int} */
    private function transitions(Collection $plans, Collection $locations): array
    {
        $counts = ['visits' => 0, 'zone_changes' => 0, 'aisle_changes' => 0];
        $previous = null;
        foreach ($plans as $plan) {
            $location = isset($plan['plan']['location_id']) ? $locations->get($plan['plan']['location_id']) : null;
            if ($location === null || $previous?->id === $location->id) {
                continue;
            }

            $counts['visits']++;
            if ($previous !== null) {
                $fromZone = trim((string) $previous->zone);
                $toZone = trim((string) $location->zone);
                $fromAisle = trim((string) $previous->aisle);
                $toAisle = trim((string) $location->aisle);
                $zoneChanges = $fromZone !== '' && $toZone !== '' && strcasecmp($fromZone, $toZone) !== 0;
                $aisleChanges = $fromAisle !== '' && $toAisle !== ''
                    && ($zoneChanges || strcasecmp($fromAisle, $toAisle) !== 0);
                $counts['zone_changes'] += (int) $zoneChanges;
                $counts['aisle_changes'] += (int) $aisleChanges;
            }
            $previous = $location;
        }

        return $counts;
    }
}
