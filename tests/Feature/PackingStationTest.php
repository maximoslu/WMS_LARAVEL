<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\GoodsDispatch;
use App\Models\Item;
use App\Models\MerchandiseRequest;
use App\Models\OperationalTaskScope;
use App\Models\Role;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Stock\PackingStation;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use Tests\TestCase;

final class PackingStationTest extends TestCase
{
    use RefreshDatabase;

    public function test_two_parcels_require_exact_quantities_and_handoff_can_be_read_by_dispatch(): void
    {
        [$client, $warehouse, $admin, $operator, $order, $first, $second] = $this->fixture();
        $this->actingAs($admin)->post(route('packing.configure', $warehouse), ['enabled' => true, 'instructions' => 'Separar referencias frágiles.'])->assertRedirect();
        $station = app(PackingStation::class);
        $key = (string) Str::uuid();
        $job = $station->enqueue($order, $warehouse->id, $key, [$first => 5, $second => 3]);
        self::assertSame($job, $station->enqueue($order, $warehouse->id, $key, [$second => 3, $first => 5]));
        $wrong = User::factory()->withRole($operator->role)->create();
        $this->actingAs($wrong)->get(route('packing.show', $job))->assertNotFound();
        $this->actingAs($operator)->get(route('packing.index', ['warehouse' => $warehouse->id]))->assertOk()->assertSee($order->referenceCode());
        $this->get(route('packing.show', $job))->assertOk()->assertSee('Separar referencias frágiles.');
        $this->postJson(route('packing.advance', $job), ['action' => 'handoff'])->assertConflict();
        $this->postJson(route('packing.advance', $job), ['action' => 'confirm'])->assertUnprocessable();
        $box = ['operation_key' => (string) Str::uuid(), 'packaging' => 'box', 'weight_g' => 1350,
            'width_mm' => 180, 'length_mm' => 300, 'height_mm' => 170, 'contents' => [$first => 4, $second => 0]];
        $this->post(route('packing.add', $job), $box)->assertRedirect();
        $this->post(route('packing.add', $job), $box)->assertRedirect();
        $this->postJson(route('packing.add', $job), array_replace($box, ['weight_g' => 1400]))->assertConflict();
        $this->postJson(route('packing.add', $job), array_replace($box, [
            'operation_key' => (string) Str::uuid(), 'contents' => [$first => 2],
        ]))->assertUnprocessable();
        $photo = UploadedFile::fake()->createWithContent('prueba.png', base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+a0uQAAAAASUVORK5CYII='));
        $this->post(route('packing.add', $job), array_replace($box, [
            'operation_key' => (string) Str::uuid(), 'contents' => [$first => 1, $second => 3],
            'weight_g' => 1950, 'evidence' => $photo,
        ]))->assertRedirect();
        [$a, $b] = $station->parcels($job);
        $this->get(route('packing.label', [$job, $a->id]))->assertOk()->assertSee('Bulto interno')->assertSee($a->code)->assertSee('Code 39');
        $this->get(route('packing.evidence', [$job, $b->id]))->assertOk()->assertHeader('Content-Type', 'image/png');
        $this->actingAs($wrong)->get(route('packing.evidence', [$job, $b->id]))->assertNotFound();
        self::assertNull($station->handoffParcel($a->code, $client->id, $warehouse->id));
        $this->actingAs($operator)->post(route('packing.advance', $job), ['action' => 'confirm'])->assertRedirect();
        $dispatch = GoodsDispatch::factory()->for($client)->create([
            'merchandise_request_id' => $order->id, 'status' => GoodsDispatch::STATUS_DRAFT,
        ]);
        $handoff = ['action' => 'handoff', 'dispatch_id' => $dispatch->id];
        $this->post(route('packing.advance', $job), $handoff)->assertRedirect();
        $this->post(route('packing.advance', $job), $handoff)->assertRedirect();
        $this->assertDatabaseCount('packing_parcels', 2);
        $this->assertDatabaseCount('inventory_movements', 0);
        $this->assertDatabaseHas('goods_dispatches', ['id' => $dispatch->id, 'status' => GoodsDispatch::STATUS_DRAFT, 'stock_applied_at' => null]);
        self::assertSame(4, $station->handoffParcel(' '.strtolower($a->code).' ', $client->id, $warehouse->id)['quantity_units']);
        self::assertSame([], $station->handoffParcelsForDispatch($dispatch->id, $client->id, $warehouse->id + 1));
        self::assertSame([4, 4], array_column($station->handoffParcelsForDispatch($dispatch->id, $client->id, $warehouse->id), 'quantity_units'));
    }

    private function fixture(): array
    {
        app(RoleSeeder::class)->run();
        $client = Client::factory()->create(['name' => 'Cliente ficticio']);
        $warehouse = Warehouse::factory()->for($client)->create(['name' => 'Nave de laboratorio']);
        $actors = [];
        foreach ([Role::ADMINISTRACION, Role::ALMACEN] as $role) {
            $actor = User::factory()->withRole(Role::query()->where('slug', $role)->sole())->create();
            OperationalTaskScope::query()->create([
                'client_id' => $client->id, 'warehouse_id' => $warehouse->id, 'user_id' => $actor->id, 'enabled' => true,
            ]);
            $actors[] = $actor;
        }
        $order = MerchandiseRequest::factory()->for($client)->create(['status' => MerchandiseRequest::STATUS_PREPARING]);
        $ids = [];
        foreach (['LAB-01', 'LAB-02'] as $sku) {
            $item = Item::factory()->for($client)->create(['sku' => $sku]);
            $ids[] = $order->lines()->create(['item_id' => $item->id, 'requested_units' => 8, 'units_per_pallet' => 8, 'requested_pallets' => 1])->id;
        }

        return [$client, $warehouse, ...$actors, $order, ...$ids];
    }
}
