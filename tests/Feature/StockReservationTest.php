<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\GoodsDispatch;
use App\Models\GoodsDispatchLine;
use App\Models\Item;
use App\Models\Location;
use App\Models\MerchandiseRequest;
use App\Models\Role;
use App\Models\StockPallet;
use App\Models\StockReservation;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\GoodsDispatches\GoodsDispatchWorkflowService;
use App\Services\MerchandiseRequests\MerchandiseRequestCancellationService;
use App\Services\Stock\LogisticUnits;
use App\Services\Stock\StockAvailability;
use App\Services\Stock\StockBatchRelocationService;
use App\Services\Stock\StockReservations;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class StockReservationTest extends TestCase
{
    use RefreshDatabase;

    public function test_revises_and_releases_units_without_changing_physical_stock(): void
    {
        [$order, $line, $batch, $actor] = $this->stockAndDemand();
        $service = app(StockReservations::class);
        $reservation = $service->revise($order, $line->id, $batch->id, 60, 'create', $actor);
        $this->assertSame($reservation->id, $service->revise($order, $line->id, $batch->id, 60, 'create', $actor)->id);

        $service->revise($order, $line->id, $batch->id, 100, 'increase', $actor, $reservation->id);
        $service->revise($order, $line->id, $batch->id, 30, 'reduce', $actor, $reservation->id, reason: 'Se reduce el pedido');
        $this->assertSame([
            'registered' => 100,
            'eligible' => 100,
            'reserved' => 30,
            'prepared' => 0,
            'prepared_reserved' => 0,
            'blocked' => 0,
            'available' => 70,
        ], app(StockAvailability::class)->forBatches([$batch->fresh()])->get($batch->id));

        $service->revise($order, $line->id, $batch->id, 0, 'release', $actor, $reservation->id, reason: 'Liberación total');
        $service->revise($order, $line->id, $batch->id, 0, 'release', $actor, $reservation->id, reason: 'Liberación total');

        $this->assertSame(['created', 'modified', 'released', 'released'], $reservation->events()->orderBy('id')->pluck('event')->all());
        $this->assertSame(100, (int) $batch->fresh()->quantity_units);
        $this->assertDatabaseCount('inventory_movements', 0);
        $this->assertSame(0, $reservation->fresh()->remaining_units);
    }

    public function test_two_orders_cannot_hold_more_than_the_batch_contains(): void
    {
        [$order, $line, $batch, $actor] = $this->stockAndDemand();
        $anotherOrder = MerchandiseRequest::factory()->create(['client_id' => $order->client_id]);
        $anotherLine = $anotherOrder->lines()->create($line->only(['item_id', 'lot', 'units_per_pallet', 'requested_pallets', 'requested_units']));
        $service = app(StockReservations::class);
        $service->revise($order, $line->id, $batch->id, 70, 'first', $actor);

        $this->expectException(ValidationException::class);
        $service->revise($anotherOrder, $anotherLine->id, $batch->id, 31, 'second', $actor);
    }

    public function test_blocks_reservations_of_expired_stock(): void
    {
        [$order, $line, $batch, $actor] = $this->stockAndDemand();
        $batch->update(['shelf_life' => ['expiry' => today()->subDay()->toDateString()]]);

        $this->expectException(ValidationException::class);
        app(StockReservations::class)->revise($order, $line->id, $batch->id, 1, 'expired', $actor);
    }

    public function test_a_partial_dispatch_consumes_only_its_reserved_units(): void
    {
        [$order, $line, $batch, $actor] = $this->stockAndDemand();
        $reservation = app(StockReservations::class)->revise($order, $line->id, $batch->id, 75, 'reserve', $actor);
        $dispatch = GoodsDispatch::factory()->for($order->client)->create([
            'merchandise_request_id' => $order->id,
            'status' => GoodsDispatch::STATUS_PREPARING,
        ]);
        $outgoing = GoodsDispatchLine::factory()->for($dispatch, 'dispatch')->create([
            'item_id' => $line->item_id,
            'source_request_line_id' => $line->id,
            'confirmed_at' => now(),
            'lot' => $batch->lot,
            'units_per_pallet' => 40,
        ]);
        $outgoing->allocations()->create([
            'stock_pallet_id' => $batch->id,
            'lot' => $batch->lot,
            'units_per_pallet' => 40,
            'loaded_pallets' => 1,
            'loaded_partial_units' => 0,
        ]);

        $prepared = app(StockAvailability::class)->forBatches([$batch->fresh()])->get($batch->id);
        $this->assertSame(40, $prepared['prepared']);
        $this->assertSame(40, $prepared['prepared_reserved']);
        $this->assertSame(25, $prepared['available']);

        $dispatch->update(['status' => GoodsDispatch::STATUS_SENT]);
        $workflow = app(GoodsDispatchWorkflowService::class);
        $this->assertTrue($workflow->applyMissingStock($dispatch));
        $this->assertFalse($workflow->applyMissingStock($dispatch));
        $this->assertSame(1, $reservation->events()->where('event', 'consumed')->count());
        $this->assertSame(35, $reservation->fresh()->remaining_units);
        $this->assertSame(60, (int) $batch->fresh()->quantity_units);
        $this->assertSame('consumed', $reservation->events()->latest('id')->value('event'));
        $this->assertSame(25, app(StockAvailability::class)->forBatches([$batch->fresh()])->get($batch->id)['available']);
    }

    public function test_expiration_releases_once_without_a_stock_movement(): void
    {
        [$order, $line, $batch, $actor] = $this->stockAndDemand();
        $service = app(StockReservations::class);
        $entry = $service->revise($order, $line->id, $batch->id, 50, 'hold', $actor, expiresAt: now()->addHour());

        $this->travel(2)->hours();
        $this->assertSame(1, $service->expireDue());
        $this->assertSame(0, $service->expireDue());
        $this->assertSame('expired', $entry->events()->latest('id')->value('event'));
        $this->assertSame(100, (int) $batch->fresh()->quantity_units);
        $this->assertDatabaseCount('inventory_movements', 0);
    }

    public function test_customer_cannot_create_a_reservation_and_other_client_stock_is_rejected(): void
    {
        [$order, $line, $batch, $actor] = $this->stockAndDemand();
        $role = Role::query()->firstOrCreate(['slug' => Role::CLIENTE], ['name' => 'Cliente', 'level' => 10]);
        $customer = User::factory()->for($role)->create(['client_id' => $order->client_id]);
        $this->actingAs($customer)->post(route('merchandise-requests.reservations.store', $order), [
            'line_id' => $line->id, 'batch_id' => $batch->id, 'quantity' => 1,
        ])->assertForbidden();

        $otherBatch = StockPallet::factory()->create(['lot' => $batch->lot]);
        $this->expectException(ModelNotFoundException::class);
        app(StockReservations::class)->revise($order, $line->id, $otherBatch->id, 1, 'wrong-client', $actor);
    }

    public function test_order_screen_renders_and_customer_only_sees_their_own_totals(): void
    {
        [$order, $line, $batch, $actor] = $this->stockAndDemand();
        $operatorRole = Role::query()->firstOrCreate(['slug' => Role::ALMACEN], ['name' => 'Almacén', 'level' => 20]);
        $customerRole = Role::query()->firstOrCreate(['slug' => Role::CLIENTE], ['name' => 'Cliente', 'level' => 10]);
        $operator = User::factory()->for($operatorRole)->create();
        $customer = User::factory()->for($customerRole)->create(['client_id' => $order->client_id]);
        $anotherCustomer = User::factory()->for($customerRole)->create(['client_id' => Client::factory()->create()->id]);

        $this->actingAs($operator)->post(route('merchandise-requests.reservations.store', $order), [
            'line_id' => $line->id, 'batch_id' => $batch->id, 'quantity' => 7, 'operation_key' => (string) Str::uuid(),
        ])->assertRedirect(route('merchandise-requests.show', $order))->assertSessionHasNoErrors();

        $this->get(route('merchandise-requests.show', $order))->assertOk()->assertSeeText('Guardar o liberar');
        $this->actingAs($customer)->get(route('merchandise-requests.show', $order))->assertOk()
            ->assertSeeText('7 uds reservadas para este pedido')->assertDontSeeText('Guardar o liberar');
        $this->actingAs($anotherCustomer)->get(route('merchandise-requests.show', $order))->assertForbidden();
    }

    public function test_a_reserved_logistic_unit_can_be_split_without_losing_or_duplicating_holds(): void
    {
        [$order, $line, $batch, $actor] = $this->stockAndDemand();
        $units = app(LogisticUnits::class);
        $unit = $units->issue($batch, 0, [], (string) Str::uuid(), $actor);
        $entry = app(StockReservations::class)->revise($order, $line->id, $batch->id, 40, 'reserve-pallet', $actor, logisticUnitId: $unit->id);
        $key = (string) Str::uuid();

        $destinations = $units->splitPiece($batch, $unit->code, 15, [], $key, $actor);
        $units->splitPiece($batch, $unit->code, 15, [], $key, $actor);
        $active = StockReservation::query()->active()->get();
        $this->assertSame(0, $entry->fresh()->remaining_units);
        $this->assertEqualsCanonicalizing([15, 25], $active->pluck('remaining_units')->all());
        $this->assertEqualsCanonicalizing($destinations->modelKeys(), $active->pluck('logistic_unit_id')->all());
        $this->assertSame(100, (int) $batch->fresh()->quantity_units);
    }

    public function test_order_cancellation_releases_the_untouched_reservations(): void
    {
        [$order, $line, $batch, $actor] = $this->stockAndDemand();
        $entry = app(StockReservations::class)->revise($order, $line->id, $batch->id, 50, 'hold-before-cancel', $actor);
        app(MerchandiseRequestCancellationService::class)->cancel($order, $actor);

        $this->assertSame(0, $entry->fresh()->remaining_units);
        $this->assertSame('released', $entry->events()->latest('id')->value('event'));
        $this->assertSame(100, (int) $batch->fresh()->quantity_units);
    }

    public function test_a_reserved_serialized_pallet_keeps_its_reservation_at_the_new_location(): void
    {
        [$order, $line, $batch, $actor] = $this->stockAndDemand();
        $batch->update(['quantity_units' => 3, 'units_per_pallet' => 2, 'peak_1' => 1, 'serial_tracked' => true]);
        $receiptId = DB::table('goods_receipts')->insertGetId([
            'client_id' => $order->client_id, 'created_by' => $actor->id, 'status' => 'confirmed',
        ]);
        $receiptLineId = DB::table('goods_receipt_lines')->insertGetId([
            'goods_receipt_id' => $receiptId, 'item_id' => $batch->item_id, 'quantity_units' => 3,
        ]);
        foreach (['01-A', '01-B', '01-C'] as $serial) {
            DB::table('stock_serials')->insert([
                'item_id' => $batch->item_id, 'stock_pallet_id' => $batch->id, 'goods_receipt_line_id' => $receiptLineId,
                'number' => $serial, 'number_key' => hash('sha256', $serial),
            ]);
        }
        $unit = app(LogisticUnits::class)->issue($batch->fresh(), 0, ['01-A', '01-B'], (string) Str::uuid(), $actor);
        $entry = app(StockReservations::class)->revise($order, $line->id, $batch->id, 2, 'reserve-serials', $actor,
            logisticUnitId: $unit->id, serials: ['01-A', '01-B']);
        $warehouse = Warehouse::factory()->for($order->client)->create();
        $destination = Location::factory()->for($warehouse)->create();

        $result = DB::transaction(fn () => app(StockBatchRelocationService::class)->splitFullPallets($batch->id, [
            ['location' => $destination, 'pallets' => 1, 'error_key' => 'destination',
                'logistic_unit_codes' => [$unit->code], 'serial_numbers' => ['01-A', '01-B']],
        ], $actor));
        $relocated = $result['transfers'][0]['stock_pallet'];
        $this->assertSame($relocated->id, $entry->fresh()->stock_pallet_id);
        $this->assertSame(['01-A', '01-B'], $relocated->serialNumbers());
        $this->assertSame(['01-C'], $batch->fresh()->serialNumbers());
        $this->assertSame(2, $entry->fresh()->remaining_units);
        $this->assertSame(3, (int) StockPallet::query()->where('item_id', $batch->item_id)->sum('quantity_units'));
    }

    private function stockAndDemand(): array
    {
        $client = Client::factory()->create();
        $client->forceFill(['stock_reservations_enabled_at' => now()])->save();
        $item = Item::factory()->for($client)->create();
        $batch = StockPallet::factory()->for($item)->create([
            'lot' => 'TEST-1',
            'quantity_units' => 100,
            'units_per_pallet' => 40,
            'peak_1' => 20,
        ]);
        $order = MerchandiseRequest::factory()->for($client)->create();
        $line = $order->lines()->create([
            'item_id' => $item->id,
            'lot' => $batch->lot,
            'units_per_pallet' => 40,
            'requested_pallets' => 3,
            'requested_units' => 120,
        ]);

        return [$order, $line, $batch, $order->requestedBy];
    }
}
