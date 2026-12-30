<?php

namespace App\Services\WarehouseVisual;

use App\Services\Locations\LocationRetirement;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

final class DesignerGeometry
{
    public const TYPES = [
        'floor-aisle' => 'Calle de suelo', 'rack-aisle' => 'Calle de estanterías', 'traffic' => 'Pasillo de circulación',
        'rack' => 'Estantería', 'floor' => 'Zona de almacenamiento en suelo',
        'receipt' => 'Recepción', 'dispatch' => 'Expedición', 'dock' => 'Muelle o puerta',
        'wall' => 'Pared', 'obstacle' => 'Pilar u obstáculo', 'quarantine' => 'Cuarentena',
        'free' => 'Espacio libre', 'slot' => 'Ubicación individual',
    ];

    private const FLOOR_STORAGE = ['floor-aisle', 'floor'];

    public const PATTERN = '{nave}-{calle}-{lado}-{rack}-{nivel}-{posicion}';

    private const SIZE = 'required|integer|min:1|max:1000000';

    private const ID = 'required|string|max:48|regex:/\A[A-Za-z0-9_-]+\z/D';

    public function __construct(private readonly PlanGeometry $geometry) {}

    public function validate(array $spec): array
    {
        if (is_string($spec['prefix'] ?? null)) {
            $spec['prefix'] = DesignerCodes::normalizePrefix($spec['prefix']);
        }

        $size = self::SIZE;
        $data = Validator::make($spec, [
            'width' => $size, 'depth' => $size, 'height' => 'required|integer|min:1|max:100000',
            'orientation' => 'required|in:N,E,S,O', 'access' => 'nullable|string|max:80',
            'pattern' => ['required', 'string', 'max:90', 'regex:/\A(?:[A-Z0-9-]|\{(?:nave|calle|lado|rack|nivel|posicion)\})+\z/D'],
            'prefix' => ['nullable', 'string', 'regex:/\A[A-Z0-9]{1,12}\z/D'],
            'background' => 'nullable|array:asset,x,y,width,depth,opacity,visible,locked',
            'background.asset' => ['required_with:background', 'regex:/\A[0-9a-f]{32}\.(?:png|jpg|webp|pdf)\z/D'],
            'background.x' => 'required_with:background|integer|between:-1000000,1000000',
            'background.y' => 'required_with:background|integer|between:-1000000,1000000',
            'background.width' => 'required_with:background|integer|min:1|max:2000000',
            'background.depth' => 'required_with:background|integer|min:1|max:2000000',
            'background.opacity' => 'required_with:background|integer|between:0,100',
            'background.visible' => 'required_with:background|boolean',
            'background.locked' => 'required_with:background|boolean',
            'models' => 'present|array|list|max:100',
            'models.*' => 'required|array:id,name,width,depth,height,bays,levels,positions,storage,face,capacity,max_kg,capacities',
            'models.*.id' => self::ID.'|distinct:strict', 'models.*.name' => 'required|string|max:55',
            'models.*.width' => $size, 'models.*.depth' => $size, 'models.*.height' => 'required|integer|min:1|max:100000',
            'models.*.bays' => 'required|integer|between:1,40',
            'models.*.levels' => 'required|array|list|between:1,40', 'models.*.levels.*' => 'required|integer|min:1|max:100000',
            'models.*.positions' => 'required|integer|between:1,10',
            'models.*.storage' => 'required|in:pallet,units,mixed', 'models.*.face' => 'required|in:front,back,both',
            'models.*.capacity' => 'nullable|integer|between:0,10000000', 'models.*.max_kg' => 'nullable|numeric|between:0,1000000',
            'models.*.capacities' => 'sometimes|array|list|max:2500',
            'models.*.capacities.*' => 'required|array:bay,level,depth,capacity',
            'models.*.capacities.*.bay' => 'required|integer|between:1,40',
            'models.*.capacities.*.level' => 'required|integer|between:1,40',
            'models.*.capacities.*.depth' => 'required|integer|between:1,10',
            'models.*.capacities.*.capacity' => 'required|integer|between:0,10000000',
            'objects' => 'present|array|list|max:2500',
            'objects.*' => 'required|array:id,type,label,x,y,z,width,depth,height,turn,model,aisle,side,direction,code,number,code_style,pallet_capacity',
            'objects.*.id' => self::ID.'|distinct:strict',
            'objects.*.type' => 'required|in:aisle,'.implode(',', array_keys(self::TYPES)),
            'objects.*.label' => 'required|string|max:55',
            'objects.*.x' => 'required|integer|min:0|max:1000000', 'objects.*.y' => 'required|integer|min:0|max:1000000',
            'objects.*.z' => 'required|integer|min:0|max:100000',
            'objects.*.width' => $size, 'objects.*.depth' => $size,
            'objects.*.height' => 'required|integer|min:0|max:100000',
            'objects.*.turn' => 'required|integer|between:0,3',
            'objects.*.model' => 'nullable|string|max:48',
            'objects.*.aisle' => 'nullable|string|max:30', 'objects.*.side' => 'nullable|in:I,D,C',
            'objects.*.direction' => 'nullable|in:forward,backward,both',
            'objects.*.code' => ['nullable', 'regex:/\A[A-Z0-9-]{1,48}\z/D'],
            'objects.*.number' => 'nullable|integer|between:1,999999',
            'objects.*.code_style' => 'sometimes|in:'.DesignerCodes::COMPACT,
            'objects.*.pallet_capacity' => 'sometimes|nullable|integer|between:1,10000000',
            'links' => 'present|array|list|max:2500',
            'links.*' => 'required|array:key,location_id',
            'links.*.key' => ['required', 'distinct:strict', 'regex:/\A[A-Za-z0-9_-]+(?::\d+:\d+:\d+)?\z/D', 'max:85'],
            'links.*.location_id' => 'required|integer|distinct|min:1',
            'excluded_slots' => 'sometimes|array|list|max:2500',
            'excluded_slots.*' => ['required', 'distinct:strict', 'regex:/\A[A-Za-z0-9_-]+:\d+:\d+:\d+\z/D', 'max:85'],
            'overrides' => 'sometimes|array|list|max:2500',
            'overrides.*' => 'required|array:key,code,name',
            'overrides.*.key' => ['required', 'distinct:strict', 'regex:/\A[A-Za-z0-9_-]+(?::\d+:\d+:\d+)?\z/D', 'max:85'],
            'overrides.*.code' => ['nullable', 'regex:/\A[A-Z0-9-]{1,48}\z/D'],
            'overrides.*.name' => 'nullable|string|max:100',
        ], ['prefix.regex' => 'Usa de 1 a 12 letras de la A a la Z o números, sin espacios interiores.'])->validate();

        foreach ($data['models'] as $model) {
            if (array_sum($model['levels']) > $model['height']) {
                $this->fail('models', 'Las alturas de los niveles superan la altura física de '.$model['name'].'.');
            }
            $seen = [];
            foreach ($model['capacities'] ?? [] as $override) {
                $key = $this->position($override['bay'], $override['level'], $override['depth']);
                if (isset($seen[$key]) || $override['bay'] > $model['bays'] || $override['level'] > count($model['levels'])
                    || $override['depth'] > $model['positions']) {
                    $this->fail('models', 'Hay posiciones de capacidad duplicadas o fuera del modelo '.$model['name'].'.');
                }
                $seen[$key] = true;
            }
        }

        foreach ($data['objects'] as $object) {
            if ($object['type'] !== 'floor-aisle' && array_key_exists('pallet_capacity', $object)) {
                $this->fail('objects', 'La capacidad máxima en palés corresponde a las calles de almacenamiento en suelo.');
            }
        }
        $data['objects'] = DesignerCodes::assign($data['objects'], $data['pattern'] === DesignerCodes::STANDARD);

        return $data;
    }

