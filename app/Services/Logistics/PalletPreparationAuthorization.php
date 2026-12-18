<?php

namespace App\Services\Logistics;

use App\Models\Client;
use App\Models\GoodsDispatch;
use App\Models\GoodsDispatchLine;
use App\Models\LogisticUnit;
use App\Models\MerchandiseRequest;
use App\Models\MerchandiseRequestLine;
use App\Models\Role;
use App\Models\StockReservation;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Audit\AuditLogService;
use App\Services\OperationalTasks\TaskAccess;
use App\Services\Stock\StockReservations;
use App\Support\WmsLineType;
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

            abort_unless($order->status === MerchandiseRequest::STATUS_PENDING
                && ! GoodsDispatch::query()->where('merchandise_request_id', $order->id)->where('status', '!=', GoodsDispatch::STATUS_CANCELLED)->exists()
                && ! StockReservation::query()->where('merchandise_request_line_id', $line->id)->active()->exists(), 409,
                'La autorización exige un pedido pendiente, sin cargas ni reservas anteriores en esta línea.');

            $client = Client::query()->sharedLock()->findOrFail($order->client_id);
            $warehouse = Warehouse::query()->findOrFail($warehouseId);
            abort_unless($line->item, 404);
            $profile = $this->profiles->resolve($client, $line->item, $warehouse);
            $plan = $this->quantities->plan($profile, $line->requiredUnits() ?? $line->requestedUnitsTotal(), $manualUnits);
            if ($plan['whole_pallets'] !== count($codes)) {
                $this->invalid('La regla del cliente y la cantidad autorizada deben coincidir con los palés seleccionados.');
            }

            $units = LogisticUnit::query()->where('client_id', $client->id)->inStock()->where('kind', 'pallet')
                ->whereIn('code', $codes)->with('stockPallet.location')->orderBy('stock_pallet_id')->orderBy('id')->get();
            $factor = $profile['merchandise']['units_per_pallet'];
            if ($units->count() !== count($codes) || $units->contains(fn (LogisticUnit $unit): bool => $unit->quantity() !== $factor
                || ! $unit->stockPallet || $unit->stockPallet->serial_tracked
                || (int) $unit->stockPallet->location?->warehouse_id !== $warehouseId)) {
                $this->invalid('Selecciona palés completos, homogéneos y sin series en la nave autorizada.');
            }

            $snapshot = $plan + [
                'profile' => $profile, 'operation_key' => $operationKey, 'fingerprint' => $fingerprint,
                'reason' => $reason, 'actor_id' => $actor->id, 'authorized_at' => now()->toISOString(),
                'pallets' => $units->map(fn (LogisticUnit $unit): array => [
                    'code' => $unit->code, 'stock_pallet_id' => $unit->stock_pallet_id,
                ])->all(),
            ];
            $line->forceFill([
                'line_type' => WmsLineType::PALLET, 'requested_pallets' => $plan['whole_pallets'],
                'requested_peaks' => 0, 'units_per_pallet' => $factor, 'requested_units' => $plan['authorized_units'],
                'required_units' => $plan['authorized_units'], 'logistics_authorization' => $snapshot,
            ])->save();

            foreach ($units as $unit) {
                $this->reservations->revise($order, $line->id, $unit->stock_pallet_id, $factor, (string) Str::uuid(), $actor,
                    logisticUnitId: $unit->id, reason: $reason);
            }

            $this->audit->record(event: 'logistics_preparation_authorized', module: 'orders',
                description: 'Autorización comercial de preparación por palés.', auditable: $order, subject: $line,
                user: $actor, clientId: $client->id, newValues: $snapshot);

            return $snapshot;
        }, attempts: 5);
    }

    public function dispatchedUnits(MerchandiseRequestLine $line): int
    {
        return GoodsDispatchLine::query()->where('source_request_line_id', $line->id)
            ->whereHas('dispatch', fn ($query) => $query->whereNotNull('stock_applied_at')->whereIn('status', [GoodsDispatch::STATUS_SENT, GoodsDispatch::STATUS_COMPLETED]))
            ->with('allocations')->get()->sum(fn (GoodsDispatchLine $row): int => $row->loadedUnitsTotal());
    }

    private function invalid(string $message): never
    {
        throw ValidationException::withMessages(['pallet_codes' => $message]);
    }
}
