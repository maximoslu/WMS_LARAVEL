<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\Item;
use App\Models\Location;
use App\Models\LocationCapacitySetting;
use App\Models\OperationalTaskScope;
use App\Models\Role;
use App\Models\StockPallet;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\GoodsReceipts\GoodsReceiptConfirmationService;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\DesignerPalletFixture;
use Tests\TestCase;

final class LocationRecommendationTest extends TestCase
{
    use RefreshDatabase;

    public function test_receipt_recommendations_respect_the_operator_scope_and_explain_missing_capacity(): void
    {
        $this->seed(RoleSeeder::class);
        $client = Client::factory()->create();
        $otherClient = Client::factory()->create();
        $item = Item::factory()->for($client)->create(['active' => true]);
        $otherItem = Item::factory()->for($otherClient)->create(['active' => true]);
        $warehouse = Warehouse::factory()->for($client)->create(['active' => true]);
        $otherWarehouse = Warehouse::factory()->for($client)->create(['active' => true]);
        $compatible = Location::factory()->for($warehouse)->create(['code' => 'A-01']);
        $pending = Location::factory()->for($warehouse)->create(['code' => 'A-02']);
        $reserved = Location::factory()->for($warehouse)->create(['code' => 'A-03']);
        Location::factory()->for($otherWarehouse)->create(['code' => 'B-01']);
        $this->recordCapacity($compatible);
        $this->recordCapacity($reserved, 'blocked');

        $operator = $this->user(Role::ALMACEN, $client);
        $input = ['operation' => 'receipt', 'client_id' => $client->id, 'item_id' => $item->id, 'quantity' => 3];

        $this->actingAs($operator)->postJson(route('locations.recommendations'), $input)->assertNotFound();
        $this->grantScope($operator, $warehouse);
        $response = $this->postJson(route('locations.recommendations'), $input);
        $response->assertOk()
            ->assertJsonPath('warehouse_id', $warehouse->id)
            ->assertJsonCount(1, 'warehouses')
            ->assertJsonPath('recommendations.0.id', $compatible->id)
            ->assertJsonPath('recommendations.0.status', 'eligible')
            ->assertJsonPath('recommendations.0.revision', 3)
            ->assertJsonPath('recommendations.1.id', $pending->id)
            ->assertJsonPath('recommendations.1.status', 'review')
            ->assertJsonPath('recommendations.2.id', $reserved->id)
            ->assertJsonPath('recommendations.2.status', 'rejected')
            ->assertJsonMissing(['code' => 'B-01'])
            ->assertJsonMissing(['source' => 'Medición interna de ensayo']);
        self::assertStringContainsString('no-store', $response->headers->get('Cache-Control', ''));

        $this->postJson(route('locations.recommendations'), $input + ['warehouse_id' => $otherWarehouse->id])
            ->assertNotFound();
        $this->postJson(route('locations.recommendations'), array_replace($input, ['item_id' => $otherItem->id]))
            ->assertNotFound();

        $this->actingAs($this->user(Role::CLIENTE, $client))
            ->postJson(route('locations.recommendations'), $input)
            ->assertForbidden();

        $this->assertDatabaseCount('stock_pallets', 0);
        $this->assertDatabaseCount('inventory_movements', 0);
    }

