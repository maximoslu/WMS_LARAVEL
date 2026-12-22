<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\Item;
use App\Models\Location;
use App\Models\OperationalTaskScope;
use App\Models\Role;
use App\Models\StockPallet;
use App\Models\User;
use App\Models\Warehouse;
use App\Models\WarehousePlanRevision;
use App\Services\Locations\LocationPurgeService;
use App\Services\WarehouseVisual\DesignerCodes;
use App\Services\WarehouseVisual\DesignerGeometry;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

final class WarehouseDesignerTest extends TestCase
{
    use RefreshDatabase;

    public function test_three_racks_publish_45_slots_and_preserve_an_occupied_location_and_the_stock_tables(): void
    {
        [$admin, $site] = $this->fixture();
        $existing = Location::factory()->for($site)->create(['code' => 'N23-01-I-R01-01-01']);
        $item = Item::factory()->create(['client_id' => $site->client_id]);
        StockPallet::factory()->for($item)->create(['location_id' => $existing->id, 'quantity_units' => 80]);
        $before = $this->stockState();
        $document = $this->sample();
        $this->actingAs($admin)->get(route('warehouse-designer.show', $site->id))->assertOk()->assertSee('Diseñador de nave');
        $this->postJson($this->route('save', $site), ['version' => 0, 'document' => $document])->assertCreated();
        $this->assertDatabaseCount('locations', 1);
        $this->postJson($this->route('save', $site), ['version' => 0, 'document' => $document])->assertConflict();
        $this->getJson($this->route('state', $site))->assertOk()->assertJsonPath('version', 1)
            ->assertJsonPath('document.height', 7000)->assertJsonCount(18, 'document.objects');
        $conflict = $this->postJson($this->route('preview', $site), ['document' => $document])->assertOk()
            ->assertJsonCount(44, 'new')->assertJsonCount(1, 'conflicts')
            ->assertJsonPath('conflicts.0.location_id', $existing->id)->json();
        $this->postJson($this->route('publish', $site), ['version' => 1, 'token' => $conflict['token'], 'confirmed' => true])->assertUnprocessable();
        $document['links'][] = ['key' => 'r1:1:1:1', 'location_id' => $existing->id];
        $this->postJson($this->route('save', $site), ['version' => 1, 'document' => $document])->assertCreated();
        $review = $this->postJson($this->route('preview', $site), ['document' => $document])->assertOk()
            ->assertJsonCount(44, 'new')->assertJsonCount(1, 'linked')->assertJsonCount(1, 'occupied')
            ->assertJsonCount(0, 'conflicts')->assertJsonCount(63, 'geometry.features')->json();
        $this->postJson($this->route('publish', $site), ['version' => 2, 'token' => $review['token']])->assertUnprocessable();
        $this->postJson($this->route('publish', $site), ['version' => 2, 'token' => str_repeat('0', 64), 'confirmed' => true])->assertConflict();
        $published = $this->postJson($this->route('publish', $site), ['version' => 2, 'token' => $review['token'], 'confirmed' => true])
            ->assertOk()->assertJsonPath('created', 44)->assertJsonPath('published_version', 1)->json();
        $this->assertSame(45, $site->locations()->count());
        $this->assertSame($existing->id, $site->locations()->where('code', $existing->code)->value('id'));
        $this->assertSame($before, $this->stockState());
        $this->getJson(route('warehouse-visual.map', $site->id))->assertOk()->assertJsonCount(63, 'geometry.features')
            ->assertJsonPath('occupancy.'.$existing->id.'.state', 'occupied')
            ->assertJsonPath('occupancy.'.$existing->id.'.units', 80)->assertJsonCount(0, 'scenarios');
        $this->get(route('warehouse-designer.label', [$site->id, $existing->id]))->assertOk()->assertSee('Code 39: '.$existing->code);

        $this->postJson($this->route('preview', $site), ['document' => $published['document']])->assertOk()
            ->assertJsonCount(0, 'new')->assertJsonPath('already_published', true);
        $moved = $published['document'];
        $moved['objects'][15]['y'] += 1000;
        $this->postJson($this->route('preview', $site), ['document' => $moved])->assertOk()
            ->assertJsonCount(15, 'modified')->assertJsonCount(1, 'occupied');

        $document = $published['document'];
        $document['objects'] = array_values(array_filter($document['objects'], fn ($obj) => $obj['id'] !== 'r1'));
        $document['links'] = array_values(array_filter($document['links'], fn ($link) => ! str_starts_with($link['key'], 'r1:')));
        $this->postJson($this->route('save', $site), ['version' => 3, 'document' => $document])->assertCreated();
        $remove = $this->postJson($this->route('preview', $site), ['document' => $document])->assertOk()
            ->assertJsonCount(15, 'detached')->assertJsonPath('conflicts.0.location_id', $existing->id)->json();
        $this->postJson($this->route('publish', $site), ['version' => 4, 'token' => $remove['token'], 'confirmed' => true])->assertUnprocessable();
        $this->assertDatabaseCount('locations', 45);
        $this->assertSame($before, $this->stockState());
    }

