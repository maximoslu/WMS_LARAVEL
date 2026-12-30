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
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Crypt;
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
        $baseline = $this->publishedDraft($site, $published);
        $publishedPrefix = $this->publishedPrefix($site, $published, $baseline);
        $spec['prefix'] ??= $site->location_prefix;

        return ['document' => $spec, 'version' => $draft?->version ?? 0,
            'latest' => (int) (clone $versions)->max('version'), 'history' => $versions->get(['version', 'created_at']),
            'published_version' => (int) ($published?->version ?? 0), 'published_prefix' => $publishedPrefix,
            'published_targets' => $this->publishedTargets($published, $baseline),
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
        bool $confirmCapacity = false,
        bool $confirmPrefix = false,
    ): array {
        try {
            return $this->write($actor, $site, function (Warehouse $locked) use ($actor, $version, $token, $confirmCatalog, $input, $confirmCapacity, $confirmPrefix): array {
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
                foreach ($review['catalog_changes'] as $entry) {
                    $location = $locked->locations()->findOrFail($entry['location_id']);
                    if ($entry['before']['code'] !== $entry['after']['code']) {
                        LocationCodeAlias::remember($location, $entry['before']['code']);
                    }
                    $location->update($entry['after']);
                }
                if ($review['published_version'] === 0 && isset($spec['prefix']) && $spec['prefix'] !== $locked->location_prefix) {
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
                    'updated' => count($review['catalog_changes']), 'retired' => 0];
                $this->record($locked, $actor, self::DRAFT, $version + 1, ['document' => $spec, 'published_version' => $published,
                    'publication_token' => $token, 'publication_result' => $result]);

                return $result + ['document' => $spec];
            });
        } catch (UniqueConstraintViolationException) {
            abort(409, 'Otra operación incorporó un código o una revisión. Actualiza la vista previa.');
        }
    }

    public function retire(User $actor, Warehouse $site, int $version, array $objects, array $ids, ?string $token): array
    {
        return $this->write($actor, $site, function (Warehouse $locked) use ($actor, $version, $objects, $ids, $token): array {
            [$draft, $published, $baseline] = $this->operationRevisions($locked, $version);
            $ids = array_map('intval', $ids);
            $this->assertLinkOwnership($locked, $ids);
            $targets = collect($this->publishedTargets($published, $baseline))
                ->filter(fn (array $target): bool => in_array($target['object'], $objects, true));
            $publishedIds = $targets->pluck('location_id')->sort(SORT_NUMERIC)->values()->all();
            sort($ids, SORT_NUMERIC);
            abort_unless($publishedIds === $ids && $targets->pluck('object')->unique()->count() === count($objects),
                422, 'La selección no coincide con los elementos y ubicaciones publicados de esta nave.');

            $locations = $locked->locations()->whereIntegerInRaw('id', $ids)->orderBy('id')->lockForUpdate()->get();
            abort_unless($locations->count() === count($ids), 409, 'La selección ya no existe en el catálogo de esta nave.');
            $locationsById = $locations->keyBy('id');
            $impact = $this->retirement->impact($locations);
            $review = [
                'warehouse' => $locked->only(['id', 'name']),
                'locations' => $targets->map(function (array $target) use ($locationsById): array {
                    $location = $locationsById[$target['location_id']];

                    return $location->only(['id', 'name', 'code']) + ['object' => $target['object']];
                })->values()->all(),
                'impact' => Arr::except($impact, ['fingerprint']),
                'pending_draft' => $this->hasPendingDraft($draft, $published),
            ];
            $digest = $this->operationDigest('retire', $actor, $locked, $version, $published, [$ids, $objects, $impact['fingerprint']]);
            if ($token === null) {
                return $review + ['token' => $this->operationToken($digest)];
            }

            $this->assertOperationToken($token, $digest);
            $this->retirement->retire($actor, $locations, true);
            $this->removeCatalogLocations($actor, $locked, $ids);
            $current = $this->open($locked, null);

            return ['retired' => count($ids), 'version' => $current['version'], 'published_version' => $current['published_version']];
        });
    }

    public function changePrefix(User $actor, Warehouse $site, int $version, string $input, ?string $token): array
    {
        $prefix = DesignerCodes::normalizePrefix($input);
        if ($prefix === null || ! preg_match('/\A[A-Z0-9]{1,12}\z/D', $prefix)) {
            throw ValidationException::withMessages(['prefix' => 'Usa de 1 a 12 letras de la A a la Z o números, sin espacios interiores.']);
        }

        try {
            return $this->write($actor, $site, function (Warehouse $locked) use ($actor, $version, $prefix, $token): array {
                [$draft, $published, $baseline] = $this->operationRevisions($locked, $version);
                $document = $baseline?->geometry['document'] ?? $this->fromVisual($published?->geometry);
                $document['prefix'] = $prefix;
                $pending = $draft?->geometry['document'] ?? $document;
                $pending['prefix'] = $prefix;
                $plan = $published?->geometry;
                $catalog = $locked->locations()->orderBy('id')->lockForUpdate()->get()->keyBy('id');
                $conflicts = [];
                if ($this->prefixInUse($locked, $prefix)) {
                    $conflicts[] = ['code' => $prefix, 'message' => 'El nuevo prefijo ya está en uso en otra nave. Elige un prefijo propio.'];
                }
                $changes = $baseline === null ? [] : $this->preparePrefixChanges($locked, $catalog, $document, $plan, $conflicts);
                $review = [
                    'warehouse' => $locked->only(['id', 'name']),
                    'before' => $this->publishedPrefix($locked, $published, $baseline), 'after' => $prefix,
                    'catalog_changes' => $changes, 'conflicts' => $conflicts,
                    'pending_draft' => $this->hasPendingDraft($draft, $published),
                    'already_current' => $locked->location_prefix === $prefix && $changes === [],
                ];
                $digest = $this->operationDigest('prefix', $actor, $locked, $version, $published, $review);
                if ($token === null) {
                    return $review + ['token' => $this->operationToken($digest)];
                }

                $this->assertOperationToken($token, $digest);
                abort_if($conflicts !== [], 422, 'Resuelve los conflictos de nomenclatura indicados antes de confirmar.');
                $publishedVersion = $published?->version ?? 0;
                if ($review['already_current']) {
                    return ['updated' => 0, 'version' => $version, 'published_version' => $publishedVersion];
                }

                foreach ($changes as $change) {
                    $location = $catalog[$change['location_id']];
                    LocationCodeAlias::remember($location, $change['before']['code']);
                    $location->update($change['after']);
                }
                $locked->location_prefix = $prefix;
                $locked->save();

                if ($plan !== null) {
                    $plan['location_prefix'] = $prefix;
                    $plan['prefix_change'] = ['before' => $review['before'], 'after' => $prefix];
                    if ($published->controlsCatalog()) {
                        $plan['catalog_changes'] = $changes;
                    }
                    $this->record($locked, $actor, '', ++$publishedVersion, $plan);
                    $this->recordRebasedDraft($locked, $actor, $version, $publishedVersion, $document, $pending);
                } else {
                    $this->record($locked, $actor, self::DRAFT, $version + 1, ['document' => $pending]);
                }

                return ['updated' => count($changes), 'version' => (int) $this->revisions($locked)->max('version'),
                    'published_version' => $publishedVersion];
            });
        } catch (UniqueConstraintViolationException) {
            abort(409, 'El prefijo o uno de los códigos cambió. Vuelve a revisar la nomenclatura.');
        }
    }

    private function preparePrefixChanges(Warehouse $site, Collection $catalog, array $document, array &$plan, array &$conflicts): array
    {
        $geometry = $this->geometry->project($document, $site->code);
        $proposed = collect($geometry['features'])->where('type', 'slot')->keyBy('key');
        $elementCodes = collect($geometry['features'])->whereNotNull('element_code')->pluck('element_code', 'object');
        $objects = array_column($document['objects'], 'code', 'id');
        $overrides = array_column($document['overrides'] ?? [], 'code', 'key');
        $existing = $catalog->keyBy(fn (Location $location): string => LocationCode::normalize($location->code));
        $aliases = LocationCodeAlias::query()->where('warehouse_id', $site->id)->pluck('location_id', 'code');
        $changes = [];
        $claimed = [];

        foreach ($plan['features'] as &$feature) {
            $id = $feature['location_id'] ?? null;
            if ($id === null) {
                if ($elementCodes->has($feature['object'] ?? '')) {
                    $feature['element_code'] = $elementCodes[$feature['object']];
                }

                continue;
            }

            $location = $catalog->get($id);
            abort_unless($location, 422, 'El plano contiene una ubicación que no pertenece al catálogo de esta nave.');
            $next = $proposed->get($feature['key'] ?? '');
            $automatic = $feature['automatic_code'] ?? (! ($objects[$feature['object'] ?? ''] ?? null)
                && ! ($overrides[$feature['key'] ?? ''] ?? null));
            if (! $next || ! $automatic || ($feature['generated_code'] ?? null) !== $location->code) {
                continue;
            }

            $code = LocationCode::normalize($next['code']);
            if ($code === $location->code) {
                continue;
            }
            if (! preg_match('/\A[A-Z0-9-]{1,48}\z/D', $code) || isset($claimed[$code])
                || ($existing->has($code) && $existing[$code]->id !== $location->id)
                || ($aliases->has($code) && (int) $aliases[$code] !== $location->id)) {
                $conflicts[] = ['code' => $code, 'message' => 'El código no está disponible en esta nave. Revisa el código o la etiqueta anterior en el catálogo.'];

                continue;
            }

            $claimed[$code] = true;
            $changes[] = ['key' => $feature['key'], 'location_id' => $location->id, 'name' => $location->name,
                'before' => ['code' => $location->code], 'after' => ['code' => $code]];
            $feature['label'] = $feature['generated_code'] = $code;
            if (isset($next['element_code'])) {
                $feature['element_code'] = $next['element_code'];
            }
            $feature['automatic_code'] = true;
        }
        unset($feature);

        return $changes;
    }

    private function operationRevisions(Warehouse $site, int $version): array
    {
        $draft = $this->revisions($site)->first();
        abort_unless(($draft?->version ?? 0) === $version, 409, 'El plano cambió en otra sesión. Abre el borrador vigente.');
        $published = $this->revisions($site, '')->first();
        $baseline = $this->publishedDraft($site, $published);
        $this->assertLinkOwnership($site, [
            ...array_column($draft?->geometry['document']['links'] ?? [], 'location_id'),
            ...array_column($baseline?->geometry['document']['links'] ?? [], 'location_id'),
            ...array_filter(array_column($published?->geometry['features'] ?? [], 'location_id')),
        ]);

        return [$draft, $published, $baseline];
    }

    private function publishedTargets(?WarehousePlanRevision $published, ?WarehousePlanRevision $baseline): array
    {
        return collect($published?->geometry['features'] ?? [])
            ->filter(fn (array $feature): bool => $feature['type'] === 'slot' && isset($feature['location_id']))
            ->map(fn (array $feature, int $index): array => [
                'object' => $baseline === null ? 'visual-'.($index + 1) : ($feature['object'] ?? 'visual-'.($index + 1)),
                'location_id' => (int) $feature['location_id'],
            ])->values()->all();
    }

    private function hasPendingDraft(?WarehousePlanRevision $draft, ?WarehousePlanRevision $published): bool
    {
        return $draft !== null && ($draft->geometry['published_version'] ?? null) !== $published?->version;
    }

    private function operationDigest(string $operation, User $actor, Warehouse $site, int $version, ?WarehousePlanRevision $published, array $impact): string
    {
        return hash('sha256', json_encode($this->canonical([$operation, $actor->id, $site->id, $version, $published?->id, $impact]), JSON_THROW_ON_ERROR));
    }

    private function operationToken(string $digest): string
    {
        return Crypt::encryptString(now()->addMinutes(15)->timestamp.':'.$digest);
    }

    private function assertOperationToken(string $token, string $digest): void
    {
        try {
            [$expires, $expected] = array_pad(explode(':', Crypt::decryptString($token), 2), 2, '');
        } catch (DecryptException) {
            abort(409, 'La confirmación no es válida. Abre una nueva revisión.');
        }
        abort_unless(now()->timestamp <= (int) $expires && hash_equals($digest, $expected),
            409, 'La selección o su impacto cambiaron. Abre una nueva revisión.');
    }

    public function assertLinkOwnership(Warehouse $site, array $locationIds): void
    {
        if ($locationIds !== [] && Location::query()->whereIntegerInRaw('id', $locationIds)->where('warehouse_id', '!=', $site->id)->exists()) {
            throw ValidationException::withMessages(['links' => 'La operación contiene ubicaciones que pertenecen a otra nave.']);
        }
    }

    /**
     * The catalog caller holds the warehouse lock and retires the locations in this transaction.
     * Keep sparse rack geometry without making a retired position reappear on the next save.
     */
    public function removeCatalogLocations(User $actor, Warehouse $site, array $locationIds): void
    {
        abort_unless(WarehouseLocationReset::allows($actor), 403);
        $this->assertLinkOwnership($site, $locationIds);
        $retired = array_fill_keys($locationIds, true);
        $published = $this->revisions($site, '')->first();
        $draft = $this->revisions($site)->first();
        $baseline = $this->publishedDraft($site, $published);
        $publishedDocument = $baseline?->geometry['document'] ?? $this->fromVisual($published?->geometry);
        $pending = $draft?->geometry['document'] ?? $publishedDocument;
        $features = collect($published?->geometry['features'] ?? []);
        $retiredKeys = collect($publishedDocument['links'])->filter(fn (array $link): bool => isset($retired[$link['location_id']]))
            ->pluck('key')->all();
        $removedObjects = $features->where('type', 'slot')->filter(fn (array $feature): bool => isset($feature['object']))
            ->groupBy('object')->filter(fn (Collection $slots): bool => $slots->every(
                fn (array $feature): bool => isset($retired[$feature['location_id'] ?? 0])
            ))->keys()->all();
        $removedSet = array_fill_keys($removedObjects, true);
        $remaining = $features->reject(fn (array $feature): bool => isset($retired[$feature['location_id'] ?? 0])
            || isset($removedSet[$feature['object'] ?? '']));

        $nextDraft = $this->withoutRetiredLocations($pending, $retired, $retiredKeys, $removedObjects);
        $version = $draft?->version ?? 0;
        if ($remaining->count() !== $features->count()) {
            $plan = $published->geometry;
            $plan['features'] = $remaining->values()->all();
            if ($published->controlsCatalog()) {
                $plan['catalog_changes'] = [];
            }
            $newPublished = $published->version + 1;
            $this->record($site, $actor, '', $newPublished, $plan);

            $nextPublished = $this->withoutRetiredLocations($publishedDocument, $retired, $retiredKeys, $removedObjects);
            $this->recordRebasedDraft($site, $actor, $version, $newPublished, $nextPublished, $nextDraft);
        } elseif ($nextDraft != $pending) {
            $this->record($site, $actor, self::DRAFT, $version + 1, ['document' => $nextDraft]);
        }
    }

    private function withoutRetiredLocations(array $document, array $retired, array $publishedKeys, array $fullyRetired): array
    {
        $links = collect($document['links'])->pluck('location_id', 'key');
        $retiredKeys = $links->filter(fn ($id): bool => isset($retired[$id]))->keys()
            ->merge($publishedKeys)->reject(fn (string $key): bool => $links->has($key) && ! isset($retired[$links[$key]]))->unique();
        if ($retiredKeys->isEmpty()) {
            return $document;
        }

        $remainingObjects = $links->reject(fn ($id): bool => isset($retired[$id]))->keys()
            ->map(fn (string $key): string => explode(':', $key, 2)[0]);
        $removed = $retiredKeys->reject(fn (string $key): bool => str_contains($key, ':'))->merge($fullyRetired)
            ->diff($remainingObjects)->flip();
        $keep = fn (string $key): bool => ! $removed->has(explode(':', $key, 2)[0]) && ! $retiredKeys->containsStrict($key);
        $document['objects'] = array_values(array_filter($document['objects'], fn (array $object): bool => ! $removed->has($object['id'])));
        $document['links'] = array_values(array_filter($document['links'], fn (array $link): bool => $keep($link['key'])));
        $document['overrides'] = array_values(array_filter($document['overrides'] ?? [], fn (array $entry): bool => $keep($entry['key'])));
        $document['excluded_slots'] = $retiredKeys->merge($document['excluded_slots'] ?? [])
            ->filter(fn (string $key): bool => str_contains($key, ':') && ! $removed->has(explode(':', $key, 2)[0]))
            ->unique()->values()->all();

        return $document;
    }

    private function recordRebasedDraft(Warehouse $site, User $actor, int $version, int $publishedVersion, array $published, array $draft): void
    {
        $this->record($site, $actor, self::DRAFT, ++$version, ['document' => $published, 'published_version' => $publishedVersion]);
        if ($draft != $published) {
            $this->record($site, $actor, self::DRAFT, $version + 1, ['document' => $draft]);
        }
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
        $this->assertLinkOwnership($site, [
            ...array_column($spec['links'], 'location_id'),
            ...array_column($previousDocument['links'], 'location_id'),
            ...array_filter(array_column($published?->geometry['features'] ?? [], 'location_id')),
        ]);
        $spec = $this->newCodeStyle($spec, $draft, $publishedDraft, $published);
        $proposedObjects = array_column($spec['objects'], null, 'id');
        $previousObjectsById = array_column($previousObjects, null, 'id');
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
        $claimingPrefix = $published === null && $prefix !== null && $prefix !== $site->location_prefix;
        if ($published !== null && $result['prefix_change']) {
            $result['conflicts'][] = ['code' => $prefix, 'kind' => 'separate_prefix',
                'message' => 'Revisa y aplica el cambio por separado desde Prefijo de ubicaciones.'];
        } elseif ($claimingPrefix && $this->prefixInUse($site, $prefix)) {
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
                $codeFields = ['type', 'label', 'number', 'aisle', 'model', 'code_style', 'code', 'side'];
                $previousObject = $previousObjectsById[$old['object'] ?? ''] ?? [];
                $proposedObject = $proposedObjects[$feature['object']];
                if ($old && $matchesGenerated && $wasAutomatic && ! $feature['custom_code']
                    && Arr::only($previousObject, $codeFields) == Arr::only($proposedObject, $codeFields)
                    && $key === ($old['key'] ?? null) && $previousDocument['pattern'] === $spec['pattern']
                    && ! $result['prefix_change'] && $feature['code'] !== $location->code) {
                    // A legacy code changes only during a nomenclature review or deliberate editing of its location.
                    $next = $before;
                    $feature['generated_code'] = $location->code;
                }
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

        if ($retiring->isNotEmpty()) {
            $result['conflicts'][] = ['kind' => 'separate_retirement',
                'message' => 'Retira las ubicaciones publicadas por separado con Eliminar ubicación.'];
        }
        $availableCatalog = $codes;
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
        $this->assertLinkOwnership($site, array_column($spec['links'], 'location_id'));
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
