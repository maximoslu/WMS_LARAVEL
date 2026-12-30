<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Enums\MerchandiseManagementMode;
use App\Models\Client;
use App\Models\GoodsReceipt;
use App\Models\GoodsReceiptLine;
use App\Models\InventoryMovement;
use App\Models\Item;
use App\Models\Location;
use App\Models\OperationalTask;
use App\Models\OperationalTaskEvent;
use App\Models\OperationalTaskScope;
use App\Models\OperationalTaskStep;
use App\Models\StockPallet;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\GoodsReceipts\InboundNotices;
use App\Services\OperationalTasks\TaskCommands;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

final class MobileGuidedReceiptFixture
{
    private const DECLARED_UNITS = 9;

    private const ACCEPTED_UNITS = 6;

    private readonly string $prefix;

    public function __construct(string $cohort)
    {
        if (preg_match('/\ARL[0-9A-F]{8,12}\z/', $cohort) !== 1) {
            throw new RuntimeException('Cohorte sintética de recepción inválida.');
        }
        $this->prefix = 'MOB-'.$cohort.'-GUIDED-REC';
    }

    public function seed(): array
    {
        return DB::transaction(function (): array {
            if (Client::query()->where('code', $this->prefix)->exists()) {
                throw new RuntimeException('Usa una cohorte nueva para el ensayo de recepción guiada.');
            }
            $client = new Client;
            $client->forceFill(['name' => 'Cliente sintético de recepción guiada', 'code' => $this->prefix, 'active' => true])->save();
            $warehouse = Warehouse::query()->create([
                'client_id' => $client->id, 'name' => 'Nave de recepción '.$this->prefix, 'code' => $this->prefix, 'active' => true,
            ]);
            $location = Location::query()->create([
                'warehouse_id' => $warehouse->id, 'code' => $this->prefix.'-A', 'name' => 'Recepción sintética', 'active' => true,
            ]);
            $scope = ['client_id' => $client->id, 'warehouse_id' => $warehouse->id];
            $admin = User::query()->where('email', 'administracion@mobile-lab.test')->where('active', true)->sole();
            foreach ([$admin, User::query()->where('email', 'almacen@mobile-lab.test')->where('active', true)->sole()] as $user) {
                OperationalTaskScope::query()->create($scope + ['user_id' => $user->id, 'enabled' => true]);
            }
            $item = Item::query()->create([
                'client_id' => $client->id, 'sku' => $this->prefix, 'description' => 'Artículo sintético de recepción',
                'units_per_pallet' => 0, 'merchandise_management_mode' => MerchandiseManagementMode::Units,
                'active' => true, 'status' => Item::STATUS_ACTIVE, 'default_location_id' => $location->id,
            ]);
            $notice = app(InboundNotices::class)->create($admin, $scope + [
                'lines' => [['item_id' => $item->id, 'expected_units' => self::DECLARED_UNITS]],
            ]);
            $receipt = GoodsReceipt::query()->create([
                'client_id' => $client->id, 'receipt_number' => $this->prefix, 'status' => GoodsReceipt::STATUS_DRAFT,
                'created_by' => $admin->id, 'received_at' => today()->toDateString(),
                'notify_on_confirmation' => false,
            ]);
            $line = $receipt->lines()->create([
                'item_id' => $item->id, 'sku' => $item->sku, 'description' => $item->description, 'location_id' => $location->id,
                'lot' => $this->prefix, 'quantity_units' => self::DECLARED_UNITS, 'pallet_count' => 0, 'units_per_pallet' => 0,
            ]);
            app(InboundNotices::class)->link($admin, $notice, $receipt);
            $task = app(TaskCommands::class)->create($admin, $scope + [
                'operation_key' => (string) Str::uuid(), 'source_type' => 'receipt', 'source_id' => $receipt->id,
                'kind' => 'recepcion', 'occurrence' => 'mobile-guided', 'priority' => 'normal', 'steps' => [
                    ['instruction' => 'Comprueba la mercancía y recibe el albarán', 'kind' => 'physical', 'required' => true, 'source_ref' => $line->id],
                ],
            ]);

            return [
                'guidedReceiptTaskId' => (string) $task['task_id'], 'guidedReceiptId' => (string) $receipt->id,
                'guidedReceiptRecordId' => 'entrada-'.$receipt->id,
                'guidedReceiptClientId' => (string) $client->id, 'guidedReceiptWarehouseId' => (string) $warehouse->id,
                'guidedReceiptReference' => $receipt->receipt_number, 'guidedReceiptNotice' => $notice->referenceCode(),
                'guidedReceiptArticle' => $item->sku, 'guidedReceiptLocation' => $location->code, 'guidedReceiptLot' => $line->lot,
                'guidedReceiptDeclaredUnits' => self::DECLARED_UNITS, 'guidedReceiptAcceptedUnits' => self::ACCEPTED_UNITS,
            ];
        }, 3);
    }