    public function test_roles_draft_visibility_and_private_asset_scope_are_enforced(): void
    {
        [$admin, $site] = $this->fixture();
        Storage::fake('local');
        $document = $this->sample();
        $this->actingAs($admin);
        $content = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+a0bgAAAAASUVORK5CYII=');
        $asset = $this->postJson($this->route('upload', $site), [
            'plan' => UploadedFile::fake()->createWithContent('plano.png', $content),
        ])->assertCreated()->assertJsonPath('kind', 'png')->json('asset');
        $document['background'] = ['asset' => $asset, 'x' => 500, 'y' => 1000, 'width' => 8000, 'depth' => 16000,
            'opacity' => 63, 'visible' => true, 'locked' => true];
        $this->postJson($this->route('save', $site), ['version' => 0, 'document' => $document])->assertCreated();
        $loaded = $this->getJson($this->route('state', $site))->assertOk();
        foreach ($document['background'] as $field => $value) {
            $loaded->assertJsonPath('document.background.'.$field, $value);
        }
        $this->get(route('warehouse-designer.asset', [$site->id, $asset]))->assertOk()->assertHeader('content-type', 'image/png');
        $this->getJson(route('warehouse-visual.map', $site->id).'?scenario=__DISENADOR')->assertNotFound();
        $this->postJson(route('warehouse-visual.store', $site->id), [
            'version' => 0, 'scenario' => '__DISENADOR', 'geometry' => [],
        ])->assertUnprocessable();

        $other = Warehouse::factory()->create();
        $this->getJson($this->route('state', $other))->assertNotFound();
        $lead = $this->user(Role::ALMACEN);
        $this->grant($lead, $site);
        $this->actingAs($lead)->getJson(route('warehouse-visual.map', $site->id))->assertOk()->assertJsonPath('geometry', null);
        $this->getJson($this->route('state', $site))->assertForbidden();
        $this->getJson(route('warehouse-designer.asset', [$site->id, $asset]))->assertForbidden();
        $this->actingAs($this->user(Role::CLIENTE, $site->client_id))->getJson(route('warehouse-visual.map', $site->id))->assertForbidden();
        $sa = $this->user(Role::SUPERADMIN);
        $this->actingAs($sa)->getJson($this->route('state', $site))->assertOk();
        $this->postJson($this->route('save', $other), ['version' => 0, 'document' => $document])->assertUnprocessable();
    }

    public function test_validation_bounds_geometry_and_reuses_the_existing_3d_contract_at_scale(): void
    {
        [$admin, $site] = $this->fixture();
        $this->actingAs($admin);
        $doc = $this->sample();
        $invalid = $doc;
        $invalid['objects'][15]['x'] = 15000;
        $this->postJson($this->route('preview', $site), ['document' => $invalid])->assertUnprocessable();
        $invalid = $doc;
        $invalid['objects'][16]['x'] = $invalid['objects'][15]['x'];
        $this->postJson($this->route('preview', $site), ['document' => $invalid])->assertUnprocessable();
        $invalid = $doc;
        $invalid['pattern'] = 'UBI';
        $this->postJson($this->route('preview', $site), ['document' => $invalid])->assertOk()
            ->assertJsonCount(44, 'conflicts');
        $big = $doc;
        $big['models'][0]['bays'] = 20;
        $big['objects'] = [];
        for ($i = 0; $i < 10; $i++) {
            $big['objects'][] = $this->object('L'.$i, 'rack', 'R'.$i, 1000, 1000 + 5000 * $i, 3000, 1000, 4000) + ['model' => 'abc'];
        }
        $this->postJson($this->route('preview', $site), ['document' => $big])->assertOk()
            ->assertJsonCount(1000, 'new')->assertJsonCount(1010, 'geometry.features')->assertJsonCount(0, 'conflicts');
        $this->assertDatabaseCount('locations', 0);
        $this->assertDatabaseCount('warehouse_plan_revisions', 0);
    }

