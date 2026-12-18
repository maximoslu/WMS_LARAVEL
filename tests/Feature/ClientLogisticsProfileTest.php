<?php

namespace Tests\Feature;

use App\Enums\MerchandiseManagementMode;
use App\Enums\StockRotationPolicy;
use App\Models\AuditLog;
use App\Models\Client;
use App\Models\GoodsDispatch;
use App\Models\GoodsDispatchLine;
use App\Models\Item;
use App\Models\Location;
use App\Models\MerchandiseRequest;
use App\Models\OperationalTaskScope;
use App\Models\Role;
use App\Models\StockPallet;
use App\Models\StockReservation;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\GoodsDispatches\GoodsDispatchWorkflowService;
use App\Services\Logistics\ClientLogisticsProfile;
use App\Services\Logistics\PalletPreparationAuthorization;
use App\Services\Logistics\PreparationQuantity;
use App\Services\Stock\LogisticUnits;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

final class ClientLogisticsProfileTest extends TestCase
{
    use RefreshDatabase;

    public function test_matrix_reuses_historical_modes_override_hueco_and_traceability(): void
    {
        $profiles = app(ClientLogisticsProfile::class);
        $laboratory = Client::factory()->create(['merchandise_management_mode' => MerchandiseManagementMode::Units]);
        $warehouse = Warehouse::factory()->for($laboratory)->create();
        $hueco = Location::factory()->for($warehouse)->create(['zone' => 'Z-A', 'position' => '01']);
        $item = Item::factory()->for($laboratory)->create([
            'default_location_id' => $hueco->id, 'lot' => 'LOTE-LAB', 'catalog' => ['shelf_life' => ['serial' => 'required']],
        ]);
        $matrix = $profiles->resolve($laboratory, $item, $warehouse);
        $this->assertSame('units', $matrix['merchandise']['mode']);
        $this->assertSame($hueco->id, $matrix['storage']['default_location_id']);
        $this->assertSame('required', $matrix['traceability']['shelf_life']['serial']);
        $this->assertNull($matrix['preparation']);
        $this->assertNull($matrix['capabilities']['waves']);
        $this->assertFalse($matrix['capabilities']['packing_profile_enabled']);
        $this->assertFalse($matrix['capabilities']['guided_picking_lab']);
        $this->assertFalse($matrix['capabilities']['integrations_lab']);

        config(['wms.picking_laboratory' => true]);
        DB::table('packing_profiles')->insert([
            'client_id' => $laboratory->id, 'warehouse_id' => $warehouse->id, 'enabled' => true,
        ]);
        $advanced = $profiles->resolve($laboratory, $item, $warehouse);
        $this->assertTrue($advanced['capabilities']['guided_picking_lab']);
        $this->assertTrue($advanced['capabilities']['packing_profile_enabled']);
        $this->assertNull($advanced['capabilities']['waves']);

        $mixed = Client::factory()->create(['merchandise_management_mode' => MerchandiseManagementMode::UnitsAndPallets]);
        $this->assertSame('units_and_pallets', $profiles->resolve($mixed)['merchandise']['mode']);
        $item->update(['merchandise_management_mode' => MerchandiseManagementMode::Pallets]);
        $this->assertSame('pallets', $profiles->resolve($laboratory, $item)['merchandise']['mode']);
        $laboratory->update(['stock_rotation_policy' => StockRotationPolicy::cases()[0]]);
        $this->assertNotSame($matrix['version'], $profiles->resolve($laboratory, $item, $warehouse)['version']);
        $this->assertNull($profiles->resolve($mixed)['preparation']);
        $this->assertNotSame($laboratory->id, $mixed->id);
    }

    public function test_edit_keeps_legacy_values_and_requires_admin_and_compatible_rule(): void
    {
        $this->withoutVite();
        $client = Client::factory()->create(['merchandise_management_mode' => MerchandiseManagementMode::Units]);
        $role = Role::factory()->create(['slug' => Role::ADMINISTRACION, 'level' => Role::defaultLevelFor(Role::ADMINISTRACION)]);
        $admin = User::factory()->for($role)->create(['client_id' => null]);
        $other = User::factory()->for($role)->create(['client_id' => Client::factory()->create()->id]);
        $payload = ['name' => $client->name, 'code' => $client->code, 'active' => true];
        $this->actingAs($other)->put(route('clients.update', $client), $payload)->assertForbidden();
        $this->actingAs($admin)->get(route('clients.create'))->assertOk()->assertSee('Perfil logístico');
        $this->put(route('clients.update', $client), $payload + [
            'logistics_preparation' => ['rule' => 'round_up', 'allow_fractioning' => false, 'max_difference_units' => 1000],
        ])->assertSessionHasErrors('logistics_preparation.rule');
        $this->put(route('clients.update', $client), $payload)->assertSessionHasNoErrors();
        $this->assertNull($client->fresh()->logistics_preparation);
        $this->assertSame(MerchandiseManagementMode::Units, $client->fresh()->merchandise_management_mode);
        $this->put(route('clients.update', $client), $payload + [
            'merchandise_management_mode' => 'pallets',
            'logistics_preparation' => ['rule' => 'round_down', 'allow_fractioning' => false, 'max_difference_units' => 1000],
        ])->assertSessionHasNoErrors();
        $this->assertSame('round_down', $client->fresh()->logistics_preparation['rule']);
        $this->assertDatabaseHas('audit_logs', ['event' => 'client_updated', 'client_id' => $client->id]);
    }

