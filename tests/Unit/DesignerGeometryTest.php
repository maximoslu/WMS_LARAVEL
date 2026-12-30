<?php

namespace Tests\Unit;

use App\Services\WarehouseVisual\DesignerCodes;
use App\Services\WarehouseVisual\DesignerGeometry;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class DesignerGeometryTest extends TestCase
{
    public function test_mixed_plan_keeps_historical_codes_and_projects_short_physical_locations(): void
    {
        $objects = [
            array_replace($this->element('legacy', 'floor-aisle', 0), ['aisle' => '02']),
            array_replace($this->element('street', 'floor-aisle', 2000), ['aisle' => '01', 'code_style' => DesignerCodes::COMPACT, 'pallet_capacity' => 24]),
            array_replace($this->element('street15', 'floor-aisle', 4000), ['aisle' => '15', 'code_style' => DesignerCodes::COMPACT, 'pallet_capacity' => null]),
            array_replace($this->element('zone', 'floor', 6000), ['number' => 2, 'code_style' => DesignerCodes::COMPACT]),
            $this->element('traffic', 'traffic', 8000),
        ];
        $plan = $this->spec($objects);
        $geometry = app(DesignerGeometry::class);
        $spec = $geometry->validate($plan);
        $features = array_column($geometry->project($spec, '23')['features'], null, 'object');

        $this->assertSame('23-02-C-LEGACY-01-01', $features['legacy']['code']);
        $this->assertArrayNotHasKey('pallet_capacity', $features['legacy']);
        $this->assertSame('N23-CALLE-1', $features['street']['code']);
        $this->assertSame('N23-CALLE-15', $features['street15']['code']);
        $this->assertSame('N23-ZONA-2', $features['zone']['code']);
        $this->assertSame([24, '1', null, null, null], array_map(fn (string $field) => $features['street'][$field],
            ['pallet_capacity', 'aisle', 'rack', 'level', 'position']));
        $this->assertArrayHasKey('pallet_capacity', $features['street15']);
        $this->assertNull($features['street15']['pallet_capacity']);
        $this->assertSame('aisle', $features['traffic']['type']);
        $this->assertArrayNotHasKey('key', $features['traffic']);
        $this->assertSame('N38-CALLE-1', $geometry->project($spec, 'Nave 38')['features'][1]['code']);

        $spec['overrides'] = [['key' => 'street', 'code' => 'CALLE-PERSONAL', 'name' => 'Calle de almacén']];
        $street = $geometry->project($spec, 'N23')['features'][1];
        $this->assertSame(['street', 'CALLE-PERSONAL', 'Calle de almacén'], [$street['key'], $street['code'], $street['name']]);
    }

    public function test_compact_rack_keeps_stable_slots_and_adds_depth_only_when_necessary(): void
    {
        $rack = array_replace($this->element('rack', 'rack', 0), [
            'number' => 3, 'code_style' => DesignerCodes::COMPACT, 'model' => 'model', 'height' => 3000, 'width' => 4000,
        ]);
        $plan = $this->spec([$rack]);
        $plan['models'] = [[
            'id' => 'model', 'name' => 'Estantería', 'width' => 4000, 'depth' => 1000, 'height' => 3000,
            'bays' => 4, 'positions' => 1, 'levels' => [1000, 1000], 'storage' => 'pallet', 'face' => 'front',
        ]];
        $geometry = app(DesignerGeometry::class);
        $features = array_column($geometry->project($geometry->validate($plan), '23')['features'], 'code', 'key');
        $this->assertSame('N23-E03-02-04', $features['rack:4:2:1']);

        $plan['models'][0]['positions'] = 2;
        $features = array_column($geometry->project($geometry->validate($plan), '23')['features'], 'code', 'key');
        $this->assertSame('N23-E03-02-04-01', $features['rack:4:2:1']);
        $this->assertSame('N23-E03-02-04-02', $features['rack:4:2:2']);
    }

    public function test_capacity_must_be_a_positive_integer_and_apply_to_floor_streets(): void
    {
        $geometry = app(DesignerGeometry::class);
        foreach (['floor-aisle' => [0, -1, 2.5], 'traffic' => [24]] as $type => $values) {
            foreach ($values as $value) {
                $object = $this->element('tested', $type, 0) + ['pallet_capacity' => $value];
                try {
                    $geometry->validate($this->spec([$object]));
                    $this->fail('Se aceptó una capacidad inválida.');
                } catch (ValidationException $exception) {
                    $this->assertArrayHasKey($type === 'traffic' ? 'objects' : 'objects.0.pallet_capacity', $exception->errors());
                }
            }
        }
    }

    private function element(string $id, string $type, int $x): array
    {
        return ['id' => $id, 'type' => $type, 'label' => $id, 'x' => $x, 'y' => 0, 'z' => 0,
            'width' => 1800, 'depth' => 1000, 'height' => 0, 'turn' => 0];
    }

    private function spec(array $objects): array
    {
        return ['width' => 10000, 'depth' => 18000, 'height' => 5000, 'orientation' => 'N',
            'pattern' => DesignerGeometry::PATTERN, 'models' => [], 'objects' => $objects, 'links' => []];
    }
}
