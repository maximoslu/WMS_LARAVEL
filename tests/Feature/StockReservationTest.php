<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\Item;
use App\Models\MerchandiseRequest;
use App\Models\StockPallet;
use App\Services\Stock\StockAvailability;
use App\Services\Stock\StockReservations;
use Illuminate\Foundation\Testing\RefreshDatabase;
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
