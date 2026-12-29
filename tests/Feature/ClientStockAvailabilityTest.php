<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\GoodsDispatch;
use App\Models\GoodsDispatchLine;
use App\Models\InventoryMovement;
use App\Models\Item;
use App\Models\MerchandiseRequest;
use App\Models\Role;
use App\Models\StockPallet;
use App\Models\User;
use App\Services\Stock\StockReservations;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ClientStockAvailabilityTest extends TestCase
{
    use RefreshDatabase;

    public function test_customer_availability_filters_and_csv_share_the_same_lot_totals(): void
    {
        $this->seed(RoleSeeder::class);
        $customerRole = Role::query()->where('slug', Role::CLIENTE)->sole();
        $client = Client::factory()->create(['stock_reservations_enabled_at' => now()]);
        $other = Client::factory()->create();
        $holder = User::factory()->for($client)->for($customerRole)->create();
        $otherHolder = User::factory()->for($other)->for($customerRole)->create();
        $delegate = User::factory()->for($client)->for($customerRole)->create(['portal_permissions' => ['reports']]);
        $item = Item::factory()->for($client)->create(['sku' => 'G1-REF', 'description' => 'Mercancía ficticia', 'units_per_pallet' => 0]);
        $zero = Item::factory()->for($client)->create(['sku' => 'G1-SIN-STOCK']);
        $otherItem = Item::factory()->for($other)->create(['sku' => 'G1-REF', 'description' => 'Referencia ajena']);

        $prepared = $this->batch($item, 'G1-LOTE-A', 10);
        $this->batch($item, 'G1-LOTE-A', 5);
        $reserved = $this->batch($item, 'G1-LOTE-B', 7);
        $this->batch($item, 'G1-LOTE-C', 8);
        $this->batch($otherItem, 'G1-LOTE-AJENO', 99);

        $order = MerchandiseRequest::factory()->for($client)->create();
        $line = $order->lines()->create([
            'item_id' => $item->id, 'lot' => $prepared->lot, 'units_per_pallet' => 0,
            'requested_pallets' => 0, 'requested_units' => 6,
        ]);
        $otherLine = $order->lines()->create([
            'item_id' => $item->id, 'lot' => $reserved->lot, 'units_per_pallet' => 0,
            'requested_pallets' => 0, 'requested_units' => 7,
        ]);
        $holds = app(StockReservations::class);
        $hold = $holds->revise($order, $line->id, $prepared->id, 6, 'g1-prepared', $order->requestedBy);
        $otherHold = $holds->revise($order, $otherLine->id, $reserved->id, 7, 'g1-reserved', $order->requestedBy);
        $dispatch = GoodsDispatch::factory()->for($client)->create([
            'merchandise_request_id' => $order->id,
            'status' => GoodsDispatch::STATUS_PREPARING,
        ]);
        $outgoing = GoodsDispatchLine::factory()->for($dispatch, 'dispatch')->create([
            'item_id' => $item->id, 'source_request_line_id' => $line->id, 'confirmed_at' => now(),
            'lot' => $prepared->lot, 'units_per_pallet' => 0, 'pallets' => 0,
        ]);
        $outgoing->allocations()->create([
            'stock_pallet_id' => $prepared->id, 'lot' => $prepared->lot, 'units_per_pallet' => 0,
            'loaded_pallets' => 0, 'loaded_partial_units' => 4,
        ]);

        $filters = ['availability_state' => 'prepared', 'lot' => 'G1-LOTE', 'client_id' => $other->id];
        $view = $this->actingAs($holder)->get(route('stock.index', $filters))->assertOk()
            ->assertSee('Disponibilidad')->assertSee('Las unidades preparadas también pueden figurar como reservadas.')
            ->assertSee('availability_state=prepared')->assertDontSee('G1-LOTE-AJENO');
        $row = $view->viewData('rows')->sole();
        $this->assertSame($prepared->lot, $row['lot']);
        $this->assertSame([15, 6, 4, 9], [$row['quantity_units'], $row['reserved_units'], $row['prepared_units'], $row['available_units']]);
        $this->assertSame(1, $view->viewData('operationalCounts')['with_stock']);

        $csvUrl = route('stock.index', ['export' => 'csv'] + $filters);
        $csv = $this->get($csvUrl)->assertOk()->assertHeader('Cache-Control', 'no-store, private')->streamedContent();
        $lines = preg_split('/\R/u', trim($csv));
        $this->assertCount(2, $lines);
        $this->assertSame(['Reservadas', 'Preparadas', 'Disponibles'], array_slice(str_getcsv($lines[0], ';', '"', ''), -3));
        $this->assertSame(['15', '0', '0', '6', '4', '9'], array_slice(str_getcsv($lines[1], ';', '"', ''), -6));

        $available = $this->get(route('stock.index', ['availability_state' => 'available']))->assertOk()->viewData('rows');
        $this->assertSame(['G1-LOTE-A', 'G1-LOTE-C'], $available->pluck('lot')->all());
        $unavailable = $this->get(route('stock.index', ['availability_state' => 'unavailable']))->assertOk()->viewData('rows');
        $this->assertSame([$reserved->lot], $unavailable->pluck('lot')->all());
        $reservedRows = $this->get(route('stock.index', ['availability_state' => 'reserved']))->assertOk()->viewData('rows');
        $this->assertSame([$prepared->lot, $reserved->lot], $reservedRows->pluck('lot')->all());
        $this->get(route('stock.index', ['availability_state' => 'available', 'stock_state' => 'without_stock']))
            ->assertOk()->assertDontSee($zero->sku);
        $this->get(route('stock.index', ['availability_state' => 'unavailable', 'stock_state' => 'without_stock']))
            ->assertOk()->assertSee($zero->sku);
        $zeroCsv = $this->get(route('stock.index', ['export' => 'csv', 'stock_state' => 'without_stock']))->assertOk()->streamedContent();
        $this->assertMatchesRegularExpression('/'.preg_quote($zero->sku, '/').'.*;0;0;0;0;0;0\r?\n/', $zeroCsv);

        $otherCsv = $this->actingAs($otherHolder)->get(route('stock.index', [
            'export' => 'csv', 'availability_state' => 'available', 'client_id' => $client->id,
        ]))->assertOk()->streamedContent();
        $this->assertStringContainsString('G1-LOTE-AJENO', $otherCsv);
        $this->assertStringNotContainsString('Mercancía ficticia', $otherCsv);
        $this->actingAs($delegate)->get($csvUrl)->assertForbidden();
        $this->assertSame(6, $hold->fresh()->remaining_units);
        $this->assertSame(7, $otherHold->fresh()->remaining_units);
        $this->assertSame(0, InventoryMovement::count());
    }

    private function batch(Item $item, string $lot, int $quantity): StockPallet
    {
        return StockPallet::factory()->for($item)->create([
            'lot' => $lot, 'quantity_units' => $quantity, 'units_per_pallet' => 0, 'peak_1' => 0,
        ]);
    }
}