    /**
     * The same rectangles drive the editor preview, native overlap validation and the published viewer.
     * Provisional slots use temporary IDs only while running the existing geometry validator.
     */
    public function project(array $spec, string $warehouseCode): array
    {
        $models = array_column($spec['models'], null, 'id');
        $standard = $spec['pattern'] === DesignerCodes::STANDARD;
        $compact = collect($spec['objects'])->contains(fn (array $object): bool => DesignerCodes::compact($object));
        $prefix = $standard || $compact ? ($spec['prefix'] ?? DesignerCodes::prefix($warehouseCode)) : null;
        if (($standard || $compact) && $prefix === null && $spec['objects'] !== []) {
            $this->fail('prefix', 'Indica el prefijo de ubicaciones de esta nave.');
        }
        $overrides = array_column($spec['overrides'] ?? [], null, 'key');
        $excluded = array_fill_keys($spec['excluded_slots'] ?? [], true);
        $features = [];
        foreach ($spec['objects'] as $object) {
            $type = $object['type'];
            $isRack = $type === 'rack' && ! empty($object['model']);
            $box = ['x' => (int) $object['x'], 'y' => (int) $object['y'], 'z' => (int) $object['z'],
                'width' => (int) $object['width'], 'depth' => (int) $object['depth'], 'height' => (int) $object['height']];
            $turn = (int) $object['turn'];
            $rect = $this->rotate($box, $box, $turn);
            $rect += ['type' => match ($type) {
                'slot', 'floor-aisle', 'floor' => 'slot',
                'rack-aisle', 'traffic' => 'aisle',
                'rack', 'aisle', 'dock' => $type,
                default => 'zone',
            }, 'label' => $object['label'], 'object' => $object['id'], 'element' => $type];
            $elementCode = DesignerCodes::element($object, $standard || DesignerCodes::compact($object) ? $prefix : null);
            $rect['element_code'] = $elementCode;
            if ($rect['type'] === 'slot') {
                $rect += $this->slot($spec, $warehouseCode, $object, $object['id'], '01', '01', $elementCode, $overrides);
                if (array_key_exists('pallet_capacity', $object)) {
                    $rect['pallet_capacity'] = $object['pallet_capacity'] === null ? null : (int) $object['pallet_capacity'];
                }
            }
            $features[] = $rect;
            if ($isRack) {
                $model = $models[$object['model']] ?? null;
                if ($model === null || array_sum($model['levels']) > $box['height']) {
                    $this->fail('objects', 'El rack '.$object['label'].' requiere modelo válido y altura suficiente.');
                }
                $this->rack($features, $spec, $warehouseCode, $object, $box, $model, $turn, $elementCode, $overrides, $excluded);
            }
            if (count($features) > 2500) {
                $this->fail('objects', 'El plano supera los 2.500 elementos y posiciones.');
            }
        }

        $wire = [];
        $slots = [];
        $flatStorage = [];
        foreach ($features as $i => $f) {
            $v = array_intersect_key($f, array_flip(['type', 'label', 'x', 'y', 'z', 'width', 'depth', 'height']));
            if ($v['type'] === 'slot') {
                if (str_replace('-', ' ', $f['code']) === LocationRetirement::DESTINATION) {
                    $this->fail('objects', 'SIN UBICAR está reservado a la ubicación virtual de cada nave.');
                }
                $v['location_id'] = $i + 1;
                $slots[] = $i + 1;
                if (in_array($f['element'], self::FLOOR_STORAGE, true)) {
                    $flatStorage[] = $i + 1;
                }
            }
            $wire[] = $v;
        }
        $this->geometry->validate(array_intersect_key($spec, array_flip(['width', 'depth', 'height'])) + [
            'source' => 'Diseñador de nave', 'features' => $wire,
        ], $slots, $flatStorage);

        $this->checkStructure($features);

        return ['width' => (int) $spec['width'], 'depth' => (int) $spec['depth'], 'height' => (int) $spec['height'],
            'source' => 'Diseñador de nave', 'features' => $features];
    }

