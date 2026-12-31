<?php

namespace Tests\Feature;

use App\Http\Middleware\MobileAwareCors;
use App\Http\Middleware\MobileLabRequest;
use App\Models\Client;
use App\Models\DispatchManifest;
use App\Models\DispatchTransportService;
use App\Models\GoodsDispatch;
use App\Models\GoodsDispatchLine;
use App\Models\Item;
use App\Models\Location;
use App\Models\OperationalTaskScope;
use App\Models\PdaDevice;
use App\Models\Role;
use App\Models\StockPallet;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\GoodsDispatches\DispatchManifestWorkflow;
use App\Services\Mobile\MobileSessionService;
use App\Services\Stock\LogisticUnits;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;
use Tests\Support\MobileDispatchLoadingLabFixture;
use Tests\TestCase;

final class MobileDispatchLoadingTest extends TestCase
{
    use RefreshDatabase;

    private const PATH = '/api/mobile/v1/tasks/dispatch-loading';

    private Client $client;

    private Warehouse $site;

    private User $actor;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware([MobileAwareCors::class, MobileLabRequest::class]);
        $this->seed(RoleSeeder::class);
        config(['mobile.variant' => 'grouped', 'mobile.dispatch_loading_read' => true, 'deca.dispatch.enabled' => false]);
        $this->client = Client::factory()->create(['active' => true]);
        $this->site = Warehouse::factory()->for($this->client)->create(['active' => true]);
        $this->actor = $this->operator(Role::ALMACEN, $this->site);
        $this->admin = $this->operator(Role::ADMINISTRACION, $this->site);
    }

    public function test_lists_and_pages_real_vehicle_assignments_and_only_checks_the_entered_code(): void
    {
        $first = $this->manifest('LAB-A');
        $second = $this->manifest('LAB-B');
        $this->manifest('LAB-EMPTY');
        [$dispatch, $code] = $this->assign($first);
        $this->assign($first);
        [, $otherCode] = $this->assign($second);

        $this->getJson(self::PATH.$this->pair())->assertUnauthorized();
        $this->authenticate($this->actor);
        $identity = $this->getJson('/api/mobile/v1/me')->assertOk()->json('capabilities');
        $entry = collect($identity)->firstWhere('key', 'dispatch-loading.read');
        $this->assertSame([[
            'clientId' => (string) $this->client->id, 'clientName' => $this->client->name,
            'warehouseId' => (string) $this->site->id, 'warehouseName' => $this->site->name,
        ]], $entry['scopes']);
        $this->getJson(self::PATH.$this->pair(['limit' => 1]))->assertOk()
            ->assertJsonCount(1, 'items')->assertJsonPath('items.0.id', (string) $first->id)->assertJsonPath('items.0.units', 2)
            ->assertJsonPath('items.0.departureDate', '2026-12-30')->assertJsonPath('items.0.status', 'pending')->assertJsonPath('nextPage', 2);
        $this->getJson(self::PATH.$this->pair(['limit' => 1, 'page' => 2]))->assertOk()
            ->assertJsonPath('items.0.id', (string) $second->id)->assertJsonPath('nextPage', null);
        $path = self::PATH.'/'.$first->id;
        $this->getJson($path.'?limit=1')->assertOk()->assertJsonPath('manifest.vehiclePlate', 'LAB-A')
            ->assertJsonPath('manifest.verifiedUnits', 0)->assertJsonCount(1, 'shipments')
            ->assertJsonPath('shipments.0.reference', $dispatch->dispatchNumber())->assertJsonPath('nextPage', 2)
            ->assertDontSee($code)->assertDontSee('registered_by')->assertDontSee('signed_name');
        $this->getJson($path.'?limit=1&page=2')->assertOk()->assertJsonCount(1, 'shipments')->assertJsonPath('nextPage', null);

        $before = $this->snapshot();
        $this->postJson($path.'/lookup', ['code' => ' '.strtolower($code)."\r\n"])->assertOk()
            ->assertExactJson([
                'manifestId' => (string) $first->id, 'shipmentId' => (string) $first->shipments()->oldest('id')->value('id'),
                'dispatchReference' => $dispatch->dispatchNumber(), 'code' => $code, 'kind' => 'matricula',
                'quantityUnits' => 10, 'verified' => false,
            ]);
        $this->postJson($path.'/lookup', ['code' => $otherCode])->assertNotFound()->assertJsonPath('code', 'not_found');
        $this->postJson($path.'/lookup', ['code' => 'MOB-SIN-COINCIDENCIA'])->assertNotFound()->assertJsonPath('code', 'not_found');
        $this->postJson($path.'/lookup', ['code' => $code, 'confirm' => true])->assertUnprocessable();
        $this->getJson(self::PATH.$this->pair(['limit' => 51]))->assertUnprocessable();
        $this->assertSame($before, $this->snapshot());
    }

    public function test_the_projection_distinguishes_existing_pda_verification_from_signing_and_departure(): void
    {
        $manifest = $this->manifest('LAB-C');
        [$dispatch, $first, $batch] = $this->assign($manifest);
        [, $second] = $this->assign($manifest);
        $device = PdaDevice::query()->create([
            'client_id' => $this->client->id, 'warehouse_id' => $this->site->id, 'label' => 'PDA sintética',
            'device_hash' => hash('sha256', (string) Str::uuid()), 'registered_by' => $this->admin->id,
        ]);
        $workflow = app(DispatchManifestWorkflow::class);
        $workflow->scan($manifest, $first, $this->actor, $device);
        $this->authenticate($this->actor);
        $path = self::PATH.'/'.$manifest->id;
        $this->getJson($path)->assertOk()->assertJsonPath('manifest.status', 'loading')->assertJsonPath('manifest.verifiedUnits', 1);
        $this->postJson($path.'/lookup', ['code' => $first])->assertOk()->assertJsonPath('verified', true);
        $this->postJson($path.'/lookup', ['code' => $second])->assertOk()->assertJsonPath('verified', false);

        $workflow->scan($manifest, $second, $this->actor, $device);
        $this->getJson($path)->assertOk()->assertJsonPath('manifest.status', 'verified');
        $workflow->sign($manifest, 'Firma sintética', $this->actor, 'pda');
        $this->getJson($path)->assertOk()->assertJsonPath('manifest.status', 'signed')->assertDontSee('Firma sintética');
        $this->getJson(self::PATH.$this->pair())->assertOk()->assertJsonPath('items', []);
        $this->assertSame(GoodsDispatch::STATUS_PREPARING, $dispatch->fresh()->status);
        $this->assertSame(30, $batch->fresh()->quantity_units);
        $this->assertDatabaseCount('inventory_movements', 0);
        $this->assertDatabaseCount('deca_documents', 0);
    }

    public function test_roles_current_pairs_and_nested_dispatch_ownership_apply_to_every_read(): void
    {
        $manifest = $this->manifest('LAB-LIMIT');
        [, $code] = $this->assign($manifest);
        $path = self::PATH.'/'.$manifest->id;
        $this->authenticate($this->admin);
        $this->getJson('/api/mobile/v1/me')->assertOk()->assertJsonMissing(['key' => 'dispatch-loading.read']);
        $this->getJson($path)->assertForbidden();
        $this->postJson($path.'/lookup', ['code' => $code])->assertForbidden();

        $foreignSite = Warehouse::factory()->for($this->client)->create(['active' => true]);
        $otherActor = $this->operator(Role::ALMACEN, $foreignSite);
        $this->authenticate($otherActor);
        $this->getJson(self::PATH.$this->pair())->assertNotFound();
        $this->getJson($path)->assertNotFound();
        $this->postJson($path.'/lookup', ['code' => $code])->assertNotFound();

        $foreign = GoodsDispatch::factory()->for(Client::factory())->create(['status' => GoodsDispatch::STATUS_PREPARING]);
        $manifest->shipments()->create(['goods_dispatch_id' => $foreign->id, 'assigned_by' => $this->admin->id, 'previous_transport' => []])
            ->units()->create(['code' => 'MOB-CLIENTE-AJENO', 'kind' => 'bulto', 'source_reference' => 'packing-parcel:999', 'quantity_units' => 15]);
        $this->authenticate($this->actor);
        $this->getJson($path)->assertOk()->assertJsonPath('manifest.units', 1)->assertJsonCount(1, 'shipments')
            ->assertDontSee($foreign->dispatchNumber());
        $this->postJson($path.'/lookup', ['code' => 'MOB-CLIENTE-AJENO'])->assertNotFound();

        config(['mobile.dispatch_loading_read' => false]);
        $this->getJson('/api/mobile/v1/me')->assertOk()->assertJsonMissing(['key' => 'dispatch-loading.read']);
        $this->getJson($path)->assertNotFound();
        config(['mobile.dispatch_loading_read' => true]);
        OperationalTaskScope::query()->where('user_id', $this->actor->id)->update(['enabled' => false]);
        $this->getJson($path)->assertForbidden();
        $this->postJson($path.'/lookup', ['code' => $code])->assertForbidden();
    }

    public function test_the_window_fixture_audits_pending_and_verified_codes_and_retires_access(): void
    {
        $this->client->update(['code' => 'MOB-AURORA']);
        $this->actor->update(['email' => 'almacen@mobile-lab.test']);
        $this->admin->update(['email' => 'administracion@mobile-lab.test']);
        $this->operator(Role::ALMACEN, $this->site)->update(['email' => 'almacen2@mobile-lab.test']);
        $fixture = new MobileDispatchLoadingLabFixture('RL30DEC32F8');
        $manifest = $fixture->seed();
        $this->authenticate($this->actor);
        $path = self::PATH.'/'.$manifest['dispatchLoadingId'];
        $this->getJson($path.'?limit=1')->assertOk()->assertJsonPath('manifest.units', 2)->assertJsonPath('manifest.verifiedUnits', 1)
            ->assertJsonPath('manifest.status', 'loading')->assertJsonPath('nextPage', 2);
        $this->getJson($path.'?limit=1&page=2')->assertOk()->assertJsonPath('shipments.0.reference', $manifest['dispatchLoadingReference']);
        $this->postJson($path.'/lookup', ['code' => $manifest['dispatchLoadingPendingCode']])->assertOk()->assertJsonPath('kind', 'bulto')
            ->assertJsonPath('quantityUnits', 5)->assertJsonPath('verified', false);
        $this->postJson($path.'/lookup', ['code' => $manifest['dispatchLoadingVerifiedCode']])->assertOk()->assertJsonPath('kind', 'matricula')
            ->assertJsonPath('quantityUnits', 10)->assertJsonPath('verified', true);
        $this->postJson($path.'/lookup', ['code' => $manifest['dispatchLoadingOtherCode']])->assertNotFound();
        $this->assertSame([
            'dispatchLoadingManifests' => 2, 'dispatchLoadingUnits' => 3, 'dispatchLoadingPreviouslyVerified' => 1,
            'dispatchLoadingPendingParcels' => 1, 'dispatchLoadingPdaWrites' => 0, 'dispatchLoadingStockWrites' => 0, 'dispatchLoadingDepartures' => 0,
        ], $fixture->audit($manifest['dispatchLoadingAuditSha256']));

        DB::table('dispatch_manifest_units')->where('code', $manifest['dispatchLoadingPendingCode'])->update(['verified_at' => now()]);
        try {
            $fixture->audit($manifest['dispatchLoadingAuditSha256']);
            $this->fail('La auditoría debía detectar la alteración de una lectura.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('Cambió la cohorte sintética de carga', $exception->getMessage());
        }
        $this->assertSame(['dispatchLoadingScopesRetired' => 4, 'dispatchLoadingDevicesRevoked' => 1], $fixture->close());
        $this->assertSame(['dispatchLoadingScopesRetired' => 0, 'dispatchLoadingDevicesRevoked' => 0], $fixture->close());
        $this->getJson($path)->assertNotFound();
    }

    private function pair(array $more = []): string
    {
        return '?'.http_build_query(['clientId' => $this->client->id, 'warehouseId' => $this->site->id] + $more);
    }

    private function manifest(string $plate): DispatchManifest
    {
        $service = DispatchTransportService::query()->create([
            'client_id' => $this->client->id, 'warehouse_id' => $this->site->id, 'mode' => 'subcontracted',
            'carrier_name' => 'Agencia ficticia', 'carrier_tax_id' => 'MOB-LAB', 'service' => 'Regional', 'zone' => 'Muelle sintético',
            'timezone' => 'Europe/Madrid', 'cutoff_time' => '16:00', 'working_days' => [1, 2, 3, 4, 5], 'holidays' => [],
        ]);

        return DispatchManifest::query()->create([
            'transport_service_id' => $service->id, 'client_id' => $this->client->id, 'warehouse_id' => $this->site->id,
            'departure_date' => '2026-12-30', 'cutoff_at' => $service->cutoffFor('2026-12-30'),
            'vehicle_type' => 'rigid', 'vehicle_plate' => $plate, 'created_by' => $this->admin->id,
        ]);
    }

    private function assign(DispatchManifest $manifest): array
    {
        $dispatch = GoodsDispatch::factory()->for($this->client)->create(['status' => GoodsDispatch::STATUS_PREPARING]);
        $item = Item::factory()->for($this->client)->create(['units_per_pallet' => 10]);
        $location = Location::factory()->for($this->site)->create(['code' => 'MOB-CARGA-'.$dispatch->id]);
        $batch = StockPallet::factory()->for($item)->for($this->client)->for($location)->create([
            'lot' => 'MOB-CARGA', 'units_per_pallet' => 10, 'quantity_units' => 30, 'peak_1' => 0,
        ]);
        $line = GoodsDispatchLine::factory()->for($dispatch, 'dispatch')->create([
            'item_id' => $item->id, 'stock_pallet_id' => $batch->id, 'sku' => $item->sku, 'lot' => $batch->lot,
            'pallets' => 1, 'requested_pallets' => 1, 'requested_units' => 10, 'units_per_pallet' => 10, 'loaded_pallets' => 1,
            'confirmed_at' => now(), 'confirmed_by' => $this->actor->id,
        ]);
        $code = app(LogisticUnits::class)->issue($batch, 0, [], (string) Str::uuid(), $this->actor)->code;
        $line->allocations()->create([
            'stock_pallet_id' => $batch->id, 'lot' => $batch->lot, 'units_per_pallet' => 10,
            'loaded_pallets' => 1, 'loaded_partial_units' => 0, 'logistic_unit_codes' => [$code],
        ]);
        app(DispatchManifestWorkflow::class)->assign($manifest, $dispatch->id, $this->admin, '80.250');

        return [$dispatch, $code, $batch];
    }

    private function operator(string $role, Warehouse $warehouse): User
    {
        $actor = User::factory()->withRole(Role::query()->where('slug', $role)->sole())->create();
        OperationalTaskScope::query()->create(['user_id' => $actor->id, 'client_id' => $this->client->id, 'warehouse_id' => $warehouse->id, 'enabled' => true]);

        return $actor;
    }

    private function authenticate(User $actor): void
    {
        $session = app(MobileSessionService::class)->signIn(
            Request::create('https://localhost:18191'), $actor->email, 'password',
            ['id' => (string) Str::uuid(), 'platform' => 'web'],
        );
        $this->withToken($session['accessToken']);
    }

    private function snapshot(): string
    {
        $tables = ['dispatch_manifests', 'dispatch_manifest_shipments', 'dispatch_manifest_units', 'goods_dispatches',
            'goods_dispatch_lines', 'stock_pallets', 'stock_reservations', 'inventory_movements', 'deca_documents', 'audit_logs'];

        return json_encode(array_map(fn (string $table) => DB::table($table)->orderBy('id')->get(), $tables), JSON_THROW_ON_ERROR);
    }
}
