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

    private const PALLET_COMPOSITION = ['unitsPerPallet' => 20, 'fullPallets' => 2, 'peakUnits' => 7];

    private readonly string $prefix;

    public function __construct(string $cohort, private readonly bool $pallets = false, string $unitSuffix = 'GUIDED-REC')
    {
        if (preg_match('/\ARL[0-9A-F]{8,12}\z/', $cohort) !== 1
            || ! in_array($unitSuffix, ['GUIDED-REC', 'TASK-ASSIGN', 'TASK-ASSIGN-B', 'TASK-REASSIGN', 'TASK-REASSIGN-B'], true)
            || ($pallets && $unitSuffix !== 'GUIDED-REC')) {
            throw new RuntimeException('Cohorte sintética de recepción inválida.');
        }
        $this->prefix = 'MOB-'.$cohort.'-'.($this->pallets ? 'PALLET-REC' : $unitSuffix);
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
            $composition = $this->pallets ? self::PALLET_COMPOSITION : ['unitsPerPallet' => 0, 'fullPallets' => 0, 'peakUnits' => null];
            $item = Item::query()->create([
                'client_id' => $client->id, 'sku' => $this->prefix, 'description' => 'Artículo sintético de recepción',
                'units_per_pallet' => $composition['unitsPerPallet'],
                'merchandise_management_mode' => $this->pallets ? MerchandiseManagementMode::Pallets : MerchandiseManagementMode::Units,
                'active' => true, 'status' => Item::STATUS_ACTIVE, 'default_location_id' => $location->id,
            ]);
            $notice = app(InboundNotices::class)->create($admin, $scope + [
                'lines' => [['item_id' => $item->id, 'expected_units' => $this->declaredUnits()]],
            ]);
            $receipt = GoodsReceipt::query()->create([
                'client_id' => $client->id, 'receipt_number' => $this->prefix, 'status' => GoodsReceipt::STATUS_DRAFT,
                'created_by' => $admin->id, 'received_at' => today()->toDateString(),
                'notify_on_confirmation' => false,
            ]);
            $line = $receipt->lines()->create([
                'item_id' => $item->id, 'sku' => $item->sku, 'description' => $item->description, 'location_id' => $location->id,
                'lot' => $this->prefix, 'quantity_units' => $this->declaredUnits(), 'pallet_count' => $composition['fullPallets'],
                'units_per_pallet' => $composition['unitsPerPallet'], 'pico_units' => $composition['peakUnits'], 'peak_1' => $composition['peakUnits'],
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
                'guidedReceiptDeclaredUnits' => $this->declaredUnits(), 'guidedReceiptAcceptedUnits' => $this->acceptedUnits(),
            ] + ($this->pallets ? ['guidedReceiptComposition' => $composition] : []);
        }, 3);
    }

    public function receipt(): GoodsReceipt
    {
        return GoodsReceipt::query()->where('receipt_number', $this->prefix)
            ->whereHas('client', fn ($query) => $query->where('code', $this->prefix))->sole();
    }

    public function audit(bool $consumerStarted): array
    {
        $receipt = $this->receipt();
        $client = $receipt->client;
        $line = $receipt->lines()->sole();
        $notice = $receipt->inboundNotice()->sole();
        $task = OperationalTask::query()->where('client_id', $client->id)->where('source_type', 'receipt')->where('source_id', $receipt->id)->sole();
        $step = $task->steps()->sole();
        $balance = app(InboundNotices::class)->summary($notice)->sole();
        $movements = InventoryMovement::query()->where('client_id', $client->id)->get();
        $stock = StockPallet::query()->where('client_id', $client->id)->get();
        $confirmations = $task->events()->where('action', 'confirm_step')->get();

        if (! $consumerStarted) {
            $this->requireChecks([
                'inicio.sin_movimientos' => $movements->isEmpty(),
                'inicio.sin_partidas' => $stock->isEmpty(),
                'inicio.sin_confirmacion' => $confirmations->isEmpty(),
                'inicio.sin_stock_aplicado' => ! $receipt->hasStockApplied(),
                'aviso.unidades_esperadas' => $balance['expected_units'] === $this->declaredUnits(),
                'linea.unidades_declaradas' => $line->quantity_units === $this->declaredUnits(),
                'tarea.pendiente' => $task->status === OperationalTask::PENDING,
                'tarea.sin_asignacion' => $task->assignee_id === null,
            ]);

            return [$this->pallets ? 'guidedPalletReceiptFixtureUntouched' : 'guidedReceiptFixtureUntouched' => true];
        }

        $closures = $task->events()->where('action', 'close')->get();
        $this->requireChecks([
            'confirmacion.unica' => $confirmations->count() === 1,
            'movimiento.unico' => $movements->count() === 1,
            'partida.unica' => $stock->count() === 1,
            'cierre.unico' => $closures->count() === 1,
        ]);
        $event = $confirmations->sole();
        $movement = $movements->sole();
        $batch = $stock->sole();
        $proof = $event->result['confirmation'] ?? [];
        $operator = User::query()->where('email', 'almacen@mobile-lab.test')->sole();
        $close = $closures->sole();
        $accepted = $this->acceptedUnits();
        $pending = $this->declaredUnits() - $accepted;
        $checks = [
            'albaran.confirmado' => $receipt->isConfirmed(),
            'albaran.stock_aplicado' => $receipt->hasStockApplied(),
            'tarea.cerrada' => $task->status === OperationalTask::CLOSED,
            'confirmacion.operario' => $event->actor_id === $operator->id,
            'cierre.operario' => $close->actor_id === $operator->id,
            'comprobante.tipo' => ($proof['mobile_guided_receipt'] ?? null) === true,
            'comprobante.unidades' => ($proof['quantity_units'] ?? null) === $accepted,
            'aviso.unidades_esperadas' => $balance['expected_units'] === $this->declaredUnits(),
            'aviso.unidades_registradas' => $balance['received_units'] === $accepted,
            'aviso.unidades_admitidas' => $balance['admitted_units'] === $accepted,
            'aviso.unidades_pendientes' => $balance['pending_units'] === $pending,
        ] + $this->admissionChecks($receipt, $line, $task, $step, $movement, $batch, $event);
        if ($this->pallets) {
            $checks += $this->compositionChecks($line, $batch, $movement, $proof['pallet_receipt'] ?? []);
        }
        $this->requireChecks($checks);
        if ($this->pallets) {
            return [
                'guidedPalletReceiptAdmissions' => 1, 'guidedPalletReceiptMovementId' => (string) $movement->id,
                'guidedPalletReceiptStockId' => (string) $batch->id, 'guidedPalletReceiptLot' => $batch->lot,
                'guidedPalletReceiptComposition' => self::PALLET_COMPOSITION, 'guidedPalletReceiptAdmittedUnits' => $accepted,
                'guidedPalletReceiptPendingUnits' => $pending, 'guidedPalletReceiptTaskClosed' => true,
            ];
        }

        return [
            'guidedReceiptAdmissions' => 1,
            'guidedReceiptMovementId' => (string) $movement->id,
            'guidedReceiptAdmittedUnits' => $accepted,
            'guidedReceiptPendingUnits' => $pending,
            'guidedReceiptTaskClosed' => true,
        ];
    }

    /** @param array<string, bool> $checks */
    private function requireChecks(array $checks): void
    {
        $failed = array_keys(array_filter($checks, static fn (bool $valid): bool => ! $valid));
        if ($failed !== []) {
            throw new MobileGuidedReceiptAuditException($failed);
        }
    }

    /** @return array<string, bool> */
    private function admissionChecks(
        GoodsReceipt $receipt,
        GoodsReceiptLine $line,
        OperationalTask $task,
        OperationalTaskStep $step,
        InventoryMovement $movement,
        StockPallet $batch,
        OperationalTaskEvent $event,
    ): array {
        return [
            'linea.unidades' => $line->quantity_units === $this->acceptedUnits(),
            'partida.unidades' => $batch->quantity_units === $this->acceptedUnits(),
            'partida.articulo' => $batch->item_id === $line->item_id,
            'partida.ubicacion' => $batch->location_id === $line->location_id,
            'partida.lote' => $batch->lot === $line->lot,
            'partida.disponible' => $batch->status === StockPallet::STATUS_AVAILABLE,
            'movimiento.tipo' => $movement->movement_type === InventoryMovement::RECEIPT,
            'movimiento.nave' => (int) $movement->warehouse_id === (int) $task->warehouse_id,
            'movimiento.articulo' => (int) $movement->item_id === (int) $line->item_id,
            'movimiento.unidades' => (int) $movement->units_delta === $this->acceptedUnits(),
            'movimiento.partida' => (int) $movement->stock_pallet_id === $batch->id,
            'movimiento.tipo_origen' => $movement->source_type === $receipt->getMorphClass(),
            'movimiento.albaran' => (int) $movement->source_id === $receipt->id,
            'movimiento.linea' => (int) $movement->source_line_id === $line->id,
            'paso.movimiento' => (int) $step->evidence_id === $movement->id,
            'comprobante.movimiento' => ($event->result['evidence']['id'] ?? null) === $movement->id,
        ];
    }

    /** @return array<string, bool> */
    private function compositionChecks(GoodsReceiptLine $line, StockPallet $batch, InventoryMovement $movement, array $proof): array
    {
        $expected = self::PALLET_COMPOSITION;
        // A JSON object has no key order. Preserve the exact fields and numeric types.
        $composition = $proof['composition'] ?? null;
        $fields = is_array($composition) ? $composition : [];

        return [
            'comprobante.campos_composicion' => count($fields) === count($expected),
            'comprobante.factor' => ($fields['unitsPerPallet'] ?? null) === $expected['unitsPerPallet'],
            'comprobante.pales' => ($fields['fullPallets'] ?? null) === $expected['fullPallets'],
            'comprobante.pico' => ($fields['peakUnits'] ?? null) === $expected['peakUnits'],
            'comprobante.lote' => ($proof['lot'] ?? null) === $line->lot,
            'comprobante.partida' => ($proof['stockId'] ?? null) === (string) $batch->id,
            'movimiento.lote' => $movement->lot === $line->lot,
            'linea.factor' => $line->units_per_pallet === $expected['unitsPerPallet'],
            'partida.factor' => $batch->units_per_pallet === $expected['unitsPerPallet'],
            'movimiento.pales' => (int) $movement->full_pallets_delta === $expected['fullPallets'],
            'partida.pales' => $batch->full_pallets === $expected['fullPallets'],
            'partida.pico' => (int) $batch->peak_1 === $expected['peakUnits'],
            'partida.numero_picos' => $batch->peaks_count === 1,
            'movimiento.pico' => array_values(array_filter($movement->peaks_delta ?? [])) === [$expected['peakUnits']],
            'linea.sin_conteo_capacidad' => $line->physical_pallet_count === null,
            'partida.sin_acreditacion_capacidad' => ! $batch->pallet_count_evidenced,
        ];
    }

    private function declaredUnits(): int
    {
        return $this->pallets ? 47 : self::DECLARED_UNITS;
    }

    private function acceptedUnits(): int
    {
        return $this->pallets ? $this->declaredUnits() : self::ACCEPTED_UNITS;
    }

    public function close(): array
    {
        return DB::transaction(function (): array {
            $client = Client::query()->where('code', $this->prefix)->lockForUpdate()->sole();
            $retired = OperationalTaskScope::query()->where('client_id', $client->id)->where('enabled', true)->update(['enabled' => false]);
            $client->update(['active' => false]);

            return $this->pallets ? ['guidedPalletReceiptScopesRetired' => $retired, 'guidedPalletReceiptClientArchived' => true]
                : ['guidedReceiptScopesRetired' => $retired, 'guidedReceiptClientArchived' => true];
        }, 3);
    }
}
