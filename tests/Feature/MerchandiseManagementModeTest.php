<?php

namespace Tests\Feature;

use App\Enums\MerchandiseManagementMode;
use App\Models\AuditLog;
use App\Models\Client;
use App\Models\Item;
use App\Models\Role;
use App\Models\StockPallet;
use App\Models\User;
use App\Services\Stock\CiAutoUnitConversionPlan;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class MerchandiseManagementModeTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->seed(RoleSeeder::class);
    }

    public function test_administration_configures_default_and_item_exceptions_with_audit(): void
    {
        $client = Client::factory()->create();
        $this->assertSame(MerchandiseManagementMode::Pallets, $client->fresh()->merchandise_management_mode);

        $this->actingAs($this->user(Role::ADMINISTRACION))
            ->get(route('clients.edit', $client))
            ->assertOk()
            ->assertSeeText('Modalidad de gestión de mercancía')
            ->assertSeeText('Por palés')
            ->assertSeeText('Por unidades')
            ->assertSeeText('Por unidades y palés');

        $this->put(route('clients.update', $client), [
            'name' => $client->name, 'code' => $client->code, 'active' => '1',
            'merchandise_management_mode' => 'units_and_pallets',
        ])->assertSessionHasNoErrors();

        $item = Item::factory()->for($client)->create();
        $payload = ['client_id' => $client->id, 'sku' => $item->sku, 'description' => $item->description, 'status' => Item::STATUS_ACTIVE];
        $this->put(route('items.update', $item), $payload + [
            'merchandise_management_mode' => 'units',
        ])->assertSessionHasNoErrors();
        $this->assertSame(MerchandiseManagementMode::Units, $item->fresh()->effectiveMerchandiseManagementMode());
        $this->assertSame(0, $item->fresh()->units_per_pallet);

        $this->put(route('items.update', $item), $payload + ['merchandise_management_mode' => ''])
            ->assertSessionHasNoErrors();
        $this->assertSame(MerchandiseManagementMode::UnitsAndPallets, $item->fresh()->effectiveMerchandiseManagementMode());

        $this->assertSame('units', AuditLog::query()->where('event', 'item_updated')->orderBy('id')->firstOrFail()->new_values['merchandise_management_mode']);
        $this->assertSame('units_and_pallets', AuditLog::query()->where('event', 'client_updated')->sole()->new_values['merchandise_management_mode']);
    }

    public function test_warehouse_cannot_override_modes_and_legacy_items_still_require_a_quantity_per_pallet(): void
    {
        $client = Client::factory()->create();
        $item = Item::factory()->for($client)->create();
        $payload = ['client_id' => $client->id, 'sku' => $item->sku, 'description' => $item->description, 'status' => Item::STATUS_ACTIVE];
        $this->actingAs($this->user(Role::ALMACEN))->put(route('items.update', $item), $payload + [
            'units_per_pallet' => 10,
            'merchandise_management_mode' => 'units',
        ])->assertForbidden();
        $this->put(route('clients.update', $client), [
            'name' => $client->name, 'code' => $client->code, 'merchandise_management_mode' => 'units',
        ])->assertForbidden();
        $this->put(route('items.update', $item), $payload)->assertSessionHasErrors('units_per_pallet');
    }

    public function test_preview_preserves_actual_quantities_and_occupancy_and_flags_contradictory_rows(): void
    {
        $client = Client::factory()->create(['code' => 'TESTAUTO']);
        $item = Item::factory()->for($client)->create(['sku' => 'P001', 'units_per_pallet' => 99]);

        $first = StockPallet::factory()->for($client)->for($item)->create([
            'lot' => 'LOTE A',
            'quantity_units' => 150,
            'units_per_pallet' => 10,
            'warehouse_pallets' => 15,
        ]);
        $variable = StockPallet::factory()->for($client)->for($item)->create([
            'lot' => 'LOTE B',
            'quantity_units' => 17,
            'units_per_pallet' => 7,
            'peak_1' => 3,
            'warehouse_pallets' => 3,
        ]);
        $bad = StockPallet::factory()->for($client)->for($item)->create([
            'lot' => 'LOTE C',
            'quantity_units' => 9,
            'units_per_pallet' => 9,
            'warehouse_pallets' => 1,
        ]);
        DB::table('stock_pallets')->where('id', $bad->id)->update(['full_pallets' => 2]);

        $excluded = Item::factory()->for($client)->create(['sku' => 'N001']);
        StockPallet::factory()->for($client)->for($excluded)->create();
        $other = Item::factory()->create(['sku' => 'P001']);
        StockPallet::factory()->for($other->client)->for($other)->create();

        $before = DB::table('stock_pallets')->orderBy('id')->get()->toArray();
        $this->artisan('wms:ciauto-units:inspect', ['client' => $client->id, 'code' => 'WRONG'])->assertExitCode(2);
        $plan = app(CiAutoUnitConversionPlan::class)->inspect($client->id, 'TESTAUTO');
        $rows = collect($plan['batches'])->keyBy('batch_id');
        $this->assertSame(150, $rows[$first->id]['units_after']);
        $this->assertSame(15, $rows[$first->id]['full_pallets']);
        $this->assertSame([1 => 3], $rows[$variable->id]['peaks']);
        $this->assertNotNull($rows[$bad->id]['blocked_reason']);
        $this->assertSame(3, $plan['totals']['batches']);
        $this->assertSame(176, $plan['totals']['units_before']);
        $this->assertSame(176, $plan['totals']['units_after']);
        $this->assertSame(19, $plan['totals']['warehouse_pallets']);
        $this->assertSame($plan['fingerprint'], app(CiAutoUnitConversionPlan::class)->inspect($client->id, 'TESTAUTO')['fingerprint']);
        $this->assertEquals($before, DB::table('stock_pallets')->orderBy('id')->get()->toArray());
        $this->assertDatabaseCount('inventory_movements', 0);
    }

    private function user(string $role): User
    {
        return User::factory()->create(['role_id' => Role::query()->where('slug', $role)->sole()->id]);
    }
}
