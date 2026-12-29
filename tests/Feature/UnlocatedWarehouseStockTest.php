<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\InventoryMovement;
use App\Models\Item;
use App\Models\Location;
use App\Models\MerchandiseRequest;
use App\Models\Role;
use App\Models\StockInventoryLocation;
use App\Models\StockPallet;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Stock\StockAvailability;
use App\Services\Stock\StockInventorySessionService;
use App\Services\Stock\StockReservations;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class UnlocatedWarehouseStockTest extends TestCase
{
    use RefreshDatabase;

    public function test_virtual_stock_filters_respect_warehouse_and_customer_scope(): void
    {
        $staff = $this->user(Role::ALMACEN);
        $client = Client::factory()->create(['show_storage_occupancy_to_client' => true]);
        $otherClient = Client::factory()->create();
        $north = Warehouse::factory()->create(['client_id' => null, 'name' => 'Nave Norte']);
        $south = Warehouse::factory()->for($client)->create(['name' => 'Nave Sur']);
        $northStock = $this->stock($client, $north, 'NORTE');
        $southStock = $this->stock($client, $south, 'SUR');
        $otherStock = $this->stock($otherClient, $north, 'OTRO-CLIENTE');
        $legacy = $this->stock($client, null, 'SIN-NAVE');

        $filters = ['client_id' => $client->id, 'warehouse_id' => $north->id, 'location_state' => 'unlocated'];
        foreach (['stock.index', 'stock.inventory.index'] as $name) {
            $response = $this->actingAs($staff)->get(route($name, $filters))->assertOk()->assertSee('Nave Norte · SIN UBICAR');
            $this->assertSame([$northStock->id], $response->viewData('rows')->pluck('id')->all());
        }

        $response = $this->get(route('stock.inventory.index', ['client_id' => $client->id, 'location_state' => 'unlocated']))->assertOk();
        $this->assertEqualsCanonicalizing([$northStock->id, $southStock->id], $response->viewData('rows')->pluck('id')->all());

        $response = $this->actingAs($this->user(Role::CLIENTE, $client))
            ->get(route('stock.inventory.index', ['client_id' => $otherClient->id, 'warehouse_id' => $north->id, 'location_state' => 'unlocated']))
            ->assertOk()->assertDontSee($otherStock->item->sku)->assertDontSee($legacy->item->sku);
        $this->assertSame([$northStock->id], $response->viewData('rows')->pluck('id')->all());
    }

    public function test_relocation_retains_balances_and_invalidates_only_the_virtual_count_for_its_warehouse(): void
    {
        $staff = $this->user(Role::ALMACEN);
        $client = Client::factory()->create();
        $client->forceFill(['stock_reservations_enabled_at' => now()])->save();
        $north = Warehouse::factory()->for($client)->create(['name' => 'Nave Norte']);
        $south = Warehouse::factory()->for($client)->create(['name' => 'Nave Sur']);
        $northShelf = Location::factory()->for($north)->create();
        $southShelf = Location::factory()->for($south)->create();
        $batch = $this->stock($client, $north, 'PRUEBA-NORTE');
        $otherBatch = $this->stock($client, $south, 'PRUEBA-SUR');
        $request = MerchandiseRequest::factory()->for($client)->create();
        $line = $request->lines()->create([
            'item_id' => $batch->item_id, 'lot' => $batch->lot, 'units_per_pallet' => 100,
            'requested_pallets' => 1, 'requested_units' => 100,
        ]);
        $reservation = app(StockReservations::class)->revise($request, $line->id, $batch->id, 60, 'reserva-prueba', $staff);
        $availability = app(StockAvailability::class);
        $before = $availability->forBatches([$batch])->get($batch->id);
        $this->assertSame(40, $before['available']);

        $sessions = app(StockInventorySessionService::class);
        $session = $sessions->start($staff, ['client_id' => $client->id, 'location_state' => 'unlocated']);
        foreach ([$batch, $otherBatch] as $pending) {
            $scope = $session->locations()->where('scope_key', 'unlocated:'.$pending->unlocated_warehouse_id)->sole();
            $snapshot = $sessions->check($staff, $session, $scope)->checked_snapshot;
            $this->assertSame([$pending->id], array_column($snapshot, 'stock_pallet_id'));
        }

        $filters = ['client_id' => $client->id, 'item_id' => $batch->item_id, 'location_state' => 'unlocated', 'origin_warehouse_id' => $north->id];
        $this->actingAs($staff)->get(route('stock.relocations.create', $filters))
            ->assertOk()->assertSee('Nave Norte · SIN UBICAR');

        $this->post(route('stock.relocations.store'), $filters + [
            'stock_pallet_id' => $batch->id, 'destination_location_id' => $southShelf->id,
        ])->assertSessionHasErrors('destination_location_id');
        $this->post(route('stock.relocations.store'), $filters + [
            'stock_pallet_id' => $batch->id, 'allocations' => [['location_id' => $southShelf->id, 'pallets' => 1]],
        ])->assertSessionHasErrors('allocations.0.location_id');
        $this->assertTrue($batch->fresh()->isPendingPlacement());

        $this->post(route('stock.relocations.store'), $filters + [
            'stock_pallet_id' => $batch->id, 'destination_location_id' => $northShelf->id,
        ])->assertSessionHasNoErrors();

        $this->assertSame($northShelf->id, $batch->refresh()->location_id);
        $this->assertNull($batch->unlocated_warehouse_id);
        $this->assertSame($before, $availability->forBatches([$batch])->get($batch->id));
        $this->assertSame(60, $reservation->refresh()->remaining_units);
        $this->assertDatabaseHas('inventory_movements', [
            'movement_type' => InventoryMovement::TRANSFER, 'stock_pallet_id' => $batch->id,
            'from_warehouse_id' => $north->id, 'to_warehouse_id' => $north->id,
            'from_location_id' => null, 'to_location_id' => $northShelf->id, 'units_delta' => 0,
        ]);
        $statuses = $sessions->viewData($staff, $session)['locations']->mapWithKeys(fn (array $scope): array => [$scope['model']->scope_key => $scope['status']]);
        $this->assertSame(StockInventoryLocation::STATUS_NEEDS_REVIEW, $statuses['unlocated:'.$north->id]);
        $this->assertSame(StockInventoryLocation::STATUS_CHECKED, $statuses['unlocated:'.$south->id]);
    }

    private function stock(Client $client, ?Warehouse $warehouse, string $sku): StockPallet
    {
        $item = Item::factory()->for($client)->create(['sku' => $sku, 'units_per_pallet' => 100]);

        return StockPallet::factory()->for($client)->for($item)->create([
            'location_id' => null, 'location_text' => null, 'unlocated_warehouse_id' => $warehouse?->id,
            'lot' => 'LOTE-'.$sku, 'quantity_units' => 100, 'units_per_pallet' => 100,
            'peak_1' => 0,
            'status' => StockPallet::STATUS_AVAILABLE, 'stock_category' => StockPallet::CATEGORY_IN_USE,
        ]);
    }

    private function user(string $role, ?Client $client = null): User
    {
        $this->seed(RoleSeeder::class);

        return User::factory()->create(['role_id' => Role::query()->where('slug', $role)->sole()->id, 'client_id' => $client?->id]);
    }
}