    public function test_client_form_distinguishes_legacy_defaults_and_laboratory_modules(): void
    {
        $this->withoutVite();
        $role = Role::factory()->create(['slug' => Role::ADMINISTRACION, 'level' => Role::defaultLevelFor(Role::ADMINISTRACION)]);
        $admin = User::factory()->for($role)->create(['client_id' => null]);

        $this->actingAs($admin)->get(route('clients.create'))
            ->assertOk()
            ->assertSee('Vista previa al guardar')
            ->assertSee('Operativa actual')
            ->assertSee('Por palés')
            ->assertSee('Sin activar para el cliente.')
            ->assertSee('El correo del pedido va sin ese adjunto.')
            ->assertSee('Módulos y dependencias')
            ->assertViewHas('logisticsCapabilities', fn (array $modules): bool => $modules['traditional']
                && ! $modules['stock_reservations'] && ! $modules['waves_available']);

        $payload = [
            'name' => 'Cliente tradicional de aceptación', 'client_code' => 'U15-TRAD',
            'active' => true, 'merchandise_management_mode' => 'units',
        ];
        $invalid = ['logistics_preparation' => ['rule' => 'round_up', 'allow_fractioning' => false, 'max_difference_units' => 1000]];
        $this->from(route('clients.create'))->post(route('clients.store'), $payload + $invalid)
            ->assertRedirect(route('clients.create'))
            ->assertSessionHasErrors('logistics_preparation.rule')
            ->assertSessionHasInput('client_code', 'U15-TRAD')
            ->assertSessionMissing('_old_input.code');

        $this->post(route('clients.store'), $payload + [
            'logistics_preparation' => ['rule' => 'legacy', 'allow_fractioning' => false],
        ])->assertRedirect(route('clients.index'))->assertSessionHasNoErrors();

        $client = Client::query()->where('code', 'U15-TRAD')->sole();
        $this->assertNull($client->logistics_preparation);
        $this->assertNull($client->stock_reservations_enabled_at);

        $edit = route('clients.edit', $client);
        $this->from($edit)->put(route('clients.update', $client), array_replace($payload, ['client_code' => 'U15-TRAD-EDIT']) + $invalid)
            ->assertRedirect($edit)
            ->assertSessionHasErrors('logistics_preparation.rule')
            ->assertSessionHasInput('client_code', 'U15-TRAD-EDIT')
            ->assertSessionMissing('_old_input.code');
        $this->assertSame('U15-TRAD', $client->fresh()->code);

        $this->get($edit)->assertOk()
            ->assertSee('data-client-summary="mode">Por unidades', false)
            ->assertSee('data-client-summary="rule">Redondeo superior autorizado', false)
            ->assertSee('Una regla de palés no es compatible con un cliente exclusivamente por unidades.');

        config(['wms.picking_laboratory' => true, 'wms.picking_waves_laboratory' => true]);
        $this->get($edit)
            ->assertOk()
            ->assertSee('Disponible en laboratorio')
            ->assertViewHas('logisticsCapabilities', fn (array $modules): bool => $modules['waves_available']
                && ! $modules['stock_reservations']);

        $outside = User::factory()->for($role)->for(Client::factory())->create();
        $this->actingAs($outside)->get(route('clients.edit', $client))->assertForbidden();
    }