    private function rack(array &$features, array $spec, string $warehouseCode, array $object, array $box, array $model, int $turn, ?string $elementCode, array $edits, array $excluded): void
    {
        $bays = (int) $model['bays'];
        $positions = (int) $model['positions'];
        if ($bays * $positions * count($model['levels']) + count($features) > 2500) {
            $this->fail('objects', 'El rack excede el límite de posiciones del plano.');
        }

        $z = $box['z'];
        $overrides = [];
        foreach ($model['capacities'] ?? [] as $override) {
            $overrides[$this->position($override['bay'], $override['level'], $override['depth'])] = $override['capacity'];
        }
        foreach ($model['levels'] as $level => $height) {
            for ($bay = 0; $bay < $bays; $bay++) {
                $startX = intdiv($box['width'] * $bay, $bays);
                for ($depth = 0; $depth < $positions; $depth++) {
                    $startY = intdiv($box['depth'] * $depth, $positions);
                    $key = $object['id'].':'.($bay + 1).':'.($level + 1).':'.($depth + 1);
                    if (isset($excluded[$key])) {
                        continue;
                    }
                    $number = sprintf('%02d', $bay + 1).($positions > 1 ? sprintf('-%02d', $depth + 1) : '');
                    $standardCode = $elementCode ? (DesignerCodes::compact($object)
                        ? sprintf('%s-%02d-%02d', $elementCode, $level + 1, $bay + 1).($positions > 1 ? sprintf('-%02d', $depth + 1) : '')
                        : $elementCode.'R'.($bay + 1).'H'.($level + 1).($positions > 1 ? 'D'.($depth + 1) : '')) : null;
                    $slot = $this->slot($spec, $warehouseCode, $object, $key, sprintf('%02d', $level + 1), $number, $standardCode, $edits);
                    $features[] = $this->rotate($box, [
                        'x' => $box['x'] + $startX, 'y' => $box['y'] + $startY, 'z' => $z,
                        'width' => intdiv($box['width'] * ($bay + 1), $bays) - $startX,
                        'depth' => intdiv($box['depth'] * ($depth + 1), $positions) - $startY, 'height' => (int) $height,
                    ], $turn) + ['type' => 'slot', 'label' => $number.' · N'.$slot['level'], 'object' => $object['id'], 'element' => 'slot',
                        'declared_capacity' => $overrides[$this->position($bay + 1, $level + 1, $depth + 1)] ?? $model['capacity'] ?? null,
                        'declared_max_kg' => $model['max_kg'] ?? null,
                    ] + $slot;
                }
            }
            $z += (int) $height;
        }
    }

