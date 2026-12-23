<?php

namespace App\Services\WarehouseVisual;

use App\Models\Location;
use App\Models\StockPallet;
use App\Models\User;
use App\Models\Warehouse;
use App\Models\WarehousePlanRevision;
use App\Services\Locations\Eligibility\LocationAccreditation;
use App\Support\Locations\LocationCode;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

final class WarehouseDesigner
{
    public const DRAFT = '__disenador';

    public function __construct(
        private readonly DesignerGeometry $geometry,
        private readonly LocationAccreditation $access,
    ) {}

    private function revisions(Warehouse $site, string $scenario = self::DRAFT): Builder
    {
        return WarehousePlanRevision::query()->where('warehouse_id', $site->id)->where('scenario', $scenario)->latest('version');
    }

    public function open(Warehouse $site, ?int $revision): array
    {
        $versions = $this->revisions($site);
        $draft = $revision === null ? (clone $versions)->first() : (clone $versions)->where('version', $revision)->firstOrFail();
        $published = $this->revisions($site, '')->first();
        $spec = $draft?->geometry['document'] ?? $this->fromVisual($published?->geometry);

        return ['document' => $spec, 'version' => $draft?->version ?? 0,
            'latest' => (int) (clone $versions)->max('version'), 'history' => $versions->get(['version', 'created_at']),
            'published_version' => (int) ($published?->version ?? 0),
        ];
    }

    public function save(User $actor, Warehouse $site, array $input, int $version): array
    {
        $spec = $this->validate($site, $input);

        return $this->write($actor, $site, function (Warehouse $locked) use ($actor, $spec, $version): array {
            $latest = (int) $this->revisions($locked)->max('version');
            abort_if($latest !== $version, 409, 'El borrador cambió en otra sesión.');
            $this->record($locked, $actor, self::DRAFT, $latest + 1, ['document' => $spec]);

            return ['version' => $latest + 1, 'document' => $spec];
        });
    }

    public function preview(Warehouse $site, array $input): array
    {
        $spec = $this->validate($site, $input);

        return $this->review($site, $spec);
    }

    public function publish(User $actor, Warehouse $site, int $version, string $token, bool $confirmCatalog = false): array
    {
        try {
            return $this->write($actor, $site, function (Warehouse $locked) use ($actor, $version, $token, $confirmCatalog): array {
                $draft = $this->revisions($locked)->first();
                abort_if($draft === null || $draft->version !== $version, 409, 'Guarda y revisa el borrador vigente.');
                $spec = $this->validate($locked, $draft->geometry['document']);
                $review = $this->review($locked, $spec, lock: true);
                abort_unless(hash_equals($review['token'], $token), 409, 'El catálogo, el plano o la ocupación afectada cambiaron. Revisa de nuevo.');
                if ($review['conflicts'] !== []) {
                    throw ValidationException::withMessages(['publication' => 'Resuelve todos los conflictos antes de publicar.']);
                }
                abort_if($review['already_published'], 409, 'Este borrador ya está publicado.');
                if ($review['catalog_changes'] && ! $confirmCatalog) {
                    throw ValidationException::withMessages(['catalog_confirmed' => 'Confirma las equivalencias del catálogo antes de aplicar cambios a ubicaciones existentes.']);
                }
                $links = collect($spec['links'])->pluck('location_id', 'key')->all();
                foreach ($review['catalog_changes'] as $entry) {
                    $locked->locations()->findOrFail($entry['location_id'])->update($entry['after']);
                }
                foreach ($review['new'] as $entry) {
                    $location = $locked->locations()->create($entry['after'] + ['active' => true]);
                    $links[$entry['key']] = $location->id;
                }
                $plan = $review['geometry'];
                $plan['features'] = self::catalogFeatures($plan['features'], $links);
                $published = $review['published_version'] + 1;
                $this->record($locked, $actor, '', $published, $plan + ['catalog_changes' => $review['catalog_changes']]);

                $spec['links'] = collect($links)->map(fn ($id, $key) => ['key' => $key, 'location_id' => $id])->values()->all();
                $this->record($locked, $actor, self::DRAFT, $version + 1, ['document' => $spec, 'published_version' => $published]);

                return ['version' => $version + 1, 'published_version' => $published, 'created' => count($review['new']),
                    'updated' => count($review['catalog_changes']), 'document' => $spec];
            });
        } catch (UniqueConstraintViolationException) {
            abort(409, 'Otra operación incorporó un código o una revisión. Actualiza la vista previa.');
        }
    }

    public static function catalogFeatures(array $features, array $links): array
    {
        return array_map(function (array $feature) use ($links): array {
            $data = Arr::only($feature, ['type', 'label', 'x', 'y', 'z', 'width', 'depth', 'height', 'element', 'element_code', 'object', 'level']);
            if (in_array($feature['element'] ?? null, ['floor-aisle', 'floor'], true)) {
                $data['display_name'] = $feature['name'];
            }
            $data['location_id'] = $links[$feature['key'] ?? ''] ?? null;
            if ($data['location_id'] !== null) {
                $data['label'] = $feature['code'];
            }

            return $data;
        }, $features);
    }

