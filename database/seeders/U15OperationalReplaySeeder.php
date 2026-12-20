<?php

namespace Database\Seeders;

use App\Models\Client;
use App\Models\GoodsDispatch;
use App\Models\InventoryMovement;
use App\Models\MerchandiseRequest;
use App\Models\ReturnCase;
use App\Models\StockPallet;
use App\Models\User;
use App\Services\GoodsDispatches\GoodsDispatchWorkflowService;
use App\Services\Inventory\InventoryMovementService;
use App\Services\Returns\ClientReturns;
use App\Services\Returns\ReturnWorkflow;
use App\Services\Stock\BlindStockCount;
use App\Services\Stock\StockAvailability;
use App\Services\Stock\StockReservations;
use Illuminate\Database\Seeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

final class U15OperationalReplaySeeder extends Seeder
{
    public function run(): void
    {
        U15OperationalLabSeeder::requireLaboratory();

        DB::transaction(function (): void {
            $client = Client::query()->where('code', 'U15-NIMBO')->sole();
            $admin = User::query()->where('email', 'admin-u15@example.test')->sole();
            $morning = User::query()->where('email', 'manana-u15@example.test')->sole();
            $afternoon = User::query()->where('email', 'tarde-u15@example.test')->sole();
            $order = MerchandiseRequest::query()->where('client_id', $client->id)
                ->where('delivery_reference', 'LAB-U15-PED-NIMBO')->sole();
            if ($order->status !== MerchandiseRequest::STATUS_PENDING || ReturnCase::query()->exists()) {
                throw new RuntimeException('Este recorrido solo se ejecuta una vez sobre la carga inicial U15.');
            }
            $line = $order->lines()->sole();
            $batch = StockPallet::query()->where('item_id', $line->item_id)->where('lot', $line->lot)->sole();
            $movement = $this->dispatch($order, $batch, $morning);
            $this->returnGoods($order->requestedBy, $admin, $morning, $batch, $movement);
            $this->count($admin, $morning, $afternoon, $batch);
            $this->holdForNextShift($order->requestedBy, $admin, $batch);
            $blocked = StockPallet::query()->where('item_id', $batch->item_id)->where('lot', 'LAB-NIMBO-4')->sole();
            $ledger = app(InventoryMovementService::class);
            $before = $ledger->snapshot($blocked);
            $blocked->update(['status' => StockPallet::STATUS_BLOCKED, 'blocked_reason' => 'Ficticio · embalaje pendiente de revisión']);
            $ledger->record($before, $ledger->snapshot($blocked), InventoryMovement::BLOCK, Str::uuid()->toString(),
                Str::uuid()->toString(), user: $admin, sourceLabel: 'u15_lab_block');
            $this->verify((int) StockPallet::query()->where('client_id', $client->id)->sum('quantity_units') === 141, 'saldo final NIMBO');
        });
    }

    private function dispatch(MerchandiseRequest $order, StockPallet $batch, User $operator): InventoryMovement
    {
        $requestLine = $order->lines()->sole();
        $dispatch = GoodsDispatch::factory()->for($order->client)->create([
            'merchandise_request_id' => $order->id, 'status' => GoodsDispatch::STATUS_PREPARING,
            'created_by' => $operator->id, 'type' => GoodsDispatch::TYPE_REQUEST,
            'notes' => 'Salida tradicional ficticia U15',
        ]);
        $outgoing = $dispatch->lines()->create([
            'source_request_line_id' => $requestLine->id, 'item_id' => $requestLine->item_id,
            'sku' => $requestLine->item->sku, 'description' => $requestLine->item->description, 'line_type' => 'unit',
            'lot' => $batch->lot, 'units_per_pallet' => 0, 'pallets' => 0, 'requested_units' => 24, 'requested_pallets' => 0,
        ]);
        $workflow = app(GoodsDispatchWorkflowService::class);
        $workflow->confirmLoading($dispatch, [[
            'line_id' => $outgoing->id, 'automatic_unit_allocation' => true, 'loaded_pallets' => 0,
            'loaded_partial_units' => 24,
        ]], $operator);
        $this->verify($batch->fresh()->quantity_units === 100, 'preparación conserva saldo físico');
        $workflow->changeStatus($dispatch->fresh(), GoodsDispatch::STATUS_SENT, $operator);
        $workflow->changeStatus($dispatch->fresh(), GoodsDispatch::STATUS_SENT, $operator);
        $movement = InventoryMovement::query()->where('source_id', $dispatch->id)
            ->where('movement_type', InventoryMovement::DISPATCH)->sole();
        $this->verify($batch->fresh()->quantity_units === 76 && (int) $movement->units_delta === -24, 'expedición única de 24');

        return $movement;
    }