    public function audit(bool $consumerStarted): array
    {
        $client = Client::query()->where('code', $this->prefix)->sole();
        $receipt = GoodsReceipt::query()->where('client_id', $client->id)->where('receipt_number', $this->prefix)->sole();
        $line = $receipt->lines()->sole();
        $notice = $receipt->inboundNotice()->sole();
        $task = OperationalTask::query()->where('client_id', $client->id)->where('source_type', 'receipt')->where('source_id', $receipt->id)->sole();
        $step = $task->steps()->sole();
        $balance = app(InboundNotices::class)->summary($notice)->sole();
        $movements = InventoryMovement::query()->where('client_id', $client->id)->get();
        $stock = StockPallet::query()->where('client_id', $client->id)->get();
        $confirmations = $task->events()->where('action', 'confirm_step')->get();

        if (! $consumerStarted) {
            if ($movements->isNotEmpty() || $stock->isNotEmpty() || $confirmations->isNotEmpty() || $receipt->hasStockApplied()
                || $balance['expected_units'] !== self::DECLARED_UNITS || $line->quantity_units !== self::DECLARED_UNITS
                || $task->status !== OperationalTask::PENDING || $task->assignee_id !== null) {
                throw new RuntimeException('Cambió la cohorte de recepción antes de iniciar el consumidor.');
            }

            return ['guidedReceiptFixtureUntouched' => true];
        }

        $event = $confirmations->sole();
        $movement = $movements->sole();
        $batch = $stock->sole();
        $proof = $event->result['confirmation'];
        $operator = User::query()->where('email', 'almacen@mobile-lab.test')->sole();
        $close = $task->events()->where('action', 'close')->sole();
        $pending = self::DECLARED_UNITS - self::ACCEPTED_UNITS;
        if (! $receipt->isConfirmed() || ! $receipt->hasStockApplied() || $task->status !== OperationalTask::CLOSED
            || $event->actor_id !== $operator->id || $close->actor_id !== $operator->id
            || ! $this->matchesAdmission($receipt, $line, $task, $step, $movement, $batch, $event)
            || ($proof['mobile_guided_receipt'] ?? null) !== true || ($proof['quantity_units'] ?? null) !== self::ACCEPTED_UNITS
            || $balance['expected_units'] !== self::DECLARED_UNITS || $balance['received_units'] !== self::ACCEPTED_UNITS
            || $balance['admitted_units'] !== self::ACCEPTED_UNITS || $balance['pending_units'] !== $pending) {
            throw new RuntimeException('La admisión parcial no concilia con el aviso, el movimiento o el único comprobante esperado.');
        }

        return [
            'guidedReceiptAdmissions' => 1,
            'guidedReceiptMovementId' => (string) $movement->id,
            'guidedReceiptAdmittedUnits' => self::ACCEPTED_UNITS,
            'guidedReceiptPendingUnits' => $pending,
            'guidedReceiptTaskClosed' => true,
        ];
    }

    private function matchesAdmission(
        GoodsReceipt $receipt,
        GoodsReceiptLine $line,
        OperationalTask $task,
        OperationalTaskStep $step,
        InventoryMovement $movement,
        StockPallet $batch,
        OperationalTaskEvent $event,
    ): bool {
        return $line->quantity_units === self::ACCEPTED_UNITS && $batch->quantity_units === self::ACCEPTED_UNITS
            && $batch->item_id === $line->item_id && $batch->location_id === $line->location_id && $batch->lot === $line->lot
            && $batch->status === StockPallet::STATUS_AVAILABLE && $movement->movement_type === InventoryMovement::RECEIPT
            && (int) $movement->warehouse_id === (int) $task->warehouse_id && (int) $movement->item_id === (int) $line->item_id
            && (int) $movement->units_delta === self::ACCEPTED_UNITS && (int) $movement->stock_pallet_id === $batch->id
            && $movement->source_type === $receipt->getMorphClass() && (int) $movement->source_id === $receipt->id
            && (int) $movement->source_line_id === $line->id && (int) $step->evidence_id === $movement->id
            && ($event->result['evidence']['id'] ?? null) === $movement->id;
    }

    public function close(): array
    {
        return DB::transaction(function (): array {
            $client = Client::query()->where('code', $this->prefix)->lockForUpdate()->sole();
            $retired = OperationalTaskScope::query()->where('client_id', $client->id)->where('enabled', true)->update(['enabled' => false]);
            $client->update(['active' => false]);

            return ['guidedReceiptScopesRetired' => $retired, 'guidedReceiptClientArchived' => true];
        }, 3);
    }
}