    private function review(Warehouse $site, array $spec, bool $lock = false): array
    {
        $plan = $this->geometry->project($spec, $site->code);
        $published = $this->revisions($site, '')->first();
        $draft = $this->revisions($site)->first();
        $version = $published?->version ?? 0;
        $catalogFields = ['code', 'name', 'aisle', 'rack', 'level', 'position'];
        $locations = $site->locations()->orderBy('id')->when($lock, fn ($query) => $query->lockForUpdate())
            ->get(['id', 'active', ...$catalogFields])->keyBy('id');
        $codes = $locations->groupBy(fn (Location $location) => LocationCode::normalize($location->code));
        $links = collect($spec['links'])->pluck('location_id', 'key')->all();
        $previousSlots = collect($published?->geometry['features'] ?? [])
            ->filter(fn ($f) => $f['type'] === 'slot' && isset($f['location_id']))->keyBy('location_id');
        $occupied = StockPallet::query()->whereIn('location_id', $site->locations()->select('id'))
            ->withPhysicalStock()->distinct()->pluck('location_id')->flip();
        $stockTrace = StockPallet::query()->whereIn('location_id', $site->locations()->select('id'))
            ->whereHas('reservations', fn ($query) => $query->active())->distinct()->pluck('location_id');
        $occupied = $occupied->union($stockTrace->flip());

        $result = ['new' => [], 'linked' => [], 'modified' => [], 'catalog_changes' => [], 'detached' => [], 'occupied' => [], 'conflicts' => [], 'warnings' => []];
        $found = [];
        $elements = [];
        $seen = [];
        foreach ($plan['features'] as &$feature) {
            if ($feature['element_code'] ?? null) {
                $elementCode = $feature['element_code'];
                if (isset($elements[$elementCode])) {
                    $result['conflicts'][] = ['object' => $feature['object'], 'code' => $elementCode, 'message' => 'Código repetido de elemento. Cambia su número o código.'];
                }
                $elements[$elementCode] = true;
            }
            if ($feature['type'] !== 'slot') {
                continue;
            }
            $key = $feature['key'];
            $seen[$key] = true;
            $feature['location_id'] = isset($links[$key]) ? (int) $links[$key] : null;
            $location = $locations->get($feature['location_id']);
            $next = Arr::only($feature, $catalogFields);
            if ($feature['aisle'] === '00') {
                unset($next['aisle']);
            }
            if ($location) {
                $before = $location->only($catalogFields);
                $next = $spec['pattern'] === DesignerCodes::STANDARD ? $next + $before : $before;
                $next['code'] = $feature['custom_code'] ?: $location->code;
                $next['name'] = $feature['custom_name'] ?: $location->name;
                $feature['code'] = $next['code'];
                $id = $location->id;
                $entry = ['key' => $key, 'object' => $feature['object'], 'code' => $location->code, 'location_id' => $id];
                $result['linked'][] = $entry;
                if (array_diff_assoc($next, $before)) {
                    $result['catalog_changes'][] = $entry + ['before' => $before, 'after' => $next, 'occupied' => $occupied->has($id)];
                }
                $old = $previousSlots->get($id);
                if ($old && $this->dimensions($old) !== $this->dimensions($feature)) {
                    $result['modified'][] = $entry;
                }
                if ($occupied->has($id) && (! $old || $this->dimensions($old) !== $this->dimensions($feature) || array_diff_assoc($next, $before))) {
                    $result['occupied'][] = $entry;
                }
            } elseif (isset($links[$key])) {
                $result['conflicts'][] = ['key' => $key, 'object' => $feature['object'], 'kind' => 'missing_location',
                    'message' => 'La ubicación vinculada ya no está disponible en esta nave. Sustituye el vínculo o quítalo.'];
            } else {
                $code = LocationCode::normalize($feature['code']);
                $feature['code'] = $code;
                if (! preg_match('/\A[A-Z0-9-]{1,48}\z/D', $code)) {
                    $result['conflicts'][] = ['key' => $key, 'code' => $code, 'message' => 'Código vacío o no válido para Code 39.'];
                } elseif ($codes->has($code)) {
                    $matches = $codes->get($code);
                    $result['conflicts'][] = ['key' => $key, 'code' => $code,
                        'object' => $feature['object'], 'location_id' => $matches->count() === 1 ? $matches->first()->id : null,
                        'message' => 'El código ya existe en esta nave. Vincula su ubicación o cambia la nomenclatura.'];
                } else {
                    $result['new'][] = ['key' => $key, 'object' => $feature['object'], 'code' => $code, 'after' => $next];
                }
            }
            $code = LocationCode::normalize($feature['code']);
            if ($location && $code !== LocationCode::normalize($location->code) && $codes->has($code)) {
                $result['conflicts'][] = ['key' => $key, 'object' => $feature['object'], 'code' => $code,
                    'message' => 'El nuevo código pertenece a otra ubicación de esta nave. Elige un código libre.'];
            }
            if (isset($found[$code])) {
                $result['conflicts'][] = ['key' => $key, 'code' => $code, 'message' => 'Código repetido dentro del plano.'];
            }
            $found[$code] = true;
        }
        unset($feature);

        foreach (array_diff_key($links, $seen) as $key => $id) {
            $result['conflicts'][] = ['key' => $key, 'object' => explode(':', $key)[0], 'kind' => 'missing_slot', 'location_id' => $id,
                'code' => $locations->get($id)?->code, 'message' => 'La posición de este vínculo ya no existe en el borrador. Traslada el vínculo o quítalo del plano.'];
        }
        foreach ($previousSlots->except(array_values($links)) as $id => $removed) {
            $entry = ['location_id' => $id, 'code' => $locations->get($id)?->code ?? $removed['label'], 'kind' => 'detached_location'];
            $result['detached'][] = $entry;
            if ($occupied->has($id)) {
                $result['occupied'][] = $entry;
                $result['conflicts'][] = $entry + ['message' => 'Una ubicación ocupada o reservada del plano vigente debe permanecer vinculada.'];
            }
        }

        $paths = array_filter($plan['features'], fn ($f) => $f['type'] === 'aisle');
        $obstacles = array_filter($plan['features'], fn ($f) => in_array($f['element'], ['rack', 'wall', 'obstacle', 'floor'], true));
        foreach ($paths as $path) {
            foreach ($obstacles as $obstacle) {
                if ($this->geometry->overlap($path, $obstacle)) {
                    $result['warnings'][] = $path['label'].' invade '.$obstacle['label'].'. Revisa el paso útil.';
                    break;
                }
            }
        }

        return $result + ['geometry' => $plan, 'published_version' => $version,
            'already_published' => ! $result['catalog_changes'] && ($draft?->geometry['published_version'] ?? null) === $version && $draft?->geometry['document'] == $spec,
            'token' => hash('sha256', json_encode($this->canonical([$spec, $version, $result]), JSON_THROW_ON_ERROR)),
        ];
    }