    private function returnGoods(User $portal, User $admin, User $operator, StockPallet $batch, InventoryMovement $movement): void
    {
        $portalWorkflow = app(ClientReturns::class);
        $opening = Str::uuid()->toString();
        $items = [['movement_id' => $movement->id, 'quantity' => 7]];
        $request = $portalWorkflow->request($portal, $movement->source_id, $items, 'Retorno ficticio de laboratorio', $opening);
        $repeat = $portalWorkflow->request($portal, $movement->source_id, $items, 'Retorno ficticio de laboratorio', $opening);
        $this->verify($request['public_id'] === $repeat['public_id'], 'idempotencia de solicitud');
        $case = ReturnCase::query()->where('public_id', $request['public_id'])->sole();
        $workflow = app(ReturnWorkflow::class);
        $apply = static function (User $actor, string $step, array $fields = [], ?UploadedFile $file = null) use ($workflow, $case): void {
            $workflow->execute($actor, $case, $step, $fields + ['operation_key' => Str::uuid()->toString(), 'reason' => 'Ensayo U15'], $file);
        };
        $line = $case->lines()->sole();
        $apply($admin, 'authorize');
        $apply($operator, 'arrive');
        $apply($operator, 'receive', ['line_id' => $line->id, 'received' => 6]);
        $apply($operator, 'split', ['line_id' => $line->id, 'expected' => 3, 'received' => 2]);
        $held = $case->lines()->whereKeyNot($line->id)->sole();
        $observation = ['lot' => $batch->lot, 'expiry_date' => $batch->shelf_life['expiry']];
        $apply($operator, 'inspect', $observation + ['line_id' => $line->id, 'classification' => 'conforming']);
        $apply($operator, 'inspect', $observation + ['line_id' => $held->id, 'classification' => 'damaged', 'reason' => 'Rotura ficticia'], $this->evidence());
        $this->verify((int) StockPallet::query()->where('client_id', $batch->client_id)->sum('quantity_units') === 138, 'inspección sin entrada de stock');

        $locations = $batch->location->warehouse->locations()->whereIn('code', ['B-03-01', 'B-06-01'])->pluck('id', 'code');
        $apply($admin, 'decide', ['line_id' => $line->id, 'outcome' => 'accept', 'location_id' => $locations['B-03-01']]);
        $hold = ['line_id' => $held->id, 'outcome' => 'hold', 'location_id' => $locations['B-06-01'], 'operation_key' => Str::uuid()->toString()];
        $apply($admin, 'decide', $hold);
        $apply($admin, 'decide', $hold);
        $apply($admin, 'close');
        $retained = StockPallet::query()->where('location_id', $locations['B-06-01'])->sole();
        $this->verify($case->fresh()->state === 'closed' && $held->fresh()->state === 'held'
            && $retained->quantity_units === 2 && app(StockAvailability::class)->eligibleUnits($retained) === 0,
            'cierre con retención activa sin doble contabilización');
    }

    private function evidence(): UploadedFile
    {
        return UploadedFile::fake()->createWithContent('inspeccion-ficticia.pdf', "%PDF-1.4\n% Evidencia sintética U15, sin valor de inspección física\n%%EOF\n");
    }

    private function count(User $admin, User $morning, User $afternoon, StockPallet $batch): void
    {
        $counts = app(BlindStockCount::class);
        $session = $counts->start($admin, [
            'client_id' => $batch->client_id, 'warehouse_id' => $batch->location->warehouse_id, 'zone' => $batch->location->zone,
            'counter_id' => $morning->id, 'recounter_id' => $afternoon->id,
        ]);
        $this->verify($session !== null, 'sesión de recuento en Reserva');
        foreach ($session->countLines()->get() as $line) {
            $different = $line->stock_pallet_id === $batch->id;
            $scan = [
                'version' => $line->version, 'physical' => $different ? 73 : $line->expected_units,
                'location' => $line->identity['location_code'], 'lot' => $line->identity['lot'], 'item' => $line->identity['sku'],
            ];
            $counts->read($morning, $session, $line, $scan + ['round' => 1]);
            if ($different) {
                $counts->read($afternoon, $session, $line, $scan + ['round' => 2]);
                $this->verify($batch->fresh()->quantity_units === 76, 'dos lecturas ciegas conservan saldo');
                $decision = ['version' => $line->version, 'decision' => 'approve', 'reason' => 'Diferencia de tres unidades ficticias'];
                $counts->decide($admin, $session, $line, $decision);
                $counts->decide($admin, $session, $line, $decision);
            }
        }
        $this->verify(! $session->fresh()->isInProgress() && $batch->fresh()->quantity_units === 73, 'ajuste único de -3');
    }

    private function holdForNextShift(User $portal, User $admin, StockPallet $batch): void
    {
        $order = MerchandiseRequest::factory()->for($batch->client)->create([
            'requested_by' => $portal->id, 'delivery_reference' => 'LAB-U15-TURNO-TARDE', 'notes' => 'Pendiente del turno ficticio de tarde',
        ]);
        $line = $order->lines()->create([
            'item_id' => $batch->item_id,
            'lot' => $batch->lot, 'line_type' => 'unit', 'requested_units' => 10, 'requested_pallets' => 0, 'units_per_pallet' => 0,
        ]);
        app(StockReservations::class)->revise($order, $line->id, $batch->id, 10, Str::uuid()->toString(), $admin);
        $this->verify(app(StockAvailability::class)->forBatches([$batch->fresh()])->get($batch->id)['available'] === 63, 'reserva de 10 sobre las 73 físicas');
    }

    private function verify(bool $condition, string $checkpoint): void
    {
        if (! $condition) {
            throw new RuntimeException('No concilia el punto de control U15: '.$checkpoint);
        }
    }
}