    private function position(int $bay, int $level, int $depth): string
    {
        return $bay.':'.$level.':'.$depth;
    }

    private function slot(array $spec, string $warehouseCode, array $object, string $key, string $level, string $position, ?string $standardCode, array $edits): array
    {
        $token = fn (string $value): string => trim(preg_replace('/[^A-Z0-9]+/', '-', strtoupper($value)), '-');
        $compact = DesignerCodes::compact($object);
        $flat = $compact && in_array($object['type'], self::FLOOR_STORAGE, true);
        $floorAisle = $object['type'] === 'floor-aisle';
        $aisle = $token(($object['aisle'] ?? '') ?: ($floorAisle ? ($standardCode ?? '00') : '00'));
        if ($compact && $floorAisle && DesignerCodes::number($object) !== null) {
            $namedStreet = DesignerCodes::namedStreetNumber($object);
            $aisle = $namedStreet === null
                ? $token(($object['aisle'] ?? '') ?: (string) DesignerCodes::number($object))
                : (string) $namedStreet;
            if (ctype_digit($aisle)) {
                $aisle = (string) (int) $aisle;
            }
        }
        $rack = $token($object['label']);
        $customCode = $edits[$key]['code'] ?? ($object['id'] === $key ? ($object['code'] ?? null) : null);
        $standard = $spec['pattern'] === DesignerCodes::STANDARD || $compact;
        $code = $standard ? ($standardCode ?? '') : strtr($spec['pattern'], [
            '{nave}' => $spec['prefix'] ?? $token($warehouseCode), '{calle}' => $aisle, '{lado}' => $object['side'] ?? 'C',
            '{rack}' => $rack, '{nivel}' => $level, '{posicion}' => $position,
        ]);

        $name = $edits[$key]['name'] ?? null;
        if ($standard && $object['type'] === 'rack') {
            $rack = DesignerCodes::element($object, $spec['prefix'] ?? DesignerCodes::prefix($warehouseCode)) ?? $rack;
        }

        $generatedName = $name ?: ($key === $object['id'] ? $object['label'] : $object['label'].' · Altura '.(int) $level.' · Rack '.$position);

        return ['key' => $key, 'code' => $customCode ?: $code, 'custom_code' => $customCode,
            'generated_code' => $customCode ?: $code, 'generated_name' => $generatedName,
            'automatic_code' => ! $customCode,
            'custom_name' => $name, 'name' => $generatedName,
            'zone' => $object['type'] === 'floor' ? ($customCode ?: $code) : null,
            'aisle' => $aisle, 'rack' => $flat ? null : $rack, 'level' => $flat ? null : $level, 'position' => $flat ? null : $position];
    }

    private function rotate(array $base, array $feature, int $turn): array
    {
        $x = $feature['x'] - $base['x'];
        $y = $feature['y'] - $base['y'];
        $w = $feature['width'];
        $d = $feature['depth'];
        [$x, $y, $w, $d] = match ($turn) {
            1 => [$base['depth'] - $y - $d, $x, $d, $w],
            2 => [$base['width'] - $x - $w, $base['depth'] - $y - $d, $w, $d],
            3 => [$y, $base['width'] - $x - $w, $d, $w],
            default => [$x, $y, $w, $d],
        };

        return array_replace($feature, ['x' => $base['x'] + $x, 'y' => $base['y'] + $y, 'width' => $w, 'depth' => $d]);
    }

    private function checkStructure(array $features): void
    {
        $physical = array_values(array_filter($features, fn (array $f) => in_array($f['element'], ['rack', 'wall', 'obstacle', 'floor'], true)));
        usort($physical, fn ($a, $b) => $a['x'] <=> $b['x']);
        foreach ($physical as $i => $a) {
            for ($j = $i + 1; isset($physical[$j]) && $physical[$j]['x'] < $a['x'] + $a['width']; $j++) {
                $b = $physical[$j];
                if ($this->overlap($a, $b)) {
                    $this->fail('objects', 'Solapamiento incompatible entre '.$a['label'].' y '.$b['label'].'.');
                }
            }
        }
    }

    public function overlap(array $a, array $b): bool
    {
        return $a['x'] < $b['x'] + $b['width'] && $b['x'] < $a['x'] + $a['width']
            && $a['y'] < $b['y'] + $b['depth'] && $b['y'] < $a['y'] + $a['depth'];
    }

    private function fail(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }
}
