<?php

namespace App\Services\WarehouseVisual;

use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

final class PlanGeometry
{
    public const TYPES = ['zone', 'aisle', 'rack', 'dock', 'slot'];

    /**
     * All dimensions and elevations are integer millimetres. Rectangles are axis aligned.
     * Decorative elements may overlap. Physical slots must have disjoint volumes.
     */
    public function validate(array $geometry, array $locationIds, array $flatStorageIds = []): array
    {
        $data = Validator::make($geometry, [
            'width' => 'required|integer|min:1|max:1000000',
            'depth' => 'required|integer|min:1|max:1000000',
            'height' => 'required|integer|min:1|max:100000',
            'source' => 'required|string|max:160',
            'features' => 'present|array|list|max:2500',
            'features.*' => 'required|array:type,label,location_id,x,y,z,width,depth,height',
            'features.*.type' => 'required|in:'.implode(',', self::TYPES),
            'features.*.label' => 'nullable|string|max:64',
            'features.*.location_id' => 'nullable|integer|min:1',
            'features.*.x' => 'required|integer|min:0|max:1000000',
            'features.*.y' => 'required|integer|min:0|max:1000000',
            'features.*.z' => 'required|integer|min:0|max:100000',
            'features.*.width' => 'required|integer|min:1|max:1000000',
            'features.*.depth' => 'required|integer|min:1|max:1000000',
            'features.*.height' => 'required|integer|min:0|max:100000',
        ])->validate();

        $allowed = array_fill_keys($locationIds, true);
        $flatStorage = array_fill_keys($flatStorageIds, true);
        $seen = [];
        $slots = [];

        foreach ($data['features'] as $index => &$feature) {
            foreach (['x', 'y', 'z', 'width', 'depth', 'height'] as $axis) {
                $feature[$axis] = (int) $feature[$axis];
            }
            $feature['label'] = trim($feature['label'] ?? '');
            $feature['location_id'] = isset($feature['location_id']) ? (int) $feature['location_id'] : null;
            if ($data['width'] < $feature['x'] + $feature['width']
                || $data['depth'] < $feature['y'] + $feature['depth']
                || $data['height'] < $feature['z'] + $feature['height']) {
                $this->fail($index, 'El elemento excede las dimensiones de la nave.');
            }

            if ($feature['type'] !== 'slot') {
                if ($feature['location_id'] !== null) {
                    $this->fail($index, 'Solo un hueco se puede asociar a una ubicación.');
                }

                continue;
            }

            $id = $feature['location_id'];
            if (! isset($allowed[$id]) || isset($seen[$id]) || ($feature['height'] === 0 && ! isset($flatStorage[$id]))) {
                $this->fail($index, 'Selecciona una ubicación única de la nave y una altura positiva.');
            }

            $seen[$id] = true;
            $slots[$index] = $feature;
        }
        unset($feature);

        uasort($slots, fn (array $a, array $b) => $a['x'] <=> $b['x']);
        $sweep = [];
        foreach ($slots as $index => $slot) {
            $sweep = array_filter($sweep, fn (array $other) => $slot['x'] < $other['x'] + $other['width']);
            foreach ($sweep as $other) {
                if ($slot['y'] < $other['y'] + $other['depth'] && $other['y'] < $slot['y'] + $slot['depth']
                    && $slot['z'] < $other['z'] + $other['height'] && $other['z'] < $slot['z'] + $slot['height']) {
                    $this->fail($index, 'Dos huecos se solapan a la misma altura.');
                }
            }
            $sweep[] = $slot;
        }

        return $data;
    }

    private function fail(int $index, string $message): never
    {
        throw ValidationException::withMessages(['geometry.features.'.$index => 'Elemento '.($index + 1).'. '.$message]);
    }
}
