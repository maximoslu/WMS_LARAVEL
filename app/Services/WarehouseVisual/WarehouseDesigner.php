<?php

namespace App\Services\WarehouseVisual;

use App\Models\Location;
use App\Models\LocationCodeAlias;
use App\Models\StockPallet;
use App\Models\User;
use App\Models\Warehouse;
use App\Models\WarehousePlanRevision;
use App\Services\Locations\LocationRetirement;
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
        private readonly LocationRetirement $retirement,
        private readonly DesignerLocationCapacity $capacity,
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
        $publishedPrefix = $this->publishedPrefix($site, $published);
        $spec['prefix'] ??= $site->location_prefix;

        return ['document' => $spec, 'version' => $draft?->version ?? 0,
            'latest' => (int) (clone $versions)->max('version'), 'history' => $versions->get(['version', 'created_at']),
            'published_version' => (int) ($published?->version ?? 0), 'published_prefix' => $publishedPrefix,
        ];
    }

    public function save(User $actor, Warehouse $site, array $input, int $version): array
    {
        return $this->write($actor, $site, function (Warehouse $locked) use ($actor, $input, $version): array {
            $spec = $this->validate($locked, $input);
            $draft = $this->revisions($locked)->first();
            $latest = $draft?->version ?? 0;
            abort_if($latest !== $version, 409, 'El borrador cambió en otra sesión.');
            $published = $this->revisions($locked, '')->first();
            $spec = $this->newCodeStyle($spec, $draft, $this->publishedDraft($locked, $published), $published);
            $this->record($locked, $actor, self::DRAFT, $latest + 1, ['document' => $spec]);

            return ['version' => $latest + 1, 'document' => $spec];
        });
    }

    public function palletCapacity(Warehouse $site, array $document): array
    {
        $floors = collect($document['objects'])->whereIn('type', ['floor-aisle', 'floor'])->pluck('id')->flip();
        $ids = collect($document['links'])->filter(fn (array $link): bool => $floors->has($link['key']))
            ->pluck('location_id')->map(fn ($id): int => (int) $id)->values()->all();

        $catalog = $site->locations()->whereIntegerInRaw('id', $ids)->pluck('id')->all();

        return $catalog === [] ? [] : $this->capacity->panel($catalog);
    }

    public function preview(User $actor, Warehouse $site, array $input, ?int $version = null): array
    {
        return $this->write($actor, $site, function (Warehouse $locked) use ($input, $version): array {
            $draft = $this->revisions($locked)->first();
            abort_if($version !== null && ($draft?->version ?? 0) !== $version, 409, 'El plano cambió en otra sesión.');

            return $this->review($locked, $this->validate($locked, $input), $draft);
        });
    }

    public function publish(
        User $actor,
        Warehouse $site,
        int $version,
        string $token,
        bool $confirmCatalog = false,
        ?array $input = null,
        bool $confirmStock = false,
        bool $confirmCapacity = false,
        bool $confirmPrefix = false,
    ): array {
        try {
            return $this->write($actor, $site, function (Warehouse $locked) use ($actor, $version, $token, $confirmCatalog, $input, $confirmStock, $confirmCapacity, $confirmPrefix): array {
                $draft = $this->revisions($locked)->first();
                $current = $draft?->version ?? 0;
                if ($current === $version + 1 && $draft->created_by === $actor->id && ($draft->geometry['publication_token'] ?? null) === $token) {
                    return $draft->geometry['publication_result'] + ['document' => $draft->geometry['document']];
                }
                abort_if($current !== $version || ($draft === null && $input === null), 409, 'Abre y revisa el plano vigente.');
                $spec = $this->validate($locked, $input ?? $draft->geometry['document']);
                $review = $this->review($locked, $spec, $draft);
                abort_unless(hash_equals($review['token'], $token), 409, 'El catálogo, el plano o la ocupación afectada cambiaron. Revisa de nuevo.');
                if ($review['conflicts'] !== []) {
                    throw ValidationException::withMessages(['publication' => 'Resuelve todos los conflictos antes de publicar.']);
                }
                if ($review['prefix_change'] && ! $confirmPrefix) {
                    throw ValidationException::withMessages(['confirm_prefix' => 'Confirma el cambio de prefijo antes de actualizar la nave.']);
                }
                if ($review['catalog_changes'] && ! $confirmCatalog) {
                    throw ValidationException::withMessages(['catalog_confirmed' => 'Confirma las equivalencias del catálogo antes de aplicar cambios a ubicaciones existentes.']);
                }
                if (! $confirmCapacity && collect($review['capacity_changes'])->contains('requires_confirmation', true)) {
                    throw ValidationException::withMessages([
                        'confirm_capacity' => 'Confirma el nuevo límite cuando la ocupación supera la capacidad o aún no está acreditada.',
                    ]);
                }
                if ($review['already_published']) {
                    return ['version' => $current, 'published_version' => $review['published_version'],
                        'created' => 0, 'updated' => 0, 'retired' => 0, 'document' => $review['document']];
                }

                $spec = $review['document'];
                $links = collect($spec['links'])->pluck('location_id', 'key')->all();
                if ($review['detached'] !== []) {
                    $locations = $locked->locations()->whereKey(array_column($review['detached'], 'location_id'))
                        ->orderBy('id')->lockForUpdate()->get();
                    $this->retirement->retire($actor, $locations, $confirmStock);
                }
                foreach ($review['catalog_changes'] as $entry) {
                    $location = $locked->locations()->findOrFail($entry['location_id']);
                    if ($entry['before']['code'] !== $entry['after']['code']) {
                        LocationCodeAlias::remember($location, $entry['before']['code']);
                    }
                    $location->update($entry['after']);
                }
                if (isset($spec['prefix']) && $spec['prefix'] !== $locked->location_prefix) {
                    $locked->location_prefix = $spec['prefix'];
                    $locked->save();
                }
                foreach ($review['new'] as $entry) {
                    $location = $locked->locations()->create($entry['after'] + ['active' => true]);
                    $links[$entry['key']] = $location->id;
                }
                foreach ($review['capacity_changes'] as $change) {
                    $this->capacity->apply($actor, $locked->locations()->findOrFail($links[$change['key']]), $change);
                }
                $plan = $review['geometry'];
                $plan['features'] = self::catalogFeatures($plan['features'], $links);
                $published = $review['published_version'] + 1;
                $this->record($locked, $actor, '', $published, $plan + [
                    'catalog_changes' => $review['catalog_changes'], 'prefix_change' => $review['prefix_change'],
                    'location_prefix' => $locked->location_prefix,
                ]);

                $spec['links'] = collect($links)->map(fn ($id, $key) => ['key' => $key, 'location_id' => $id])->values()->all();
                $result = ['version' => $version + 1, 'published_version' => $published, 'created' => count($review['new']),
                    'updated' => count($review['catalog_changes']), 'retired' => count($review['detached'])];
                $this->record($locked, $actor, self::DRAFT, $version + 1, ['document' => $spec, 'published_version' => $published,
                    'publication_token' => $token, 'publication_result' => $result]);

                return $result + ['document' => $spec];
            });
        } catch (UniqueConstraintViolationException) {
            abort(409, 'Otra operación incorporó un código o una revisión. Actualiza la vista previa.');
        }
    }

    /**
     * The catalog caller holds the warehouse lock and retires the locations in this transaction.
     * Keep sparse rack geometry without making a retired position reappear on the next save.
     */
    public function removeCatalogLocations(User $actor, Warehouse $site, array $locationIds): void
    {
        abort_unless(WarehouseLocationReset::allows($actor), 403);
        $retired = array_fill_keys($locationIds, true);
        $published = $this->revisions($site, '')->first();
        $draft = $this->revisions($site)->first();
        $document = $draft?->geometry['document'] ?? $this->fromVisual($published?->geometry);
        $features = collect($published?->geometry['features'] ?? []);
        $slotObjects = $features->where('type', 'slot')->filter(fn (array $feature) => isset($feature['object']))->groupBy('object');
        $removedObjects = $slotObjects->filter(fn ($slots) => $slots->every(
            fn (array $feature) => isset($retired[$feature['location_id'] ?? 0])
        ));
        $remaining = $features->reject(fn (array $feature) => isset($retired[$feature['location_id'] ?? 0])
            || $removedObjects->has($feature['object'] ?? ''));

        $links = collect($document['links'])->pluck('location_id', 'key');
        $retiredKeys = collect($this->publishedLinks($this->publishedDraft($site, $published), $published))->filter(fn ($id) => isset($retired[$id]))
            ->keys()->merge($links->filter(fn ($id) => isset($retired[$id]))->keys())
            ->reject(fn (string $key) => $links->has($key) && ! isset($retired[$links->get($key)]))->unique();
        if ($remaining->count() === $features->count() && $retiredKeys->isEmpty()) {
            return;
        }

        $removedKeys = $retiredKeys->reject(fn (string $key) => str_contains($key, ':'))->flip()->all();
        $removed = $removedObjects->union($removedKeys);
        $keep = fn (string $key): bool => ! $removed->has(explode(':', $key)[0]) && ! $retiredKeys->containsStrict($key);
        $document['objects'] = array_values(array_filter($document['objects'], fn (array $object) => ! $removed->has($object['id'])));
        $document['links'] = array_values(array_filter($document['links'], fn (array $link) => $keep($link['key'])));
        $document['overrides'] = array_values(array_filter($document['overrides'] ?? [], fn (array $entry) => $keep($entry['key'])));
        $excluded = $retiredKeys->merge($document['excluded_slots'] ?? [])
            ->filter(fn (string $key) => str_contains($key, ':') && ! $removed->has(explode(':', $key)[0]));
        $document['excluded_slots'] = $excluded->unique()->values()->all();

        $version = $published?->version ?? 0;
        $next = ['document' => $document];
        if ($remaining->count() !== $features->count()) {
            $plan = $published->geometry;
            $plan['features'] = $remaining->values()->all();
            if ($published->controlsCatalog()) {
                $plan['catalog_changes'] = [];
            }
            $this->record($site, $actor, '', $version + 1, $plan);

            if ($draft === null || ($draft->geometry['published_version'] ?? null) === $version) {
                $next['published_version'] = $version + 1;
            }
        }
        $this->record($site, $actor, self::DRAFT, ($draft?->version ?? 0) + 1, $next);
    }

    public static function catalogFeatures(array $features, array $links): array
    {
        return array_map(function (array $feature) use ($links): array {
            $data = Arr::only($feature, ['type', 'label', 'x', 'y', 'z', 'width', 'depth', 'height', 'element', 'element_code', 'object', 'level', 'key', 'generated_code', 'generated_name', 'automatic_code']);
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

    private function review(Warehouse $site, array $spec, ?WarehousePlanRevision $draft): array
    {
        $published = $this->revisions($site, '')->first();
        $publishedDraft = $this->publishedDraft($site, $published);
        $previousDocument = $publishedDraft?->geometry['document'] ?? $this->fromVisual($published?->geometry);
        $previousObjects = $previousDocument['objects'];
        $previousObjectCodes = array_column($previousObjects, 'code', 'id');
        $previousLocationCodes = array_column($previousDocument['overrides'] ?? [], 'code', 'key');
        $spec = $this->removeRacksOfDeletedStreets($spec, $previousObjects);
        $spec = $this->newCodeStyle($spec, $draft, $publishedDraft, $published);
        $plan = $this->geometry->project($spec, $site->code);
        $racksWithoutLocations = collect($spec['objects'])->where('type', 'rack')->keyBy('id')
            ->except(collect($plan['features'])->where('type', 'slot')->pluck('object')->all());
        $historicalRacks = collect($previousObjects)->where('type', 'rack')->filter(fn (array $object) => empty($object['model']))->pluck('id');
        if ($racksWithoutLocations->except($historicalRacks->all())->isNotEmpty()) {
            throw ValidationException::withMessages(['objects' => 'Cada estantería nueva o configurada necesita un modelo y al menos un hueco.']);
        }
        $version = $published?->version ?? 0;
        $catalogFields = ['code', 'name', 'zone', 'aisle', 'rack', 'level', 'position'];
        $locations = $site->locations()->orderBy('id')->lockForUpdate()
            ->get(['id', 'active', 'catalog_version', 'warehouse_id', ...$catalogFields])->keyBy('id');
        $codes = $locations->groupBy(fn (Location $location) => LocationCode::normalize($location->code));
        $previousSlots = collect($published?->geometry['features'] ?? [])
            ->filter(fn ($f) => $f['type'] === 'slot' && isset($f['location_id']))->keyBy('location_id');
        $slotKeys = collect($plan['features'])->where('type', 'slot')->pluck('key')->flip();
        $previousLinks = $this->publishedLinks($publishedDraft, $published);
        $links = collect($spec['links'])->pluck('location_id', 'key')->map(fn ($id) => (int) $id)->all();
        $explicitIds = array_flip($links);
        foreach ($previousLinks as $key => $id) {
            if ($slotKeys->has($key) && ! isset($explicitIds[$id])) {
                $links[$key] ??= $id;
            }
        }
        foreach ($links as $key => $id) {
            if (! $slotKeys->has($key) && ($previousLinks[$key] ?? null) === $id) {
                unset($links[$key]);
            }
        }
        $spec['links'] = collect($links)->map(fn ($id, $key) => ['key' => $key, 'location_id' => $id])->values()->all();
        $occupied = StockPallet::query()->whereIn('location_id', $site->locations()->select('id'))
            ->withPhysicalStock()->distinct()->pluck('location_id')->flip();
        $stockTrace = StockPallet::query()->whereIn('location_id', $site->locations()->select('id'))
            ->whereHas('reservations', fn ($query) => $query->active())->distinct()->pluck('location_id');
        $occupied = $occupied->union($stockTrace->flip());

        $result = ['new' => [], 'linked' => [], 'modified' => [], 'catalog_changes' => [], 'detached' => [], 'occupied' => [], 'conflicts' => [], 'warnings' => []];
        $prefix = $spec['prefix'] ?? null;
        $beforePrefix = $this->publishedPrefix($site, $published, $publishedDraft);
        $result['prefix_change'] = $prefix !== null && $prefix !== $beforePrefix
            ? ['before' => $beforePrefix, 'after' => $prefix] : null;
        $claimingPrefix = $prefix !== null && $prefix !== $site->location_prefix;
        if ($claimingPrefix && $this->prefixInUse($site, $prefix)) {
            $result['conflicts'][] = ['code' => $prefix, 'kind' => 'prefix_taken', 'message' => 'El prefijo de ubicaciones ya está en uso en otra nave.'];
        }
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
                $id = $location->id;
                $old = $previousSlots->get($id);
                if (($next['zone'] ?? null) === null && ($old['element'] ?? null) !== 'floor') {
                    unset($next['zone']);
                }
                $next = $spec['pattern'] === DesignerCodes::STANDARD ? $next + $before : $before;
                $wasAutomatic = $old['automatic_code'] ?? (! ($previousLocationCodes[$old['key'] ?? ''] ?? null)
                    && ! ($previousObjectCodes[$old['object'] ?? ''] ?? null));
                $matchesGenerated = ($old['generated_code'] ?? null) === $location->code;
                $next['code'] = $feature['custom_code'] ?: ($matchesGenerated && (! $result['prefix_change'] || $wasAutomatic)
                    ? $feature['code'] : $location->code);
                $feature['automatic_code'] = $feature['automatic_code'] && $matchesGenerated
                    && (! $result['prefix_change'] || $wasAutomatic);
                $next['name'] = $feature['custom_name'] ?: (isset($old['generated_name']) && $old['generated_name'] === $location->name
                    ? $feature['name'] : $location->name);
                $feature['code'] = $next['code'];
                $entry = ['key' => $key, 'object' => $feature['object'], 'code' => $location->code, 'location_id' => $id];
                $result['linked'][] = $entry;
                if (array_diff_assoc($next, $before)) {
                    $result['catalog_changes'][] = $entry + ['before' => $before, 'after' => $next, 'occupied' => $occupied->has($id)];
                }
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
                } else {
                    $result['new'][] = ['key' => $key, 'object' => $feature['object'], 'code' => $code, 'after' => $next];
                }
            }
            $code = LocationCode::normalize($feature['code']);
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
        $retiring = $previousSlots->except(array_values($links))->intersectByKeys($locations);
        foreach ($retiring as $id => $removed) {
            $entry = ['location_id' => $id, 'code' => $locations->get($id)->code, 'kind' => 'detached_location'];
            $result['detached'][] = $entry;
            if ($occupied->has($id)) {
                $result['occupied'][] = $entry;
            }
        }

        // Codes of retiring locations become available when the same transaction retires them.
        $availableCatalog = $codes->map(fn ($matches) => $matches->reject(fn (Location $location) => $retiring->has($location->id)));
        $result['new'] = array_values(array_filter($result['new'], function (array $entry) use ($availableCatalog, &$result): bool {
            $matches = $availableCatalog->get($entry['code']);
            if ($matches?->isNotEmpty()) {
                $result['conflicts'][] = ['key' => $entry['key'], 'code' => $entry['code'], 'object' => $entry['object'],
                    'location_id' => $matches->count() === 1 ? $matches->first()->id : null,
                    'message' => 'El código ya existe en esta nave. Vincula su ubicación o cambia la nomenclatura.'];

                return false;
            }

            return true;
        }));
        foreach ($result['catalog_changes'] as $entry) {
            $code = LocationCode::normalize($entry['after']['code']);
            if ($code !== LocationCode::normalize($entry['before']['code']) && $availableCatalog->get($code)?->isNotEmpty()) {
                $result['conflicts'][] = ['key' => $entry['key'], 'object' => $entry['object'], 'code' => $code,
                    'message' => 'El nuevo código pertenece a otra ubicación de esta nave. Elige un código libre.'];
            }
        }
        $aliases = LocationCodeAlias::query()->where('warehouse_id', $site->id)->pluck('location_id', 'code');
        foreach (array_merge($result['new'], $result['catalog_changes']) as $entry) {
            $code = LocationCode::normalize($entry['after']['code']);
            $owner = $aliases->get($code);
            if ($owner !== null && (int) $owner !== ($entry['location_id'] ?? null)
                && $code !== ($entry['before']['code'] ?? null)) {
                $result['conflicts'][] = ['key' => $entry['key'], 'object' => $entry['object'], 'code' => $code,
                    'message' => 'El código pertenece a una etiqueta anterior de otra ubicación de esta nave. Elige un código libre.'];
            }
        }
        $result['retirement'] = $retiring->isEmpty() ? null : $this->retirement->impact($locations->only($retiring->keys()->all())->values());
        $result['capacity_changes'] = $this->capacity->review($plan['features'], array_intersect($links, $locations->keys()->all()), $spec['objects']);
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

        return $result + ['geometry' => $plan, 'document' => $spec, 'published_version' => $version,
            'already_published' => ! $claimingPrefix && ! $result['catalog_changes'] && ! $result['new'] && ! $result['detached'] && ! $result['capacity_changes']
                && ($draft?->geometry['published_version'] ?? null) === $version && $draft?->geometry['document'] == $spec,
            'token' => hash('sha256', json_encode($this->canonical([$spec, $draft?->version, $version, $result]), JSON_THROW_ON_ERROR)),
        ];
    }

    private function newCodeStyle(array $spec, ?WarehousePlanRevision $draft, ?WarehousePlanRevision $publishedDraft, ?WarehousePlanRevision $published): array
    {
        if ($spec['pattern'] !== DesignerCodes::STANDARD) {
            return $spec;
        }

        $known = collect($publishedDraft?->geometry['document']['objects'] ?? $this->fromVisual($published?->geometry)['objects'])
            ->merge($draft?->geometry['document']['objects'] ?? [])->keyBy('id');
        foreach ($spec['objects'] as &$object) {
            if (in_array($object['type'], ['floor-aisle', 'floor', 'rack'], true)) {
                $previous = $known->get($object['id']);
                $style = $previous === null ? DesignerCodes::COMPACT : ($previous['code_style'] ?? null);
                if ($style !== null) {
                    $object['code_style'] ??= $style;
                }
            }
        }

        return $spec;
    }

    private function removeRacksOfDeletedStreets(array $spec, array $previousObjects): array
    {
        $objects = collect($spec['objects'])->keyBy('id');
        $street = fn (array $object): string => LocationCode::normalize(($object['aisle'] ?? null) ?: ($object['number'] ?? null));
        $isStreet = fn (array $object): bool => in_array($object['type'], ['rack-aisle', 'floor-aisle', 'aisle'], true);
        $deleted = collect($previousObjects)->filter($isStreet)->reject(fn (array $object) => $objects->has($object['id']))
            ->map($street)->filter(fn (string $aisle) => $aisle !== '')->diff($objects->filter($isStreet)->map($street))->flip();
        if ($deleted->isEmpty()) {
            return $spec;
        }

        $removed = $objects->filter(fn (array $object) => $object['type'] === 'rack' && $deleted->has(LocationCode::normalize($object['aisle'] ?? null)));
        $keep = fn (string $key): bool => ! $removed->has(explode(':', $key)[0]);
        $spec['objects'] = $objects->except($removed->keys()->all())->values()->all();
        $spec['links'] = array_values(array_filter($spec['links'], fn (array $link) => $keep($link['key'])));
        $spec['overrides'] = array_values(array_filter($spec['overrides'] ?? [], fn (array $entry) => $keep($entry['key'])));
        $spec['excluded_slots'] = array_values(array_filter($spec['excluded_slots'] ?? [], $keep));

        return $spec;
    }

    private function publishedPrefix(Warehouse $site, ?WarehousePlanRevision $published, ?WarehousePlanRevision $publishedDraft = null): ?string
    {
        return $site->location_prefix ?? $published?->geometry['location_prefix']
            ?? ($publishedDraft ?? $this->publishedDraft($site, $published))?->geometry['document']['prefix']
            ?? DesignerCodes::prefix($site->code);
    }

    private function prefixInUse(Warehouse $site, string $prefix): bool
    {
        $otherSites = Warehouse::query()->whereKeyNot($site->id);

        return (clone $otherSites)->where('location_prefix', $prefix)->exists()
            || $otherSites->whereNull('location_prefix')->where('active', true)->get()->contains(
                fn (Warehouse $other): bool => $this->publishedPrefix($other, $this->revisions($other, '')->first()) === $prefix
            );
    }

    private function publishedDraft(Warehouse $site, ?WarehousePlanRevision $published): ?WarehousePlanRevision
    {
        return $published === null ? null : $this->revisions($site)->where('geometry->published_version', $published->version)->first();
    }

    private function publishedLinks(?WarehousePlanRevision $draft, ?WarehousePlanRevision $published): array
    {
        if ($published === null) {
            return [];
        }

        if ($draft !== null) {
            return collect($draft->geometry['document']['links'])->pluck('location_id', 'key')->all();
        }

        // Legacy viewer plans expose one object per rectangle when opened in the designer.
        return collect($this->fromVisual($published->geometry)['links'])->pluck('location_id', 'key')->all();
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
        $spec['prefix'] ??= $site->location_prefix;
        if (isset($spec['background']['asset']) && ! Storage::disk('local')->exists(self::assetPath($site, $spec['background']['asset']))) {
            throw ValidationException::withMessages(['background' => 'El plano de fondo no pertenece a esta nave.']);
        }

        return $spec;
    }

    private function write(User $actor, Warehouse $site, Closure $operation): array
    {
        return DB::transaction(function () use ($actor, $site, $operation): array {
            $locked = Warehouse::query()->where('active', true)->lockForUpdate()->findOrFail($site->id);
            $user = User::query()->lockForUpdate()->findOrFail($actor->id);
            abort_unless(WarehouseLocationReset::allows($user), 403);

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
