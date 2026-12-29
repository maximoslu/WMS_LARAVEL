<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\Role;
use App\Models\User;
use App\Support\AcademyCatalog;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class AcademyTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->seed(RoleSeeder::class);
    }

    public function test_academy_filters_guides_and_reference_by_term_and_department(): void
    {
        $this->actingAs($this->user(Role::ADMINISTRACION));
        $this->get(route('academy.index'))->assertOk()
            ->assertViewHas('guides', fn (array $guides): bool => count($guides) === 25 && isset($guides['importar-pedidos']))
            ->assertSee('href="http://127.0.0.1:18102/"', false)
            ->assertSee('Preguntas frecuentes')->assertSee('Glosario logístico');

        $this->get(route('academy.index', ['q' => 'reubicación', 'departamento' => 'almacen', 'operacion' => 'stock']))
            ->assertOk()->assertSee('Reubicar mercancía')->assertDontSee('Gestionar clientes')
            ->assertViewHas('guides', fn (array $guides): bool => array_keys($guides) === ['reubicaciones']);

        $this->get(route('academy.index', ['q' => 'sin-coincidencias-456']))
            ->assertOk()->assertViewHas('guides', [])->assertSee('No hay guías que coincidan');

        $this->get(route('academy.index', ['q' => 'lote']))
            ->assertOk()->assertSee('Lote o partida')->assertSee('Identificar una partida');
    }

    public function test_academy_preserves_web_role_and_client_boundaries(): void
    {
        $this->get(route('academy.index'))->assertRedirect(route('login'));
        $this->get(route('academy.image', 'clientes'))->assertRedirect(route('login'));
        $this->get(route('pda.academy'))->assertUnauthorized();

        $clients = Client::factory()->count(2)->create();
        foreach ($clients as $client) {
            $customer = $this->user(Role::CLIENTE, ['client_id' => $client->id]);
            $this->actingAs($customer);
            $this->get(route('dashboard'))->assertOk()->assertDontSee('Academia MAXIMO');
            $this->get(route('academy.index'))->assertForbidden();
            $this->get(route('academy.show', 'portal-cliente'))->assertForbidden();
            $this->get(route('academy.image', 'clientes'))->assertForbidden();
            $this->get(route('pda.academy'))->assertForbidden();
        }

        $this->actingAs($this->user(Role::CLIENTE, [
            'client_id' => $clients->first()->id,
            'portal_permissions' => ['cases'],
        ]))->get(route('academy.index'))->assertForbidden();

        $this->actingAs($this->user(Role::ALMACEN, ['active' => false]))
            ->get(route('academy.index'))->assertForbidden();

        $this->actingAs($this->user(Role::ALMACEN));
        $this->get(route('academy.index', ['departamento' => 'administracion']))->assertOk()
            ->assertViewHas('guides', [])->assertDontSee('value="administracion"', false);
        $this->get(route('academy.index'))->assertOk()
            ->assertViewHas('guides', fn (array $guides): bool => count($guides) === 12);
        $this->get(route('academy.show', 'clientes'))->assertNotFound();
        $this->get(route('academy.image', 'clientes'))->assertNotFound();
        $this->get(route('academy.image', 'reubicaciones'))->assertOk()
            ->assertHeader('Content-Type', 'image/webp');
    }

    public function test_guides_link_only_to_existing_readable_entry_points(): void
    {
        foreach ([Role::ADMINISTRACION, Role::ALMACEN] as $role) {
            $actor = $this->user($role);
            $this->actingAs($actor);
            $destinations = [];

            foreach (app(AcademyCatalog::class)->guides($actor) as $slug => $guide) {
                $destination = Route::getRoutes()->getByName($guide['route']);
                $this->assertNotNull($destination, $slug);
                $this->assertContains('GET', $destination->methods(), $slug);
                $this->assertSame([], $destination->parameterNames(), $slug);

                $url = route($guide['route']);
                $this->get(route('academy.show', $slug))->assertOk()
                    ->assertSee($guide['title'])->assertSee('href="'.$url.'"', false);

                $destinations[$url] = true;
            }

            foreach (array_keys($destinations) as $url) {
                $this->get($url)->assertOk();
            }
        }
    }

    public function test_contextual_help_uses_the_same_guide_permissions(): void
    {
        $this->actingAs($this->user(Role::ADMINISTRACION));
        $this->get(route('stock.index'))->assertOk()
            ->assertSee('Cómo interpretar el stock')->assertSee(route('academy.show', 'consulta-stock'));
        $this->get(route('merchandise-requests.create'))->assertOk()
            ->assertSee('Cómo crear un pedido de salida');
        $this->get(route('merchandise-requests.index'))->assertOk()
            ->assertSee('Cómo realizar una expedición parcial');

        $this->actingAs($this->user(Role::ALMACEN));
        $this->get(route('stock.index'))->assertOk()
            ->assertSee('Cómo identificar una partida')->assertDontSee('Cómo interpretar el stock');
        $this->get(route('stock.relocations.create'))->assertOk()
            ->assertSee('Cómo reubicar mercancía')->assertSee(route('academy.show', 'reubicaciones'));
    }

    public function test_b1_guides_cover_shift_claim_recovery_and_warehouse_operations(): void
    {
        $operator = $this->user(Role::ALMACEN);
        $this->actingAs($operator);

        $this->get(route('academy.index', ['q' => 'tomar siguiente', 'operacion' => 'pda']))
            ->assertOk()->assertViewHas('guides', fn (array $guides): bool => array_keys($guides) === ['tareas-operativas']);
        $this->get(route('academy.show', 'tareas-operativas'))->assertOk()
            ->assertSee('Mi turno')->assertSee('Completadas hoy')->assertSee('Recuperar tarea');
        $this->get(route('academy.show', 'recepcion-mercancia'))->assertOk()
            ->assertSee('Sugerir destino')->assertSee('Código de destino');
        $this->get(route('academy.show', 'pda-lectores'))->assertOk()
            ->assertSee('Consultar estado')->assertSee('Reintentar')->assertSee('ceros iniciales');

        $terminalGuides = app(AcademyCatalog::class)->guides($operator, terminal: true);
        $this->assertArrayHasKey('recepcion-mercancia', $terminalGuides);
        $this->assertArrayHasKey('carga-expedicion', $terminalGuides);
        $this->assertArrayHasKey('inventarios-almacen', $terminalGuides);
        $this->assertArrayHasKey('diferencias-incidencias', $terminalGuides);
        $this->assertArrayNotHasKey('clientes', $terminalGuides);
    }

    private function user(string $role, array $attributes = []): User
    {
        return User::factory()->withRole(Role::whereSlug($role)->firstOrFail())->create($attributes);
    }
}
