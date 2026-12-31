<?php

namespace Tests\Feature;

use App\Http\Middleware\MobileAwareCors;
use App\Http\Middleware\MobileLabRequest;
use App\Models\Client;
use App\Models\Item;
use App\Models\MerchandiseRequest;
use App\Models\OperationalTaskScope;
use App\Models\Role;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Mobile\MobileSessionService;
use App\Services\Stock\PackingStation;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

final class MobilePackingReaderTest extends TestCase
{
    use RefreshDatabase;

    public function test_packing_reads_real_parcels_without_writes_and_enforces_current_scope(): void
    {
        $this->withoutMiddleware([MobileAwareCors::class, MobileLabRequest::class]);
        $this->seed(RoleSeeder::class);
        $client = Client::factory()->create(['active' => true]);
        $warehouse = Warehouse::factory()->for($client)->create(['code' => 'MOB-PACKING-PRIMARY', 'active' => true]);
        $otherWarehouse = Warehouse::factory()->for($client)->create(['code' => 'MOB-PACKING-SECONDARY', 'active' => true]);
        $operator = User::factory()->withRole(Role::query()->where('slug', Role::ALMACEN)->sole())->create();
        $scope = OperationalTaskScope::query()->create([
            'client_id' => $client->id, 'warehouse_id' => $warehouse->id, 'user_id' => $operator->id, 'enabled' => true,
        ]);
        foreach ([$warehouse, $otherWarehouse] as $site) {
            DB::table('packing_profiles')->insert([
                'client_id' => $client->id, 'warehouse_id' => $site->id, 'enabled' => true, 'instructions' => 'Embalaje sintético.',
            ]);
        }
        $order = MerchandiseRequest::factory()->for($client)->create(['status' => MerchandiseRequest::STATUS_PREPARING]);
        $item = Item::factory()->for($client)->create(['sku' => 'MOB-PACKING-FIXTURE']);
        $line = $order->lines()->create([
            'item_id' => $item->id, 'requested_units' => 8, 'units_per_pallet' => 8, 'requested_pallets' => 1,
        ]);
        $station = app(PackingStation::class);
        $job = $station->enqueue($order, $warehouse->id, (string) Str::uuid(), [$line->id => 8]);
        $hidden = $station->enqueue($order, $otherWarehouse->id, (string) Str::uuid(), [$line->id => 3]);
        $station->add($operator, $job, ['packaging' => 'box', 'weight_g' => 50, 'width_mm' => 70,
            'length_mm' => 80, 'height_mm' => 60], [$line->id => 3], (string) Str::uuid(), null);
        $session = app(MobileSessionService::class)->signIn(
            Request::create('https://localhost:18191'), $operator->email, 'password', ['id' => (string) Str::uuid(), 'platform' => 'web'],
        );
        $headers = ['X-Mobile-Revision' => '1', 'Authorization' => 'Bearer '.$session['accessToken']];

        config(['mobile.variant' => 'grouped', 'mobile.packing_read' => false]);
        $this->getJson('/api/mobile/v1/tasks/packing', $headers)->assertNotFound();
        config(['mobile.packing_read' => true]);
        $this->getJson('/api/mobile/v1/me', $headers)->assertOk()->assertJsonFragment(['key' => 'packing.read']);
        $this->getJson('/api/mobile/v1/tasks/packing', $headers)->assertOk()->assertJsonCount(1, 'items')
            ->assertJsonPath('items.0.id', (string) $job)->assertJsonPath('items.0.reference', $order->referenceCode())
            ->assertJsonPath('items.0.parcels', 1);
        $this->getJson('/api/mobile/v1/tasks/packing/'.$job, $headers)->assertOk()
            ->assertJsonPath('remainingUnits', 5)->assertJsonPath('instructions', 'Embalaje sintético.');
        $this->getJson('/api/mobile/v1/tasks/packing/'.$hidden, $headers)->assertNotFound();
        $scope->update(['enabled' => false]);
        $this->getJson('/api/mobile/v1/tasks/packing/'.$job, $headers)->assertForbidden();
        $this->assertDatabaseCount('packing_parcels', 1);
        $this->assertDatabaseCount('inventory_movements', 0);
    }
}
