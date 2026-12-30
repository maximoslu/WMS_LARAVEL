<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Client;
use App\Models\Location;
use App\Models\LocationCapacitySetting;
use App\Models\OperationalTaskScope;
use App\Models\Role;
use App\Models\User;
use App\Models\Warehouse;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class LocationCapacitySettingsTest extends TestCase
{
    use RefreshDatabase;

    private Warehouse $warehouse;

    private Location $location;

    private User $root;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);
        $this->warehouse = Warehouse::factory()->for(Client::factory())->create(['code' => 'N8', 'name' => 'Nicaragua 8']);
        $this->location = Location::factory()->for($this->warehouse)->create(['code' => '7', 'name' => 'Calle 7']);
        $this->root = $this->user(Role::SUPERADMIN);
    }

    public function test_history_and_equal_codes_remain_separate_by_id_and_warehouse(): void
    {
        $otherWarehouse = Warehouse::factory()->for($this->warehouse->client)->create(['code' => 'N9', 'name' => 'Nicaragua 9']);
        $other = Location::factory()->for($otherWarehouse)->create(['code' => '7', 'name' => 'Nicaragua 9 - Calle 7 auxiliar']);

        $this->actingAs($this->root)->get(route('locations.capacity.edit', $this->location))
            ->assertOk()->assertSee('Nicaragua 8 - Calle 7')->assertSee('Dato pendiente')->assertDontSee('Nicaragua 9 - Calle 7');
        $this->get(route('locations.capacity.edit', $other))
            ->assertOk()->assertSee('Nicaragua 9 - Calle 7 auxiliar')->assertDontSee('Nicaragua 9 - Nicaragua 9');
        $this->assertDatabaseCount('location_capacity_settings', 0);
        $this->store($this->facts())->assertSessionHasNoErrors();

        $this->assertDatabaseHas('location_capacity_settings', ['location_id' => $this->location->id, 'version' => 1]);
        $this->assertDatabaseMissing('location_capacity_settings', ['location_id' => $other->id]);
        self::assertSame('Calle 7', $this->location->fresh()->name);
        self::assertSame('7', $other->fresh()->code);
    }

    public function test_changes_enforce_scope_and_use_the_logged_in_accreditor(): void
    {
        $facts = $this->facts();
        $url = route('locations.capacity.edit', $this->location);
        $this->actingAs($this->user(Role::ALMACEN))->get($url)->assertForbidden();
        $admin = $this->user(Role::ADMINISTRACION);
        $this->allow($admin, $this->warehouse);
        $this->actingAs($admin)->get($url)->assertForbidden();
        $this->store($facts)->assertForbidden();
        $this->assertDatabaseCount('location_capacity_settings', 0);

        $this->actingAs($this->root);
        $other = Client::factory()->create();
        $this->store(array_replace($facts, ['clients' => $this->fact((string) $other->id)]))
            ->assertSessionHasErrors('facts.clients.value');
        $this->store($facts)->assertRedirect($url)->assertSessionHasNoErrors();

        $setting = LocationCapacitySetting::query()->findOrFail($this->location->id);
        self::assertSame($this->root->id, $setting->facts['weight_g']['accredited_by']);
        self::assertSame('Ficha de ensayo', $setting->facts['weight_g']['source']);
        self::assertSame(now()->toDateString(), $setting->facts['weight_g']['date']);
        self::assertSame(1, AuditLog::query()->where('event', 'location_capacity_updated')->count());
        $this->get($url)->assertOk()->assertSee('Ficha de ensayo')->assertSee($this->root->name);

        $secondRoot = $this->user(Role::SUPERADMIN);
        $this->actingAs($secondRoot);
        $this->store(array_replace($facts, ['weight_g' => $this->fact(110)]))->assertSessionHasErrors('version');
        $this->store(array_replace($facts, ['weight_g' => $this->fact(110)]), 1)->assertSessionHasNoErrors();
        self::assertSame($secondRoot->id, $setting->fresh()->facts['weight_g']['accredited_by']);
        self::assertSame($this->root->id, $setting->fresh()->facts['volume_cm3']['accredited_by']);
        $this->assertDatabaseHas('location_capacity_settings', ['location_id' => $this->location->id, 'version' => 2]);
    }

    public function test_shared_warehouse_policy_can_only_be_edited_by_unrestricted_superadmin(): void
    {
        $shared = Warehouse::factory()->create(['client_id' => null]);
        $admin = $this->user(Role::ADMINISTRACION);
        $this->allow($admin, $shared, $this->warehouse->client_id);
        $this->location = Location::factory()->for($shared)->create();

        $this->actingAs($admin)->get(route('locations.capacity.edit', $this->location))->assertForbidden();
        $this->store($this->facts())->assertForbidden();
        $this->actingAs($this->user(Role::SUPERADMIN))->store($this->facts())->assertSessionHasNoErrors();
        $this->assertDatabaseHas('location_capacity_settings', ['location_id' => $this->location->id]);
    }

    public function test_family_codes_with_leading_zeroes_are_distinct_values(): void
    {
        $facts = $this->facts();
        $this->actingAs($this->root);
        $this->store(array_replace($facts, ['families' => $this->fact('01')]))->assertSessionHasNoErrors();
        $this->store(array_replace($facts, ['families' => $this->fact('1')]), 1)->assertSessionHasNoErrors();

        $setting = LocationCapacitySetting::query()->findOrFail($this->location->id);
        self::assertSame(['1'], $setting->facts['families']['value']);
        self::assertSame(2, $setting->version);
        self::assertSame(2, AuditLog::query()->where('event', 'location_capacity_updated')->count());
    }

    public function test_technical_accreditation_preserves_capacity_managed_by_the_designer(): void
    {
        $managed = ['status' => 'accredited', 'source' => 'designer', 'value' => 24];
        $setting = LocationCapacitySetting::query()->create([
            'location_id' => $this->location->id, 'version' => 1, 'facts' => ['logistic_units' => $managed],
        ]);
        $this->actingAs($this->root)->get(route('locations.capacity.edit', $this->location))
            ->assertOk()->assertSee('24 palés')->assertSee('Editar en el Diseñador');

        $facts = array_replace($this->facts(), ['logistic_units' => $this->fact(60)]);
        $this->store($facts, 1)->assertSessionHasNoErrors();
        $stored = $setting->fresh()->facts['logistic_units'];
        $this->assertCount(count($managed), $stored);
        foreach ($managed as $field => $value) {
            $this->assertSame($value, $stored[$field]);
        }
        $this->assertSame($facts['weight_g']['value'], $setting->fresh()->facts['weight_g']['value']);
    }

    public function test_printable_warehouse_sheet_reuses_scope_and_leaves_unknown_values_blank(): void
    {
        $url = route('locations.capacity.edit', [$this->location, 'ficha' => 'almacen']);
        $this->get($url)->assertRedirect(route('login'));
        $this->actingAs($this->user(Role::ALMACEN))->get($url)->assertForbidden();
        $this->actingAs($this->user(Role::ADMINISTRACION))->get($url)->assertNotFound();

        $admin = $this->user(Role::ADMINISTRACION);
        $this->allow($admin, $this->warehouse);
        $this->actingAs($admin)->get($url)
            ->assertOk()->assertHeader('Cache-Control', 'no-store, private')
            ->assertSee('Nicaragua 8 - Calle 7')->assertSee('Perfil pendiente')
            ->assertSee('<td data-field="weight_g"></td>', false)
            ->assertDontSee('Guardar acreditaciones');
        $this->assertDatabaseCount('location_capacity_settings', 0);

        $facts = array_replace($this->facts(), ['weight_g' => $this->fact(0)]);
        $this->actingAs($this->root)->store($facts)->assertSessionHasNoErrors();
        $this->actingAs($admin)->get($url)->assertOk()->assertSee('Perfil acreditado')
            ->assertSee('Datos registrados y validación física')
            ->assertSee('<td data-field="weight_g">0</td>', false)
            ->assertSee('Ficha de ensayo');
        $this->assertDatabaseHas('location_capacity_settings', ['location_id' => $this->location->id, 'version' => 1]);
        $this->assertDatabaseCount('stock_pallets', 0);
        $this->assertDatabaseCount('stock_reservations', 0);
        $this->assertDatabaseCount('inventory_movements', 0);
    }

    public function test_accreditation_requires_evidence_and_all_dimension_axes(): void
    {
        $facts = $this->facts();
        unset($facts['weight_g']['source'], $facts['dimensions']['value']['orientation']);
        $this->actingAs($this->root)->store($facts)
            ->assertSessionHasErrors(['facts.weight_g.source', 'facts.dimensions.value.orientation']);
        $this->assertDatabaseCount('location_capacity_settings', 0);
    }

    #[DataProvider('previewCases')]
    public function test_simulation_uses_persisted_facts_and_distinguishes_decisions(array $amend, array $query, string $result): void
    {
        $facts = $this->facts();
        foreach ($amend as $field => $value) {
            $facts[$field] = $value === null ? ['status' => 'pending'] : $this->fact($value);
        }
        $this->actingAs($this->root)->store($facts)->assertSessionHasNoErrors();

        $defaults = [
            'preview' => 1, 'client' => $this->warehouse->client_id, 'type' => 'estanteria', 'family' => 'F01',
            'load' => ['logistic_units' => 1, 'weight_g' => 10, 'volume_cm3' => 5],
            'occupied' => ['logistic_units' => 1, 'weight_g' => 90, 'volume_cm3' => 45],
            'length' => 10, 'width' => 20, 'height' => 30, 'orientation' => 'upright',
        ];
        $this->get(route('locations.capacity.edit', [$this->location, ...array_replace_recursive($defaults, $query)]))
            ->assertOk()->assertSee($result);
        $this->assertDatabaseCount('stock_pallets', 0);
        $this->assertDatabaseCount('inventory_movements', 0);
    }

    public static function previewCases(): array
    {
        return [
            'exact' => [[], [], 'Ubicación elegible'],
            'full' => [[], ['occupied' => ['logistic_units' => 2]], 'Capacidad agotada para la carga'],
            'weight' => [[], ['load' => ['weight_g' => 11]], 'Capacidad agotada para la carga'],
            'volume' => [[], ['load' => ['volume_cm3' => 6]], 'Capacidad agotada para la carga'],
            'dimensions' => [[], ['height' => 31], 'La dimensión de la carga supera el límite del hueco.'],
            'orientation' => [[], ['orientation' => 'flat'], 'La orientación de la carga es incompatible'],
            'family' => [[], ['family' => 'F02'], 'La familia no está autorizada'],
            'pending' => [['weight_g' => null], [], 'Revisión manual'],
            'blocked' => [['use' => 'blocked'], [], 'La ubicación está bloqueada.'],
            'quarantine' => [['use' => 'quarantine'], [], 'La ubicación está reservada a cuarentena.'],
        ];
    }

    private function facts(): array
    {
        return [
            'type' => $this->fact('estanteria'),
            'use' => $this->fact('available'),
            'logistic_units' => $this->fact(2),
            'weight_g' => $this->fact(100),
            'volume_cm3' => $this->fact(50),
            'product_units' => [
                'status' => 'not_applicable', 'source' => 'Ficha de ensayo', 'date' => now()->toDateString(),
            ],
            'dimensions' => $this->fact(['length_mm' => 10, 'width_mm' => 20, 'height_mm' => 30, 'orientation' => 'upright']),
            'families' => $this->fact('F01'),
            'clients' => $this->fact((string) $this->warehouse->client_id),
        ];
    }

    private function fact(mixed $value): array
    {
        return ['status' => 'accredited', 'source' => 'Ficha de ensayo', 'date' => now()->toDateString(), 'value' => $value];
    }

    private function allow(User $actor, Warehouse $warehouse, ?int $client = null): void
    {
        OperationalTaskScope::query()->create([
            'user_id' => $actor->id, 'warehouse_id' => $warehouse->id, 'client_id' => $client ?? $warehouse->client_id, 'enabled' => true,
        ]);
    }

    private function user(string $role): User
    {
        return User::factory()->withRole(Role::query()->where('slug', $role)->firstOrFail())->create();
    }

    private function store(array $facts, int $version = 0): TestResponse
    {
        return $this->put(route('locations.capacity.update', $this->location), ['facts' => $facts, 'version' => $version]);
    }
}