    public function test_relocation_recommendation_uses_requested_split_without_moving_the_batch(): void
    {
        $this->seed(RoleSeeder::class);
        $client = Client::factory()->create();
        $item = Item::factory()->for($client)->create();
        $warehouse = Warehouse::factory()->for($client)->create(['active' => true]);
        $origin = Location::factory()->for($warehouse)->create(['code' => 'R-01']);
        $destination = Location::factory()->for($warehouse)->create(['code' => 'R-02']);
        $this->recordCapacity($destination);
        $batch = StockPallet::factory()->for($client)->for($item)->for($origin)->create([
            'quantity_units' => 16, 'full_pallets' => 2, 'units_per_pallet' => 8, 'active' => true,
            'peaks_count' => 0, 'peak_1' => 0, 'warehouse_pallets' => 2,
        ]);
        $operator = $this->user(Role::ALMACEN, $client);
        $this->grantScope($operator, $warehouse);
        $input = ['client_id' => $client->id, 'item_id' => $item->id, 'stock_pallet_id' => $batch->id];

        $this->actingAs($operator)->postJson(route('locations.recommendations'), $input + ['operation' => 'whole'])
            ->assertOk()->assertJsonPath('recommendations.0.id', $destination->id)
            ->assertJsonPath('recommendations.0.status', 'rejected');
        $this->postJson(route('locations.recommendations'), $input + ['operation' => 'split', 'quantity' => 1])
            ->assertOk()->assertJsonPath('recommendations.0.id', $destination->id)
            ->assertJsonPath('recommendations.0.status', 'eligible');
        $this->postJson(route('locations.recommendations'), $input + ['operation' => 'split', 'quantity' => 3])
            ->assertUnprocessable()->assertJsonValidationErrors('quantity');

        self::assertSame($origin->id, $batch->fresh()->location_id);
        self::assertSame(16, $batch->fresh()->quantity_units);
        $this->assertDatabaseCount('stock_pallets', 1);
        $this->assertDatabaseCount('inventory_movements', 0);
    }

    public function test_selected_destination_warns_when_the_explicit_receipt_fills_the_lane(): void
    {
        $this->seed(RoleSeeder::class);
        [$lane, $item, $actor] = DesignerPalletFixture::lane();
        $this->actingAs($operator = $this->user(Role::ALMACEN, $item->client));
        $this->grantScope($operator, $lane->warehouse);
        app(GoodsReceiptConfirmationService::class)->confirm(DesignerPalletFixture::receipt($lane, $item, 18), $actor);

        $input = [
            'operation' => 'receipt', 'client_id' => $item->client_id, 'item_id' => $item->id,
            'quantity' => 60, 'units_per_pallet' => 10, 'destination_id' => $lane->id,
        ];
        $route = route('locations.recommendations');
        $this->postJson($route, $input)->assertOk()->assertJsonPath('recommendations.0.reason', 'measure_missing');
        $this->postJson($route, $input + ['physical_pallet_count' => 6])->assertOk()->assertJsonCount(1, 'recommendations')
            ->assertJsonPath('recommendations.0.warning', 'La calle quedará sin plazas disponibles para palés.');
        $this->postJson($route, array_replace($input, ['quantity' => 70, 'physical_pallet_count' => 7]))
            ->assertOk()->assertJsonPath('recommendations.0.reason', 'insufficient_capacity');

        $this->assertSame(180, $lane->stockPallets()->sole()->quantity_units);
    }

    private function recordCapacity(Location $location, string $use = 'available'): void
    {
        LocationCapacitySetting::query()->create([
            'location_id' => $location->id,
            'version' => 3,
            'facts' => [
                'use' => $this->fact($use),
                'type' => $this->fact('estanteria'),
                'families' => $this->fact(['*']),
                'clients' => $this->fact([$location->warehouse->client_id]),
                'product_units' => $this->fact(10),
                'logistic_units' => ['status' => 'not_applicable'],
                'volume_cm3' => ['status' => 'not_applicable'],
                'weight_g' => ['status' => 'not_applicable'],
                'dimensions' => ['status' => 'not_applicable'],
            ],
        ]);
    }

    private function fact(mixed $value): array
    {
        return ['status' => 'accredited', 'value' => $value, 'source' => 'Medición interna de ensayo', 'date' => now()->toDateString()];
    }

    private function user(string $roleSlug, Client $client): User
    {
        $role = Role::query()->where('slug', $roleSlug)->firstOrFail();

        return User::factory()->for($role)->for($client)->create(['active' => true]);
    }

    private function grantScope(User $user, Warehouse $warehouse): void
    {
        OperationalTaskScope::query()->create([
            'user_id' => $user->id, 'client_id' => $user->client_id, 'warehouse_id' => $warehouse->id, 'enabled' => true,
        ]);
    }
}