    public function test_delivery_authorizes_reserves_and_dispatches_two_approved_pallets(): void
    {
        $client = Client::factory()->create([
            'merchandise_management_mode' => MerchandiseManagementMode::Pallets,
            'logistics_preparation' => ['rule' => 'round_up', 'allow_fractioning' => false, 'max_difference_units' => 1000],
        ]);
        $client->forceFill(['stock_reservations_enabled_at' => now()])->save();
        $item = Item::factory()->for($client)->create(['units_per_pallet' => 5000]);
        $warehouse = Warehouse::factory()->for($client)->create();
        $location = Location::factory()->for($warehouse)->create();
        $role = Role::factory()->create(['slug' => Role::ADMINISTRACION, 'level' => Role::defaultLevelFor(Role::ADMINISTRACION)]);
        $staff = User::factory()->for($role)->create(['client_id' => null]);
        OperationalTaskScope::query()->create([
            'user_id' => $staff->id, 'client_id' => $client->id, 'warehouse_id' => $warehouse->id, 'enabled' => true,
        ]);
        $batch = StockPallet::factory()->for($item)->for($location)->create([
            'lot' => 'LOTE-DELIVERY-DEMO', 'quantity_units' => 10000, 'units_per_pallet' => 5000,
            'full_pallets' => 2, 'peak_1' => 0, 'peak_2' => 0,
        ]);
        $order = MerchandiseRequest::factory()->for($client)->create(['status' => MerchandiseRequest::STATUS_PENDING]);
        $line = $order->lines()->create([
            'item_id' => $item->id, 'lot' => $batch->lot, 'units_per_pallet' => 5000,
            'requested_pallets' => 2, 'requested_units' => 10000, 'required_units' => 9000,
        ]);
        $units = app(LogisticUnits::class);
        $one = $units->issue($batch, 0, [], (string) Str::uuid(), $staff);
        $two = $units->issue($batch, 0, [], (string) Str::uuid(), $staff);
        $codes = [$one->code, $two->code];
        $service = app(PalletPreparationAuthorization::class);
        $authorization = [
            'line_id' => $line->id, 'warehouse_id' => $warehouse->id, 'pallet_codes' => implode(' ', $codes),
            'reason' => 'Entrega completa pactada', 'operation_key' => (string) Str::uuid(),
        ];
        $url = route('merchandise-requests.logistics-preparation.store', $order);
        $this->actingAs($staff)->postJson($url, array_replace($authorization, ['pallet_codes' => $one->code]))
            ->assertUnprocessable()->assertJsonValidationErrors('pallet_codes');
        $this->assertNull($line->fresh()->logistics_authorization);
        $this->assertSame(0, StockReservation::count());
        $this->post($url, $authorization)->assertSessionHasNoErrors();
        $this->post($url, $authorization)->assertSessionHasNoErrors();
        $snapshot = $line->fresh()->logistics_authorization;
        $this->assertSame(9000, $snapshot['requested_units']);
        $this->assertSame(10000, $snapshot['authorized_units']);
        $this->assertSame(2, $snapshot['whole_pallets']);
        $authorized = AuditLog::query()->where('event', 'logistics_preparation_authorized')
            ->where('client_id', $client->id)->sole();
        $this->assertSame($staff->id, $authorized->user_id);
        $this->assertSame('Entrega completa pactada', $authorized->new_values['reason']);
        $this->assertSame(1000, $authorized->new_values['difference_units']);
        $this->assertSame(10000, (int) StockReservation::query()->active()->sum('remaining_units'));
        $this->assertSame(10000, (int) $batch->fresh()->quantity_units);
        $this->assertSame(0, $service->dispatchedUnits($line));
        $client->update(['logistics_preparation' => null]);
        $this->assertSame('round_up', $line->fresh()->logistics_authorization['rule']);

        $dispatch = GoodsDispatch::factory()->for($client)->create([
            'merchandise_request_id' => $order->id, 'status' => GoodsDispatch::STATUS_SENT,
        ]);
        $outgoing = GoodsDispatchLine::factory()->for($dispatch, 'dispatch')->create([
            'line_type' => 'pallet', 'item_id' => $item->id, 'source_request_line_id' => $line->id,
            'confirmed_at' => now(), 'lot' => $batch->lot, 'units_per_pallet' => 5000,
        ]);
        $outgoing->allocations()->create([
            'stock_pallet_id' => $batch->id, 'lot' => $batch->lot, 'units_per_pallet' => 5000,
            'loaded_pallets' => 2, 'loaded_partial_units' => 0, 'logistic_unit_codes' => $codes,
        ]);
        $this->assertTrue(app(GoodsDispatchWorkflowService::class)->applyMissingStock($dispatch));
        $this->assertSame(10000, $service->dispatchedUnits($line));
        $this->assertSame(0, (int) StockReservation::query()->active()->sum('remaining_units'));
        $this->assertSame(0, (int) $batch->fresh()->quantity_units);
        $this->assertSame(0, app(PreparationQuantity::class)->plan(
            app(ClientLogisticsProfile::class)->resolve($client->fresh(), $item), 9000,
        )['difference_units']);
    }

    public function test_rounding_beyond_tolerance_is_rejected(): void
    {
        $this->expectException(ValidationException::class);
        app(PreparationQuantity::class)->plan([
            'merchandise' => ['mode' => 'pallets', 'units_per_pallet' => 5000],
            'preparation' => ['rule' => 'round_up', 'allow_fractioning' => false, 'max_difference_units' => 999],
            'version' => 'lab',
        ], 9000);
    }
}
