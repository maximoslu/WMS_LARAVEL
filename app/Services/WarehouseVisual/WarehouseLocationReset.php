<?php

namespace App\Services\WarehouseVisual;

use App\Models\Location;
use App\Models\LocationCodeAlias;
use App\Models\User;
use App\Models\Warehouse;
use App\Models\WarehousePlanRevision;
use App\Services\Locations\LocationRetirement;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class WarehouseLocationReset
{
    public const BACKUP = '__reinicio_ubicaciones';

    public const FROM_PLAN = 'plan';

    public const LATER = 'later';

    public function __construct(
        private readonly WarehouseDesigner $designer,
        private readonly DesignerGeometry $geometry,
        private readonly LocationRetirement $retirement,
        private readonly DesignerLocationCapacity $capacity,
    ) {}

    public static function allows(?User $actor): bool
    {
        return $actor?->canManageWarehouseStructures() ?? false;
    }

    public function preview(User $actor, Warehouse $warehouse, string $mode, int $version): array
    {
        abort_unless(self::allows($actor), 403);

        return DB::transaction(function () use ($actor, $warehouse, $mode, $version): array {
            $site = Warehouse::query()->where('active', true)->lockForUpdate()->findOrFail($warehouse->id);
            $plan = $this->plan($site, $mode, $version);

            return [
                'warehouse' => $site->only(['id', 'name', 'code']),
                'version' => $version,
                'retire' => $plan['locations']->pluck('code')->values(),
                'create' => array_column($plan['new'], 'code'),
                'stock' => $plan['stock']->count(),
                'defaults' => $plan['defaults']->count(),
                'unlocated' => $plan['unlocated'],
                'blockers' => $plan['blockers'],
                'impact' => Arr::except($plan['impact'], 'fingerprint'),
                'token' => Crypt::encryptString(now()->addMinutes(15)->timestamp.':'.$this->digest($actor, $site, $mode, $plan)),
            ];
        }, 3);
    }

    public function execute(User $actor, Warehouse $warehouse, string $mode, int $version, string $token, string $confirmation, bool $confirmStock): array
    {
        abort_unless(self::allows($actor), 403);

        return DB::transaction(function () use ($actor, $warehouse, $mode, $version, $token, $confirmation, $confirmStock): array {
            $site = Warehouse::query()->where('active', true)->lockForUpdate()->findOrFail($warehouse->id);
            $user = User::query()->lockForUpdate()->findOrFail($actor->id);
            abort_unless(self::allows($user), 403);
            $plan = $this->plan($site, $mode, $version);
            abort_unless($confirmation === $site->code, 422, 'El código de confirmación no coincide con esta nave.');
            try {
                $payload = Crypt::decryptString($token);
            } catch (DecryptException) {
                abort(409, 'La previsualización no es válida. Vuelve a revisar.');
            }
            [$expires, $digest] = array_pad(explode(':', $payload, 2), 2, '');
            abort_unless(now()->timestamp <= (int) $expires && hash_equals($this->digest($user, $site, $mode, $plan), $digest),
                409, 'La previsualización caducó o el plano, el catálogo o las operaciones cambiaron. Vuelve a revisar.');
            abort_if($plan['blockers'] !== [], 422, 'Resuelve las operaciones pendientes antes de reiniciar.');

            $lastMovement = (int) DB::table('inventory_movements')->max('id');
            $retired = $this->retirement->retire($user, $plan['locations'], $confirmStock);
            $number = $plan['published'] + 1;
            $backup = $this->record($site, $user, self::BACKUP, $number, [
                'payload' => Crypt::encryptString(json_encode([
                    'format' => 1,
                    'warehouse' => $site->id,
                    'mode' => $mode,
                    'draft' => $plan['previous']['document'],
                    'draft_version' => $version,
                    'published_version' => $plan['published'],
                    'last_movement' => $lastMovement,
                    'retirement_operation' => $retired['correlation_id'],
                    'affected_tasks' => $retired['tasks'],
                    'locations' => $plan['locations']->values()->all(),
                    'stock' => $plan['stock']->values()->all(),
                    'defaults' => $plan['defaults']->values()->all(),
                ], JSON_THROW_ON_ERROR)),
            ]);

            $spec = $plan['document'];
            $links = [];
            $measurements = collect($this->capacity->review($plan['new'], [], $spec['objects']))->keyBy('key');
            foreach ($plan['new'] as $entry) {
                $attributes = Arr::only($entry, ['code', 'name', 'zone', 'aisle', 'rack', 'level', 'position']);
                if ($attributes['aisle'] === '00') {
                    unset($attributes['aisle']);
                }
                $location = $site->locations()->create($attributes + ['active' => true]);
                if ($measurements->has($entry['key'])) {
                    $this->capacity->apply($user, $location, $measurements[$entry['key']]);
                }
                $links[$entry['key']] = $location->id;
            }
            $expected = collect($plan['new'])->mapWithKeys(fn (array $entry) => [$entry['code'] => $links[$entry['key']]])->sortKeys()->all();
            $actual = $site->locations()->orderBy('id')->lockForUpdate()->get(['id', 'code', 'active']);
            abort_unless($actual->every(fn (Location $location) => $location->active)
                && $actual->count() === count($expected) && $actual->pluck('id', 'code')->sortKeys()->all() === $expected,
                409, 'El catálogo no coincide con la previsualización. El reinicio se ha revertido.');

            $spec['links'] = collect($links)->map(fn (int $id, string $key) => ['key' => $key, 'location_id' => $id])->values()->all();
            $published = $plan['geometry'];
            $published['features'] = WarehouseDesigner::catalogFeatures($published['features'], $links);
            if ($mode === self::LATER) {
                $published['features'] = array_values(array_filter($published['features'], fn (array $feature): bool => $feature['type'] !== 'slot'));
            }
            $this->record($site, $user, '', $number, $published + ['catalog_changes' => []]);
            $draft = ['document' => $spec];
            if ($mode === self::FROM_PLAN) {
                $draft['published_version'] = $number;
            }
            $this->record($site, $user, WarehouseDesigner::DRAFT, $version + 1, $draft);

            return ['retired' => $plan['locations']->count(), 'created' => count($links),
                'unlocated' => $plan['stock']->count(), 'backup' => $backup->id, 'published_version' => $number];
        }, 3);
    }

    private function plan(Warehouse $site, string $mode, int $version): array
    {
        $current = $this->designer->open($site, null);
        $pendingPrefix = $current['document']['prefix'] ?? null;
        abort_if($mode === self::FROM_PLAN && $pendingPrefix !== null && $pendingPrefix !== $current['published_prefix'],
            422, 'Aplica primero el prefijo mediante la revisión del diseñador para conservar las ubicaciones existentes.');
        abort_unless($current['latest'] === $version, 409, 'Abre el borrador vigente y repite la revisión.');
        abort_if($mode === self::FROM_PLAN && $version === 0, 409, 'Guarda el plano como borrador antes de reiniciar desde él.');
        $document = $current['document'];
        $published = WarehousePlanRevision::currentPublished($site->id);
        $this->designer->assertLinkOwnership($site, [
            ...array_column($document['links'], 'location_id'),
            ...array_filter(array_column($published?->geometry['features'] ?? [], 'location_id')),
        ]);
        $document['pattern'] = DesignerCodes::STANDARD;
        $document['links'] = [];

        $document = $this->geometry->validate($document);
        $geometry = $this->geometry->project($document, $site->code);
        $new = $mode === self::FROM_PLAN
            ? array_values(array_filter($geometry['features'], fn (array $feature) => $feature['type'] === 'slot'))
            : [];
        $slots = collect($geometry['features'])->where('type', 'slot')->keyBy('key');
        $document['overrides'] = array_values(array_filter($document['overrides'] ?? [], fn (array $entry) => $slots->has($entry['key'])));
        $codes = array_column($new, 'code');
        if ($mode === self::FROM_PLAN) {
            $duplicates = array_keys(array_filter(array_count_values($codes), fn (int $count) => $count > 1));
            if ($codes === [] || $duplicates !== []) {
                throw ValidationException::withMessages(['mode' => $codes === []
                    ? 'El borrador no contiene ubicaciones logísticas.'
                    : 'Corrige los códigos repetidos en el borrador: '.implode(', ', array_slice($duplicates, 0, 10)).'.']);
            }
            $protected = LocationCodeAlias::query()->where('warehouse_id', $site->id)
                ->whereIn('code', $codes)->orderBy('code')->value('code');
            if ($protected !== null) {
                throw ValidationException::withMessages([
                    'mode' => 'El código '.$protected.' está reservado para una etiqueta anterior. Cámbialo antes de reiniciar el catálogo.',
                ]);
            }
        }

        $locations = $site->locations()->orderBy('id')->lockForUpdate()->get();
        $scope = $locations->modelKeys();
        $impact = $this->retirement->impact($locations);
        $stock = DB::table('stock_pallets')->whereIn('location_id', $scope)->orderBy('id')->lockForUpdate()->get();
        $defaults = DB::table('items')->whereIn('default_location_id', $scope)->orderBy('id')->lockForUpdate()->get(['id', 'default_location_id']);
        $blockers = $impact['blockers'];
        if ($locations->isEmpty() && $new === []) {
            $blockers['El catálogo ya está vacío'] = 1;
        }

        return ['previous' => $current, 'published' => $current['published_version'], 'document' => $document,
            'geometry' => $geometry, 'new' => $new, 'locations' => $locations, 'stock' => $stock,
            'defaults' => $defaults, 'unlocated' => $site->unlocatedStockPallets()->count(), 'blockers' => $blockers, 'impact' => $impact];
    }

    private function digest(User $actor, Warehouse $site, string $mode, array $plan): string
    {
        $source = Arr::only($plan['previous'], ['document', 'version']);
        $plan['previous'] = $source;

        return hash('sha256', json_encode([$actor->id, $site->id, $site->code, $mode, $plan], JSON_THROW_ON_ERROR));
    }

    private function record(Warehouse $site, User $actor, string $scenario, int $version, array $geometry): WarehousePlanRevision
    {
        return WarehousePlanRevision::query()->create([
            'warehouse_id' => $site->id, 'created_by' => $actor->id,
            'scenario' => $scenario, 'version' => $version, 'geometry' => $geometry,
        ]);
    }
}
