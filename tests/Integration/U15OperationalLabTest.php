<?php

namespace Tests\Integration;

use App\Models\Client;
use App\Models\GoodsDispatch;
use App\Models\InventoryMovement;
use App\Models\ReceiptQuarantineCase;
use App\Models\ReturnCase;
use App\Models\StockInventorySession;
use App\Models\StockPallet;
use App\Models\StockReservation;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\DailyOperations\BillingSources;
use App\Services\Stock\StockAvailability;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

final class U15OperationalLabTest extends TestCase
{
    public function test_the_synthetic_replay_reconciles_ledger_reservations_stock_and_browser_views(): void
    {
        if (DB::getDriverName() !== 'mysql' || DB::connection()->getConfig('host') !== '127.0.0.1'
            || DB::connection()->getDatabaseName() !== 'wms_u15_demo') {
            $this->markTestSkipped('Requiere la carga inicial y el recorrido de MySQL U15.');
        }

        $client = Client::query()->where('code', 'U15-NIMBO')->sole();
        $warehouse = Warehouse::query()->where('client_id', $client->id)->sole();
        $location = $warehouse->locations()->where('code', 'A-01-01')->sole();
        $original = $location->stockPallets()->sole();
        $this->assertSame(73, $original->quantity_units);
        $this->assertSame('LAB-NIMBO-1', $original->lot);
        $status = app(StockAvailability::class)->forBatches([$original])->get($original->id);
        $this->assertSame(10, $status['reserved']);
        $this->assertSame(63, $status['available']);
        $this->assertSame(0, $status['prepared']);

        $stock = StockPallet::query()->where('client_id', $client->id);
        $entries = InventoryMovement::query()->where('client_id', $client->id);
        $balance = fn (string $type): int => (int) (clone $entries)->where('movement_type', $type)->sum('units_delta');
        $this->assertSame(141, (int) $stock->sum('quantity_units'));
        $this->assertSame(141, (int) $entries->sum('units_delta'));
        $this->assertSame(168, $balance(InventoryMovement::RECEIPT));
        $this->assertSame(-24, $balance(InventoryMovement::DISPATCH));
        $this->assertSame(-3, $balance(InventoryMovement::MANUAL_ADJUSTMENT));
        $this->assertSame(0, $balance(InventoryMovement::BLOCK));
        $this->assertSame(10, (int) StockReservation::query()->whereIn('stock_pallet_id', (clone $stock)->select('id'))
            ->active()->sum('remaining_units'));
        $hold = ReceiptQuarantineCase::query()->whereRelation('receipt', 'client_id', $client->id)->sole();
        $this->assertSame(2, (int) $hold->quantity_units);
        $this->assertSame(0, app(StockAvailability::class)->eligibleUnits(StockPallet::findOrFail($hold->stock_pallet_id)));

        $availabilities = app(StockAvailability::class)->forBatches((clone $stock)->get());
        $this->assertSame(14, $availabilities->sum('blocked'));
        $this->assertSame(127, $availabilities->sum('eligible'));
        $this->assertSame(117, $availabilities->sum('available'));
        $deltaClient = Client::query()->where('code', 'U15-DELTA')->sole();
        $deltaStock = StockPallet::query()->where('client_id', $deltaClient->id)->get();
        $delta = app(StockAvailability::class)->forBatches($deltaStock);
        $this->assertSame(480, $delta->sum('registered'));
        $this->assertSame(120, $delta->sum('reserved'));
        $this->assertSame(360, $delta->sum('available'));
        $this->assertSame(1, $deltaStock->flatMap(fn (StockPallet $batch) => $batch->logisticUnits)->count());

        $dispatch = GoodsDispatch::query()->where('client_id', $client->id)->sole();
        $return = ReturnCase::query()->where('client_id', $client->id)->sole();
        $this->assertSame($dispatch->id, $return->goods_dispatch_id);
        $this->assertSame('closed', $return->state);
        $this->assertSame(6, (int) $return->lines()->sum('received_units'));
        $this->assertSame(4, (int) $return->lines()->where('state', 'accepted')->sole()->received_units);
        $evidence = $return->lines()->where('state', 'held')->sole()->evidence_path;
        $this->assertTrue(Storage::disk('local')->exists($evidence));
        $this->assertFalse(Storage::disk('public')->exists($evidence));

        $month = $dispatch->sent_at->copy()->startOfMonth()->toDateString();
        $facts = collect(app(BillingSources::class)->operations($client->id, $month))->values();
        $billReturns = getenv('WMS_U15_RETURN_RECEIPTS_BILLING') !== 'excluded';
        $receiptUnits = $facts->where(0, 'receipt')->map(fn (array $fact): int => $fact[4]['unit'])->values()->all();
        $this->assertSame($billReturns ? [162, 4, 2] : [162], $receiptUnits);
        $this->assertSame(24, $facts->where(0, 'dispatch')->sole()[4]['unit']);
        foreach ($return->lines()->get() as $returnLine) {
            $this->assertSame($billReturns, $facts->pluck(1)->contains('receipt:'.$returnLine->goods_receipt_id));
        }

        $count = StockInventorySession::query()->where('client_id', $client->id)->sole();
        $different = $count->countLines()->where('state', 'adjusted')->sole();
        $this->assertSame(2, $different->readings()->distinct()->count('user_id'));
        $this->assertSame(76, $different->expected_units);
        $this->assertFalse($count->isInProgress());

        $admin = User::query()->where('email', 'admin-u15@example.test')->sole();
        $this->actingAs($admin)->get(route('warehouse-visual.index'))->assertOk()->assertSee('Plano de almacén');
        $this->get(route('stock.index', ['location_id' => $location->id, 'client_id' => $client->id]))
            ->assertOk()->assertSee('LAB-NIMBO-1')->assertSee('10 reservadas')->assertSee('63 disponibles');
        $this->get(route('returns.show', $return))->assertOk()->assertSee('Rotura ficticia');
        $otherClient = User::query()->where('email', 'delta-u15@example.test')->sole();
        config(['wms.client_portal_self_service_enabled' => true]);
        $this->actingAs($otherClient)->get(route('client-portal.returns.show', $return->public_id))->assertNotFound();
    }
}