    private function dimensions(array $slot): array
    {
        $values = [];
        foreach (['x', 'y', 'z', 'width', 'depth', 'height'] as $axis) {
            $values[] = (int) $slot[$axis];
        }

        return $values;
    }

    private function canonical(array $values): array
    {
        if (! array_is_list($values)) {
            ksort($values);
        }

        return array_map(fn ($value) => is_array($value) ? $this->canonical($value) : $value, $values);
    }

    private function fromVisual(?array $plan): array
    {
        $objects = [];
        $links = [];
        foreach (($plan['features'] ?? []) as $i => $f) {
            $id = 'visual-'.($i + 1);
            $type = $f['element'] ?? match ($f['type']) {
                'zone' => 'free', default => $f['type'],
            };
            $objects[] = Arr::only($f, ['x', 'y', 'z', 'width', 'depth', 'height']) + [
                'id' => $id, 'type' => $type, 'label' => $f['display_name'] ?? ($f['label'] ?: (DesignerGeometry::TYPES[$type] ?? 'Calle')), 'turn' => 0,
            ];
            if (isset($f['location_id'])) {
                $links[] = ['key' => $id, 'location_id' => $f['location_id']];
            }
        }

        return ['width' => $plan['width'] ?? null, 'depth' => $plan['depth'] ?? null, 'height' => $plan['height'] ?? null,
            'orientation' => 'N', 'access' => null, 'pattern' => $plan ? DesignerGeometry::PATTERN : DesignerCodes::STANDARD, 'background' => null,
            'objects' => $objects, 'links' => $links, 'models' => [],
        ];
    }

    private function validate(Warehouse $site, array $input): array
    {
        $spec = $this->geometry->validate($input);
        if (isset($spec['background']['asset']) && ! Storage::disk('local')->exists(self::assetPath($site, $spec['background']['asset']))) {
            throw ValidationException::withMessages(['background' => 'El plano de fondo no pertenece a esta nave.']);
        }

        return $spec;
    }

    private function write(User $actor, Warehouse $site, Closure $operation): array
    {
        return DB::transaction(function () use ($actor, $site, $operation): array {
            $locked = Warehouse::query()->where('active', true)->lockForUpdate()->findOrFail($site->id);
            abort_unless($this->access->canConfigure($actor, $locked, lock: true), 403);

            return $operation($locked);
        }, 3);
    }

    private function record(Warehouse $site, User $actor, string $scenario, int $version, array $data): void
    {
        WarehousePlanRevision::create(['warehouse_id' => $site->id, 'scenario' => $scenario, 'version' => $version,
            'created_by' => $actor->id, 'geometry' => $data,
        ]);
    }

    public static function assetPath(Warehouse $site, string $asset): string
    {
        return 'warehouse-designer/'.$site->id.'/'.$asset;
    }
}