    public function test_maximo_review_and_publication_keep_occupied_location_and_require_explicit_equivalences(): void
    {
        [$admin, $site] = $this->fixture();
        $existing = Location::factory()->for($site)->create(['code' => 'LEGADO-01', 'name' => 'Anterior']);
        $item = Item::factory()->create(['client_id' => $site->client_id]);
        StockPallet::factory()->for($item)->create(['location_id' => $existing->id, 'quantity_units' => 80]);
        $before = $this->stockState();
        $document = $this->sample();
        $document['pattern'] = DesignerCodes::STANDARD;
        $document['objects'][0]['type'] = 'floor-aisle';
        $document['objects'][1]['type'] = 'rack-aisle';
        $document['objects'][2]['type'] = 'traffic';
        $document['objects'][] = $this->object('wall', 'wall', 'Pared norte', 0, 0, 1000, 100, 3000);
        $document['links'] = [['key' => 'r1:1:1:1', 'location_id' => $existing->id]];
        $document['overrides'] = [['key' => 'r1:1:1:1', 'code' => 'N23E1R1H1', 'name' => 'Estantería 1 · Nivel bajo']];
        $this->actingAs($admin)->postJson($this->route('save', $site), ['version' => 0, 'document' => $document])->assertCreated();
        $review = $this->postJson($this->route('preview', $site), ['document' => $document])->assertOk()
            ->assertJsonPath('geometry.features.0.element_code', 'N23C1')
            ->assertJsonPath('geometry.features.63.element_code', 'N23P1')
            ->assertJsonPath('catalog_changes.0.before.code', 'LEGADO-01')
            ->assertJsonPath('catalog_changes.0.after.code', 'N23E1R1H1')
            ->assertJsonPath('catalog_changes.0.occupied', true)
            ->assertJsonCount(44, 'new')->assertJsonCount(0, 'conflicts')->json();
        $this->assertSame('LEGADO-01', $existing->fresh()->code);
        $publish = ['version' => 1, 'token' => $review['token'], 'confirmed' => true];
        $this->postJson($this->route('publish', $site), $publish)->assertUnprocessable();
        $existing->update(['name' => 'Cambio concurrente']);
        $this->postJson($this->route('publish', $site), $publish + ['catalog_confirmed' => true])->assertConflict();
        $review = $this->postJson($this->route('preview', $site), ['document' => $document])->assertOk()->json();
        $this->postJson($this->route('publish', $site), array_replace($publish, ['token' => $review['token'], 'catalog_confirmed' => true]))
            ->assertOk()->assertJsonPath('updated', 1)->assertJsonPath('created', 44);
        $this->assertSame('N23E1R1H1', $existing->fresh()->code);
        $this->assertSame('Estantería 1 · Nivel bajo', $existing->fresh()->name);
        $this->assertSame($before, $this->stockState());
        $plan = WarehousePlanRevision::currentPublished($site->id);
        $this->assertSame('LEGADO-01', $plan->geometry['catalog_changes'][0]['before']['code']);
        $this->assertContains($existing->id, $plan->catalogLocationIds());
        $this->postJson(route('warehouse-visual.store', $site->id), ['version' => 1, 'geometry' => ['width' => 15000]])->assertConflict();
        try {
            app(LocationPurgeService::class)->apply($site);
            $this->fail('Una purga no puede afectar a las ubicaciones del plano operativo.');
        } catch (ValidationException) {
            $this->assertDatabaseCount('locations', 45);
        }
    }

