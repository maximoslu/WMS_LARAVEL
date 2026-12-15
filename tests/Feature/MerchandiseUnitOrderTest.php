<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\GoodsDispatch;
use App\Models\Item;
use App\Models\MerchandiseRequest;
use App\Models\Role;
use App\Models\StockPallet;
use App\Models\User;
use App\Services\GoodsDispatches\GoodsDispatchWorkflowService;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Tests\TestCase;

class MerchandiseUnitOrderTest extends TestCase
{
    use RefreshDatabase;

    public function test_portal_and_administration_request_1800_units_once_and_prepare_two_lots_partially(): void
    {
        $this->withoutVite();
        $this->seed(RoleSeeder::class);
        Bus::fake();
        $client = Client::factory()->create(['id' => 4, 'code' => 'TIAUTO', 'allow_unit_stock_deficit' => true]);
        $item = Item::factory()->for($client)->create(['sku' => 'PMBE0004ABF73', 'merchandise_management_mode' => 'units']);
        $first = $this->batch($item, 'LOTE-A', 700);
        $second = $this->batch($item, 'LOTE-B', 600);
        $admin = $this->actor(Role::ADMINISTRACION);
        $portal = $this->actor(Role::CLIENTE, $client);
        $foreign = $this->actor(Role::CLIENTE, Client::factory()->create());
        $search = route('merchandise-requests.items.search', ['client_id' => $client->id, 'q' => $item->sku]);

        foreach ([$admin, $portal] as $operator) {
            $this->actingAs($operator)->getJson($search)->assertOk()
                ->assertJsonCount(1, 'data')
                ->assertJsonPath('data.0.sku', $item->sku)
                ->assertJsonPath('data.0.stock_pallet_id', null)
                ->assertJsonPath('data.0.lot', null)
                ->assertJsonPath('data.0.available_units', 1300)
                ->assertJsonPath('data.0.quantity_max', null);
        }
        $this->actingAs($foreign)->getJson($search)->assertOk()->assertJsonCount(0, 'data');

        $payload = ['client_id' => $client->id, 'submit_action' => 'draft', 'service_level' => 'standard_24h', 'lines' => [
            ['item_id' => $item->id, 'line_type' => 'unit', 'quantity' => 1800],
        ]];
        $this->actingAs($portal)->post(route('merchandise-requests.store'), $payload)->assertSessionHasNoErrors();
        $order = MerchandiseRequest::query()->sole();
        $this->assertSame(1800, $order->lines()->sole()->requestedUnitsTotal());
        $this->assertNull($order->lines()->sole()->stock_pallet_id);

        $this->actingAs($foreign)->get(route('merchandise-requests.draft.edit', $order))->assertForbidden();
        $this->patch(route('merchandise-requests.draft.update', $order), ['submit_action' => 'draft'])->assertForbidden();
        $this->actingAs($admin)->get(route('merchandise-requests.draft.edit', $order))
            ->assertOk()->assertSeeText('EDITAR BORRADOR')->assertSee($item->sku);
        $payload['lines'][0]['quantity'] = 1750;
        $this->patch(route('merchandise-requests.draft.update', $order), $payload)->assertSessionHasNoErrors();
        $this->assertSame(1750, $order->lines()->sole()->requestedUnitsTotal());
        $payload['lines'][0]['quantity'] = 1800;
        $payload['submit_action'] = 'submit';
        $this->actingAs($portal)->patch(route('merchandise-requests.draft.update', $order), $payload)->assertSessionHasNoErrors();

        $this->actingAs($admin)->post(route('dispatches.requests.generate', $order))->assertSessionHasNoErrors();
        $dispatch = GoodsDispatch::query()->sole();
        $line = $dispatch->lines()->sole();
        $this->assertSame(1800, $line->requestedUnitsTotal());
        $this->assertNull($line->stock_pallet_id);
        $this->get(route('dispatches.requests.show', $order))->assertOk()->assertSeeText('LOTE-A')->assertSeeText('LOTE-B');

        $this->patch(route('dispatches.confirm-loading', $dispatch), ['lines' => [[
            'line_id' => $line->id,
            'allocations' => [
                ['stock_pallet_id' => $first->id, 'loaded_partial_units' => 650],
                ['stock_pallet_id' => $second->id, 'loaded_partial_units' => 450],
            ],
        ]]])->assertSessionHasNoErrors();

        $this->assertSame(1100, $line->fresh()->loadedUnitsTotal());
        $this->assertSame(['LOTE-A', 'LOTE-B'], $line->allocations()->orderBy('id')->pluck('lot')->all());
        $this->assertSame(1800, $order->lines()->sole()->requestedUnitsTotal());
        $dispatch->update(['status' => GoodsDispatch::STATUS_SENT]);
        $this->assertTrue(app(GoodsDispatchWorkflowService::class)->applyMissingStock($dispatch));
        $this->assertSame(50, $first->fresh()->quantity_units);
        $this->assertSame(150, $second->fresh()->quantity_units);
    }

    private function actor(string $role, ?Client $client = null): User
    {
        return User::factory()->create(['role_id' => Role::query()->where('slug', $role)->sole()->id, 'client_id' => $client?->id]);
    }

    private function batch(Item $item, string $lot, int $quantity): StockPallet
    {
        return StockPallet::factory()->for($item)->create([
            'client_id' => $item->client_id, 'lot' => $lot, 'quantity_units' => $quantity,
            'units_per_pallet' => 0, 'peak_1' => 0, 'warehouse_pallets' => 0,
        ]);
    }
}
