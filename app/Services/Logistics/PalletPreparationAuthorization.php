<?php

namespace App\Services\Logistics;

use App\Models\Client;
use App\Models\GoodsDispatch;
use App\Models\GoodsDispatchLine;
use App\Models\LogisticUnit;
use App\Models\MerchandiseRequest;
use App\Models\MerchandiseRequestLine;
use App\Models\Role;
use App\Models\StockPallet;
use App\Models\StockReservation;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Audit\AuditLogService;
use App\Services\OperationalTasks\TaskAccess;
use App\Services\Stock\GuidedPicking;
use App\Services\Stock\StockReservations;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class PalletPreparationAuthorization
{
    public function __construct(
        private readonly ClientLogisticsProfile $profiles,
        private readonly PreparationQuantity $quantities,
        private readonly StockReservations $reservations,
        private readonly TaskAccess $access,
        private readonly AuditLogService $audit,
    ) {}

    /** @param list<string> $codes */
    public function authorize(User $actor, MerchandiseRequest $order, int $lineId, int $warehouseId, array $codes, string $reason, string $operationKey, ?int $manualUnits = null): array
    {
        $actor = $this->access->actor($actor);
        abort_unless($actor->canAccessRole(Role::ADMINISTRACION) && $this->access->allows($actor, $order->client_id, $warehouseId), 403);
        $codes = array_map(fn (string $code): string => mb_strtoupper(trim($code)), $codes);
        sort($codes);
        $reason = trim($reason);
        $operationKey = strtolower($operationKey);
        if (! Str::isUuid($operationKey) || $reason === '' || mb_strlen($reason) > 500
            || $codes === [] || count($codes) > 100 || count($codes) !== count(array_unique($codes))) {
            $this->invalid('Identifica palés distintos y registra un motivo de autorización.');
        }
        $fingerprint = hash('sha256', json_encode([$actor->id, $warehouseId, $codes, $reason, $manualUnits], JSON_THROW_ON_ERROR));

        return DB::transaction(function () use ($actor, $order, $lineId, $warehouseId, $codes, $reason, $operationKey, $manualUnits, $fingerprint): array {
            $order = MerchandiseRequest::query()->lockForUpdate()->findOrFail($order->id);
            abort_unless($this->access->allows($actor, $order->client_id, $warehouseId, lock: true), 403);
            $line = $order->lines()->with('item')->lockForUpdate()->findOrFail($lineId);
            if ($snapshot = $line->logistics_authorization) {
                abort_unless($snapshot['operation_key'] === $operationKey && $snapshot['fingerprint'] === $fingerprint, 409);

                return $snapshot;
            }

            abort_unless($order->status === MerchandiseRequest::STATUS_PENDING && ! GuidedPicking::activeForOrder($order->id)
                && ! GoodsDispatch::query()->where('merchandise_request_id', $order->id)->where('status', '!=', GoodsDispatch::STATUS_CANCELLED)->exists()
                && ! StockReservation::query()->where('merchandise_request_line_id', $line->id)->active()->exists(), 409,
                'La autorización exige un pedido pendiente, sin cargas ni reservas anteriores en esta línea.');

            $client = Client::query()->sharedLock()->findOrFail($order->client_id);
            $warehouse = Warehouse::query()->findOrFail($warehouseId);
            abort_unless($line->item, 404);
            $profile = $this->profiles->resolve($client, $line->item, $warehouse);
            $this->invalidIf($client->allowsUnitStockDeficit() || $client->stock_reservations_enabled_at === null,
                'La preparación de palés autorizados necesita reservas activas.');
            $eligible = LogisticUnit::query()->where('client_id', $client->id)->inStock()->where('kind', 'pallet')->whereIn('code', $codes);
            $batchIds = (clone $eligible)->pluck('stock_pallet_id')->filter()->unique()->values();
            $batches = StockPallet::query()->whereKey($batchIds)->with('location')->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $units = $eligible->whereIn('stock_pallet_id', $batchIds)->orderBy('stock_pallet_id')->orderBy('id')->lockForUpdate()->get();
            $this->invalidIf($units->count() !== count($codes), 'Selecciona matrículas vigentes de palés completos.');
            foreach ($units as $unit) {
                $batch = $batches->get($unit->stock_pallet_id);
                $pieces = $unit->contents['pieces'];
                $this->invalidIf(! $batch || ! $batch->active || $batch->item_id !== $line->item_id
                    || $batch->serial_tracked || $batch->location?->warehouse_id !== $warehouseId || ! $batch->location?->active
                    || count($pieces) !== 1 || (int) $pieces[0]['slot'] !== 0 || $unit->quantity() !== (int) $batch->units_per_pallet,
                    'Selecciona palés completos de este artículo y nave. Los palés con series requieren su circuito de trazabilidad.');
                $batch->assertOutsideReceiptQuarantine('pallet_codes');
            }
            $plan = $this->quantities->physicalPallets(
                $profile, $line->requiredUnits() ?? $line->requestedUnitsTotal(), $units->map->quantity()->all(), $manualUnits,
            );
            $snapshot = $plan + [
                'profile' => $profile, 'operation_key' => $operationKey, 'fingerprint' => $fingerprint,
                'reason' => $reason, 'actor_id' => $actor->id, 'authorized_at' => now()->toISOString(),
                'pallets' => $units->map(fn (LogisticUnit $unit): array => [
                    'code' => $unit->code, 'stock_pallet_id' => $unit->stock_pallet_id, 'quantity_units' => $unit->quantity(),
                ])->all(),
            ];
            $line->forceFill(['logistics_authorization' => $snapshot])->save();

            foreach ($units as $unit) {
                $this->reservations->revise($order, $line->id, $unit->stock_pallet_id, $unit->quantity(), (string) Str::uuid(), $actor,
                    logisticUnitId: $unit->id, reason: $reason);
            }

            $this->audit->record(event: 'logistics_preparation_authorized', module: 'orders',
                description: 'Autorización comercial de preparación por palés.', auditable: $order, subject: $line,
                user: $actor, clientId: $client->id, newValues: $snapshot);

            return $line->fresh()->logistics_authorization;
        }, attempts: 5);
    }

    public function dispatchedUnits(MerchandiseRequestLine $line): int
    {
        return GoodsDispatchLine::query()->where('source_request_line_id', $line->id)
            ->whereHas('dispatch', fn ($query) => $query->whereNotNull('stock_applied_at')->whereIn('status', [GoodsDispatch::STATUS_SENT, GoodsDispatch::STATUS_COMPLETED]))
            ->with('allocations')->get()->sum(fn (GoodsDispatchLine $row): int => $row->loadedUnitsTotal());
    }

    private function invalidIf(bool $invalid, string $message): void
    {
        if ($invalid) {
            $this->invalid($message);
        }
    }

    private function invalid(string $message): never
    {
        throw ValidationException::withMessages(['pallet_codes' => $message]);
    }
}