    public function test_orphaned_link_can_be_moved_and_same_warehouse_collisions_remain_blocked(): void
    {
        [$admin, $site] = $this->fixture();
        $existing = Location::factory()->for($site)->create(['code' => 'LEGADO-01']);
        Location::factory()->for($site)->create(['code' => 'YA-OCUPADO']);
        $document = $this->sample();
        $document['pattern'] = DesignerCodes::STANDARD;
        $document['prefix'] = 'N19';
        $document['models'][0]['positions'] = 2;
        $document['links'] = [['key' => 'r2:4:5:1', 'location_id' => $existing->id]];
        $this->actingAs($admin)->postJson($this->route('preview', $site), ['document' => $document])->assertOk()
            ->assertJsonPath('conflicts.0.kind', 'missing_slot')->assertJsonPath('conflicts.0.object', 'r2')
            ->assertJsonPath('conflicts.0.code', 'LEGADO-01');
        $document['links'][0]['key'] = 'r2:3:5:1';
        $document['overrides'] = [['key' => 'r2:3:5:1', 'code' => 'YA-OCUPADO']];
        $this->postJson($this->route('preview', $site), ['document' => $document])->assertOk()
            ->assertJsonPath('conflicts.0.code', 'YA-OCUPADO');
        $document['overrides'] = [];
        $repaired = $this->postJson($this->route('preview', $site), ['document' => $document])->assertOk()
            ->assertJsonPath('linked.0.location_id', $existing->id)->assertJsonPath('linked.0.code', 'LEGADO-01')
            ->assertJsonCount(0, 'conflicts')->json();
        $this->assertContains('N19E2R3H5D2', array_column($repaired['new'], 'code'));
        $this->assertSame('LEGADO-01', $existing->fresh()->code);
    }

    private function fixture(): array
    {
        $this->withoutVite()->seed(RoleSeeder::class);
        $client = Client::factory()->create();
        $site = Warehouse::factory()->for($client)->create(['code' => 'N23', 'name' => 'Nave 23 ficticia']);
        $admin = $this->user(Role::ADMINISTRACION);
        $this->grant($admin, $site);

        return [$admin, $site];
    }

    private function grant(User $actor, Warehouse $site): void
    {
        OperationalTaskScope::create(['user_id' => $actor->id, 'client_id' => $site->client_id, 'warehouse_id' => $site->id, 'enabled' => true]);
    }

    private function user(string $role, ?int $client = null): User
    {
        return User::factory()->withRole(Role::query()->where('slug', $role)->sole())->create(['client_id' => $client]);
    }

    private function route(string $name, Warehouse $site): string
    {
        return route('warehouse-designer.'.$name, $site->id);
    }

    private function stockState(): array
    {
        return collect(['stock_pallets', 'stock_reservations', 'inventory_movements', 'logistic_units', 'stock_serials'])
            ->mapWithKeys(fn ($table) => [$table => DB::table($table)->orderBy('id')->get()->toJson()])->all();
    }

    private function sample(): array
    {
        $objects = [];
        for ($i = 1; $i <= 15; $i++) {
            $objects[] = $this->object('c'.$i, 'aisle', 'Calle '.$i, 250 + ($i - 1) * 950, 1000, 500, 14000, 0);
        }
        for ($i = 1; $i <= 3; $i++) {
            $objects[] = $this->object('r'.$i, 'rack', 'R0'.$i, $i * 3500 - 3000, 17000, 3000, 1000, 4000)
                + ['model' => 'abc', 'aisle' => '01', 'side' => 'I'];
        }

        return ['width' => 15000, 'depth' => 60000, 'height' => 7000, 'orientation' => 'N', 'access' => 'Muelle norte',
            'pattern' => DesignerGeometry::PATTERN, 'links' => [], 'objects' => $objects, 'background' => null,
            'models' => [['id' => 'abc', 'name' => 'Rack de ensayo', 'width' => 3000, 'depth' => 1000, 'height' => 4000,
                'bays' => 3, 'levels' => [700, 700, 700, 700, 700], 'positions' => 1, 'storage' => 'pallet', 'face' => 'front',
                'capacity' => 1, 'max_kg' => null]],
        ];
    }

    private function object(string $id, string $type, string $label, int $x, int $y, int $width, int $depth, int $height): array
    {
        return compact('id', 'type', 'label', 'x', 'y', 'width', 'depth', 'height') + ['z' => 0, 'turn' => 0];
    }
}
