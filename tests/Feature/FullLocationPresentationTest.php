<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\Item;
use App\Models\Location;
use App\Models\MerchandiseRequest;
use App\Models\Role;
use App\Models\StockPallet;
use App\Models\User;
use App\Models\Warehouse;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class FullLocationPresentationTest extends TestCase
{
    use RefreshDatabase;

    public function test_order_selection_and_stock_distinguish_the_same_code_in_two_warehouses(): void
    {
        $this->seed(RoleSeeder::class);
        $client = Client::factory()->create();
        $foreign = Client::factory()->create();
        $item = Item::factory()->for($client)->create(['sku' => 'VISUAL-007', 'units_per_pallet' => 100]);
        $north = $this->batch($item, 'Nave Norte', 'Calle 7', 'NORTE');
        $south = $this->batch($item, 'Nave Sur', 'Nave Sur — Calle 7', 'SUR');
        $otherItem = Item::factory()->for($foreign)->create(['sku' => 'VISUAL-007']);
        $this->batch($otherItem, 'Nave ajena', 'Calle 7', 'AJENO');
        $admin = $this->user(Role::ADMINISTRACION);
        $customer = $this->user(Role::CLIENTE, $client);
        $draft = MerchandiseRequest::factory()->for($client)->create([
            'requested_by' => $customer->id, 'status' => MerchandiseRequest::STATUS_DRAFT,
        ]);
        $draft->lines()->create([
            'item_id' => $item->id, 'stock_pallet_id' => $north->id, 'line_type' => 'pallet',
            'lot' => $north->lot, 'units_per_pallet' => 100, 'requested_pallets' => 1, 'requested_units' => 100,
        ]);

        foreach ([$admin, $customer] as $actor) {
            $search = $this->actingAs($actor)->getJson(route('merchandise-requests.items.search', [
                'client_id' => $actor === $admin ? $client->id : $foreign->id,
                'q' => $item->sku,
            ]))->assertOk()->assertJsonCount(2, 'data');
            $rows = collect($search->json('data'))->keyBy('stock_pallet_id');
            $this->assertSame('Nave Norte - Calle 7', $rows[$north->id]['location_label']);
            $this->assertSame('Nave Sur — Calle 7', $rows[$south->id]['location_label']);
            $this->assertSame('7', $rows[$north->id]['location_text']);
        }

        $this->actingAs($customer)->get(route('merchandise-requests.draft.edit', $draft))
            ->assertOk()->assertSee('Nave Norte - Calle 7');
        $this->actingAs($this->user(Role::CLIENTE, $foreign))
            ->get(route('merchandise-requests.draft.edit', $draft))->assertForbidden();

        $this->actingAs($admin)->get(route('stock.index', ['client_id' => $client->id, 'item_id' => $item->id]))
            ->assertOk()->assertSeeText('Nave Norte - Calle 7')->assertSeeText('Nave Sur — Calle 7')
            ->assertDontSeeText('Nave ajena');
        $client->update(['show_storage_occupancy_to_client' => false]);
        $this->actingAs($customer)->get(route('stock.index'))
            ->assertOk()->assertDontSeeText('Nave Norte - Calle 7')->assertDontSeeText('Nave Sur — Calle 7');

        $this->assertSame(200, $north->fresh()->quantity_units);
        $this->assertSame('7', $north->fresh()->location->code);
    }

    public function test_formatter_does_not_query_and_retains_available_historical_information(): void
    {
        $location = new Location(['code' => '7', 'name' => '']);
        $batch = new StockPallet(['client_id' => 1, 'location_text' => 'Zona histórica']);
        $batch->setRelation('location', $location);

        DB::enableQueryLog();
        try {
            $this->assertSame('7', $location->fullDisplayLabel());
            $this->assertSame('7', $batch->fullLocationLabel());

            $location->setRelation('warehouse', new Warehouse(['client_id' => 1, 'code' => 'N-1', 'name' => 'Nave 1']));
            $location->name = 'Nave 11';
            $this->assertSame('Nave 1 - Nave 11', $location->fullDisplayLabel());

            $location->setRelation('warehouse', new Warehouse(['client_id' => 2, 'code' => 'AJENA', 'name' => 'Nave ajena']));
            $this->assertSame('Zona histórica', $batch->fullLocationLabel());
            $this->assertEmpty(DB::getQueryLog());
        } finally {
            DB::disableQueryLog();
        }
    }

    private function batch(Item $item, string $warehouseName, string $locationName, string $lot): StockPallet
    {
        $warehouse = Warehouse::factory()->create(['client_id' => $item->client_id, 'name' => $warehouseName]);
        $location = Location::factory()->for($warehouse)->create(['code' => '7', 'name' => $locationName]);

        return StockPallet::factory()->for($item)->for($location)->create([
            'client_id' => $item->client_id, 'lot' => $lot, 'location_text' => '7',
            'quantity_units' => 200, 'units_per_pallet' => 100, 'full_pallets' => 2, 'peak_1' => 0, 'peaks_count' => 0,
        ]);
    }

    private function user(string $role, ?Client $client = null): User
    {
        return User::factory()->create([
            'role_id' => Role::query()->where('slug', $role)->valueOrFail('id'),
            'client_id' => $client?->id,
        ]);
    }
}
