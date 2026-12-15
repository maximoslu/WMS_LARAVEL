<?php

namespace App\Services\Stock;

use App\Enums\MerchandiseManagementMode;
use App\Models\AuditLog;
use App\Models\Client;
use App\Models\Role;
use App\Models\StockPallet;
use App\Models\User;
use App\Services\Audit\AuditLogService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

final class ConvertCiAutoUnits
{
    public function __construct(
        private readonly CiAutoUnitConversionPlan $plans,
        private readonly AuditLogService $audit,
    ) {}

    public function execute(
        int $clientId,
        string $code,
        string $expectedFingerprint,
        ?User $actor,
        ?string $forgeReference = null,
        bool $includeDeficits = false,
    ): array {
        if ($actor
            ? (! $actor->active || ! $actor->canAccessRole(Role::ADMINISTRACION))
            : (PHP_SAPI !== 'cli' || blank($forgeReference))) {
            throw new RuntimeException('Identifica un usuario de Administración o la ejecución autorizada desde Forge.');
        }

        if (app()->isProduction()) {
            if ($clientId !== 4 || $code !== 'TIAUTO') {
                throw new RuntimeException('La conversión productiva está limitada a TI AUTOMOTIVE, código TIAUTO, ID 4.');
            }

            if (! app()->isDownForMaintenance()) {
                throw new RuntimeException('Cierra temporalmente la operativa y la cola antes de convertir el stock.');
            }
        }

        return DB::transaction(function () use ($clientId, $code, $expectedFingerprint, $actor, $forgeReference, $includeDeficits): array {
            $client = Client::query()->lockForUpdate()->findOrFail($clientId);
            if ($client->code !== $code || ! $client->active) {
                throw new RuntimeException('El identificador y el código deben corresponder al mismo cliente activo.');
            }

            if (filled($client->unit_managed_sku_prefix) && $client->unit_managed_sku_prefix !== CiAutoUnitConversionPlan::PREFIX) {
                throw new RuntimeException('Este cliente ya tiene otro prefijo configurado. Revisa las excepciones antes de convertir.');
            }

            $previous = AuditLog::query()
                ->where('client_id', $clientId)
                ->where('event', 'ciauto_units_converted')
                ->where('metadata->plan_fingerprint', $expectedFingerprint)
                ->first();

            if ($previous) {
                return $previous->metadata + ['replayed' => true];
            }

            $items = $client->items()->whereRaw('UPPER(SUBSTR(sku, 1, 1)) = ?', [CiAutoUnitConversionPlan::PREFIX])
                ->orderBy('id')->lockForUpdate()->get();
            $batches = StockPallet::query()->where('client_id', $clientId)->whereIn('item_id', $items->modelKeys())
                ->where('active', true)->orderBy('id')->lockForUpdate()->get();

            $plan = $this->plans->inspect($clientId, $code, $includeDeficits);
            if (! hash_equals($plan['fingerprint'], $expectedFingerprint)) {
                throw new RuntimeException('El stock o las operaciones han cambiado desde la simulación. Genera un diagnóstico nuevo.');
            }

            if ($items->isEmpty()) {
                throw new RuntimeException('La simulación no contiene referencias P.');
            }

            $excluded = collect($plan['batches'])->whereNotNull('blocked_reason')->pluck('item_id')->unique();
            if ($includeDeficits && $excluded->isNotEmpty()) {
                throw new RuntimeException('Hay partidas con incidencias distintas del saldo negativo. Revisa la simulación.');
            }

            $eligible = $items->whereNotIn('id', $excluded->all());
            if ($eligible->isEmpty()) {
                throw new RuntimeException('Las referencias P requieren conciliación antes de la conversión.');
            }

            $before = [
                'client' => $client->only(['id', 'code', 'unit_managed_sku_prefix', 'merchandise_management_mode', 'allow_unit_stock_deficit']),
                'items' => $items->map(fn ($item) => $item->only(['id', 'sku', 'merchandise_management_mode']))->all(),
                'batches' => $batches->map(fn (StockPallet $batch) => $batch->getRawOriginal())->all(),
                'plan' => $plan,
            ];
            $copy = json_encode($before, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
            $backupPath = "ciauto-conversions/{$clientId}/{$expectedFingerprint}.json";
            $storage = Storage::disk('local');
            if ((! $storage->exists($backupPath) && ! $storage->put($backupPath, $copy))
                || ! hash_equals(hash('sha256', $copy), hash('sha256', (string) $storage->get($backupPath)))) {
                throw new RuntimeException('La copia privada del estado afectado no se pudo verificar.');
            }

            foreach ($items as $item) {
                $nextMode = $excluded->contains($item->id)
                    ? $item->effectiveMerchandiseManagementMode()
                    : MerchandiseManagementMode::Units;

                if ($item->merchandise_management_mode !== $nextMode) {
                    $item->update(['merchandise_management_mode' => $nextMode]);
                }
            }

            $oldPrefix = $client->unit_managed_sku_prefix;
            $oldDeficitPermission = $client->allowsUnitStockDeficit();
            $client->forceFill(['unit_managed_sku_prefix' => CiAutoUnitConversionPlan::PREFIX]);
            if ($includeDeficits) {
                $client->allow_unit_stock_deficit = true;
            }
            $client->save();
            $affected = $batches->whereIn('item_id', $eligible->modelKeys())->whereNull('unit_management_converted_at');
            $rows = StockPallet::query()->where('client_id', $clientId)->whereIn('id', $affected->modelKeys());
            $rows->toBase()->update(['unit_management_converted_at' => now()]);

            $after = StockPallet::query()->where('client_id', $clientId)->whereKey($batches->modelKeys())->orderBy('id')->get();
            $measure = fn (StockPallet $batch): array => array_diff_key($batch->getRawOriginal(), ['unit_management_converted_at' => true]);
            if ($after->map($measure)->all() !== $batches->map($measure)->all()) {
                throw new RuntimeException('La conciliación de existencias y ocupación posterior no coincide.');
            }

            $result = [
                'plan_fingerprint' => $expectedFingerprint,
                'forge_reference' => $forgeReference,
                'backup_path' => $backupPath,
                'backup_sha256' => hash('sha256', $copy),
                'eligible_items' => $eligible->count(),
                'converted_batches' => $affected->count(),
                'converted_items' => $affected->pluck('item_id')->unique()->count(),
                'negative_batches' => $affected->where('quantity_units', '<', 0)->count(),
                'negative_units' => $affected->where('quantity_units', '<', 0)->sum('quantity_units'),
                'excluded_item_ids' => $excluded->values()->all(),
                'units_before' => $affected->sum('quantity_units'),
                'units_after' => $affected->sum('quantity_units'),
                'warehouse_pallets' => $affected->sum('warehouse_pallets'),
            ];
            $this->audit->record(
                event: 'ciauto_units_converted',
                module: 'stock',
                description: 'Conversión de las referencias P a gestión por unidades.',
                auditable: $client,
                user: $actor,
                clientId: $clientId,
                oldValues: ['unit_managed_sku_prefix' => $oldPrefix, 'allow_unit_stock_deficit' => $oldDeficitPermission],
                newValues: ['unit_managed_sku_prefix' => $client->unit_managed_sku_prefix, 'allow_unit_stock_deficit' => $client->allowsUnitStockDeficit()],
                metadata: $result,
                source: $forgeReference === null ? 'console' : 'forge',
            );

            return $result + ['replayed' => false];
        }, 3);
    }
}
