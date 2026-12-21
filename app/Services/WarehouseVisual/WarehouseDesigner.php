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

    public function publish(User $actor, Warehouse $site, int $version, string $token): array
    {
        try {
            return $this->write($actor, $site, function (Warehouse $locked) use ($actor, $version, $token): array {
                $draft = $this->revisions($locked)->first();
                abort_if($draft === null || $draft->version !== $version, 409, 'Guarda y revisa el borrador vigente.');
                $spec = $this->validate($locked, $draft->geometry['document']);
                $review = $this->review($locked, $spec);
                abort_unless(hash_equals($review['token'], $token), 409, 'El catálogo, el plano o la ocupación afectada cambiaron. Revisa de nuevo.');
                if ($review['conflicts'] !== []) {
                    throw ValidationException::withMessages(['publication' => 'Resuelve todos los conflictos antes de publicar.']);
                }
                abort_if($review['already_published'], 409, 'Este borrador ya está publicado.');
                $links = collect($spec['links'])->pluck('location_id', 'key')->all();
                foreach ($review['new'] as $entry) {
                    $location = $locked->locations()->create([
                        'code' => $entry['code'], 'name' => 'Ubicación '.$entry['code'],
                        'aisle' => substr($entry['aisle'], 0, 25), 'rack' => substr($entry['rack'], 0, 25),
                        'level' => $entry['level'], 'position' => $entry['position'], 'active' => true,
                    ]);
                    $links[$entry['key']] = $location->id;
                }
                $plan = $review['geometry'];
                $plan['features'] = array_map(function (array $feature) use ($links): array {
                    $data = Arr::only($feature, ['type', 'label', 'x', 'y', 'z', 'width', 'depth', 'height']);
                    $data['location_id'] = isset($feature['key']) ? $links[$feature['key']] : null;

                    return $data;
                }, $plan['features']);
                $published = $review['published_version'] + 1;
                $this->record($locked, $actor, '', $published, $plan);

                $spec['links'] = collect($links)->map(fn ($id, $key) => ['key' => $key, 'location_id' => $id])->values()->all();
                $this->record($locked, $actor, self::DRAFT, $version + 1, ['document' => $spec, 'published_version' => $published]);

                return ['version' => $version + 1, 'published_version' => $published, 'created' => count($review['new']), 'document' => $spec];
            });
        } catch (UniqueConstraintViolationException) {
            abort(409, 'Otra operación incorporó un código o una revisión. Actualiza la vista previa.');
        }
    }

    private function review(Warehouse $site, array $spec): array
    {
        $plan = $this->geometry->project($spec, $site->code);
        $published = $this->revisions($site, '')->first();
        $draft = $this->revisions($site)->first();
        $version = $published?->version ?? 0;
        $locations = $site->locations()->get(['id', 'code', 'active'])->keyBy('id');
        $codes = $locations->groupBy(fn (Location $location) => LocationCode::normalize($location->code));
        $links = collect($spec['links'])->pluck('location_id', 'key')->all();
        $previousSlots = collect($published?->geometry['features'] ?? [])
            ->filter(fn ($f) => $f['type'] === 'slot')->keyBy('location_id');
        $occupied = StockPallet::query()->whereIn('location_id', $site->locations()->select('id'))
            ->withPhysicalStock()->distinct()->pluck('location_id')->flip();
        $stockTrace = StockPallet::query()->whereIn('location_id', $site->locations()->select('id'))
            ->whereHas('reservations', fn ($query) => $query->active())->distinct()->pluck('location_id');
        $occupied = $occupied->union($stockTrace->flip());

        $result = ['new' => [], 'linked' => [], 'modified' => [], 'detached' => [], 'occupied' => [], 'conflicts' => [], 'warnings' => []];
        $found = [];
        $seen = [];
        foreach ($plan['features'] as &$feature) {
            if ($feature['type'] !== 'slot') {
                continue;
            }
            $key = $feature['key'];
            $seen[$key] = true;
            $feature['location_id'] = isset($links[$key]) ? (int) $links[$key] : null;
            $location = $locations->get($feature['location_id']);
            if ($location) {
                $feature['code'] = $location->code;
                $id = $location->id;
                $entry = ['key' => $key, 'code' => $location->code, 'location_id' => $id];
                $result['linked'][] = $entry;
                $old = $previousSlots->get($id);
                if ($old && $this->dimensions($old) !== $this->dimensions($feature)) {
                    $result['modified'][] = $entry;
                }
                if ($occupied->has($id) && (! $old || $this->dimensions($old) !== $this->dimensions($feature))) {
                    $result['occupied'][] = $entry;
                }
            } elseif (isset($links[$key])) {
                $result['conflicts'][] = ['key' => $key, 'message' => 'La ubicación vinculada no pertenece a esta nave.'];
            } else {
                $code = LocationCode::normalize($feature['code']);
                $feature['code'] = $code;
                if (! preg_match('/\A[A-Z0-9-]{1,48}\z/D', $code)) {
                    $result['conflicts'][] = ['key' => $key, 'code' => $code, 'message' => 'Código vacío o no válido para Code 39.'];
                } elseif ($codes->has($code)) {
                    $matches = $codes->get($code);
                    $result['conflicts'][] = ['key' => $key, 'code' => $code,
                        'location_id' => $matches->count() === 1 ? $matches->first()->id : null,
                        'message' => 'El código ya existe en esta nave. Vincula su ubicación o cambia la nomenclatura.'];
                } else {
                    $result['new'][] = Arr::only($feature, ['key', 'code', 'aisle', 'rack', 'level', 'position']);
                }
            }
            $code = LocationCode::normalize($feature['code']);
            if (isset($found[$code])) {
                $result['conflicts'][] = ['key' => $key, 'code' => $code, 'message' => 'Código repetido dentro del plano.'];
            }
            $found[$code] = true;
        }
        unset($feature);

        foreach (array_diff_key($links, $seen) as $key => $unused) {
            $result['conflicts'][] = ['key' => $key, 'message' => 'Se conserva un vínculo de una posición que ya no existe en el borrador.'];
        }
        foreach ($previousSlots->except(array_values($links)) as $id => $removed) {
            $entry = ['location_id' => $id, 'code' => $locations->get($id)?->code ?? $removed['label']];
            $result['detached'][] = $entry;
            if ($occupied->has($id)) {
                $result['occupied'][] = $entry;
                $result['conflicts'][] = $entry + ['message' => 'Una ubicación ocupada o reservada del plano vigente debe permanecer vinculada.'];
            }
        }

        $paths = array_filter($plan['features'], fn ($f) => in_array($f['element'], ['aisle', 'traffic'], true));
        $obstacles = array_filter($plan['features'], fn ($f) => in_array($f['element'], ['rack', 'obstacle', 'floor'], true));
        foreach ($paths as $path) {
            foreach ($obstacles as $obstacle) {
                if ($this->geometry->overlap($path, $obstacle)) {
                    $result['warnings'][] = $path['label'].' invade '.$obstacle['label'].'. Revisa el paso útil.';
                    break;
                }
            }
        }

        return $result + ['geometry' => $plan, 'published_version' => $version,
            'already_published' => ($draft?->geometry['published_version'] ?? null) === $version && $draft?->geometry['document'] == $spec,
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
            $type = match ($f['type']) {
                'zone' => 'free', default => $f['type'],
            };
            $objects[] = Arr::only($f, ['x', 'y', 'z', 'width', 'depth', 'height']) + [
                'id' => $id, 'type' => $type, 'label' => $f['label'] ?: DesignerGeometry::TYPES[$type], 'turn' => 0,
            ];
            if (isset($f['location_id'])) {
                $links[] = ['key' => $id, 'location_id' => $f['location_id']];
            }
        }

        return ['width' => $plan['width'] ?? null, 'depth' => $plan['depth'] ?? null, 'height' => $plan['height'] ?? null,
            'orientation' => 'N', 'access' => null, 'pattern' => DesignerGeometry::PATTERN, 'background' => null,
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
