<?php

namespace Tests\Feature;

use App\Http\Middleware\MobileAwareCors;
use App\Http\Middleware\MobileLabRequest;
use App\Models\Client;
use App\Models\GoodsDispatch;
use App\Models\GoodsDispatchLine;
use App\Models\Item;
use App\Models\Role;
use App\Models\User;
use App\Services\Mobile\MobileSessionService;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Tests\TestCase;

final class MobileShipmentDetailTest extends TestCase
{
    use RefreshDatabase;

    public function test_detail_matches_the_list_scope_and_exposes_only_accredited_goods_and_dates(): void
    {
        $this->seed(RoleSeeder::class);
        $this->withoutMiddleware([MobileAwareCors::class, MobileLabRequest::class]);
        $own = Client::factory()->create(['active' => true]);
        $other = Client::factory()->create(['active' => true]);
        $owner = User::factory()->withRole(Role::query()->where('slug', Role::CLIENTE)->sole())->create([
            'client_id' => $own->id, 'active' => true,
        ]);
        $shipment = GoodsDispatch::factory()->for($own)->create([
            'status' => GoodsDispatch::STATUS_SENT, 'sent_at' => '2026-12-30 12:31:00', 'notes' => 'NOTA-INTERNA-CABECERA',
        ]);
        $outside = GoodsDispatch::factory()->for($other)->create(['status' => GoodsDispatch::STATUS_SENT]);
        $draft = GoodsDispatch::factory()->for($own)->create();
        $item = Item::factory()->for($own)->create();
        GoodsDispatchLine::factory()->for($shipment, 'dispatch')->for($item)->create([
            'sku' => 'INT-01', 'lot' => 'SINTETICO-7', 'units_per_pallet' => 12, 'loaded_pallets' => 1,
            'loaded_partial_units' => 4, 'loading_notes' => 'NOTA-INTERNA-LINEA',
        ]);
        GoodsDispatchLine::factory()->for($shipment, 'dispatch')->for($item)->create(['sku' => 'INT-02']);
        GoodsDispatchLine::factory()->for($shipment, 'dispatch')->for(Item::factory()->for($other), 'item')
            ->create(['sku' => 'SKU-AJENO']);
        $session = app(MobileSessionService::class)->signIn(
            Request::create('/api/mobile/v1/auth/sessions', 'POST'), $owner->email, 'password',
            ['id' => (string) Str::uuid(), 'platform' => 'web'],
        );
        $this->withToken($session['accessToken']);
        $path = '/api/mobile/v1/shipments/expedicion-';

        $this->getJson('/api/mobile/v1/me')->assertOk()->assertJsonFragment(['key' => 'shipments.detail']);
        $this->getJson('/api/mobile/v1/shipments')->assertOk()->assertJsonCount(1, 'items');
        $this->getJson($path.$shipment->id.'?limit=1')->assertOk()
            ->assertJsonPath('shipment.id', 'expedicion-'.$shipment->id)
            ->assertJsonPath('shipment.status', GoodsDispatch::STATUS_SENT)
            ->assertJsonPath('shipment.deliveredAt', null)
            ->assertJsonCount(1, 'items')->assertJsonPath('items.0.sku', 'INT-01')
            ->assertJsonPath('items.0.lot', 'SINTETICO-7')->assertJsonPath('items.0.loadedUnits', 16)
            ->assertJsonPath('nextPage', 2)->assertDontSee('NOTA-INTERNA');
        $this->getJson($path.$shipment->id.'?limit=1&page=2')->assertOk()
            ->assertJsonCount(1, 'items')->assertJsonPath('items.0.sku', 'INT-02')
            ->assertJsonPath('items.0.loadedUnits', null)->assertJsonPath('nextPage', null)->assertDontSee('SKU-AJENO');
        $this->getJson($path.$outside->id)->assertNotFound();
        $this->getJson($path.$draft->id)->assertNotFound();
        $this->assertDatabaseCount('inventory_movements', 0);
    }
}
