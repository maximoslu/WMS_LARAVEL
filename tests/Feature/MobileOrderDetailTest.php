<?php

namespace Tests\Feature;

use App\Http\Middleware\MobileAwareCors;
use App\Http\Middleware\MobileLabRequest;
use App\Models\Client;
use App\Models\Item;
use App\Models\MerchandiseRequest;
use App\Models\MerchandiseRequestLine;
use App\Models\Role;
use App\Models\User;
use App\Services\Mobile\MobileSessionService;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Tests\TestCase;

final class MobileOrderDetailTest extends TestCase
{
    use RefreshDatabase;

    private const PASSWORD = 'Fixture-only-order-detail-831';

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        $this->withoutMiddleware([MobileAwareCors::class, MobileLabRequest::class]);
    }

    public function test_returns_confirmed_order_and_paged_canonical_quantities_without_internal_fields(): void
    {
        $client = Client::factory()->create(['active' => true]);
        $owner = $this->user(Role::CLIENTE, $client);
        $order = MerchandiseRequest::factory()->for($client)->create([
            'status' => MerchandiseRequest::STATUS_COMPLETED,
            'notes' => 'NOTA-INTERNA-CABECERA',
            'delivery_address' => 'DIRECCION-INTERNA',
        ]);
        $item = Item::factory()->for($client)->create(['sku' => 'SKU-SINTETICO-01', 'description' => 'Producto ficticio']);
        $first = MerchandiseRequestLine::factory()->for($order)->for($item)->create([
            'line_type' => 'unit',
            'requested_units' => 30,
            'required_units' => 19,
            'lot' => 'LOTE-FICTICIO',
            'notes' => 'NOTA-INTERNA-LINEA',
            'destination_location' => 'DESTINO-INTERNO',
        ]);
        $foreignItem = Item::factory()->create(['sku' => 'AJENO-EXCLUIDO']);
        $second = MerchandiseRequestLine::factory()->for($order)->for($foreignItem, 'item')->create();

        $this->authenticate($owner);
        $this->getJson('/api/mobile/v1/me')->assertOk()->assertJsonFragment(['key' => 'orders.detail']);
        $this->getJson('/api/mobile/v1/orders')->assertOk()->assertJsonPath('items.0.id', 'pedido-'.$order->id);
        $path = $this->path($order);
        $response = $this->getJson($path.'?limit=1')->assertOk()
            ->assertJsonStructure(['order' => ['id', 'reference', 'status', 'statusLabel', 'createdAt'], 'items', 'page', 'nextPage'])
            ->assertJsonPath('order.reference', $order->referenceCode())
            ->assertJsonPath('order.id', 'pedido-'.$order->id)
            ->assertJsonCount(1, 'items')
            ->assertJsonPath('items.0.id', (string) $first->id)
            ->assertJsonPath('items.0.sku', $item->sku)
            ->assertJsonPath('items.0.requestedLot', $first->lot)
            ->assertJsonPath('items.0.requestedUnits', 30)
            ->assertJsonPath('items.0.targetUnits', 19)
            ->assertJsonPath('items.0.preparedUnits', null)
            ->assertJsonPath('items.0.pendingUnits', 0)
            ->assertJsonPath('items.0.unservedUnits', 19)
            ->assertJsonPath('page', 1)->assertJsonPath('nextPage', 2);
        foreach (['NOTA-INTERNA-CABECERA', 'NOTA-INTERNA-LINEA', 'DIRECCION-INTERNA', 'DESTINO-INTERNO'] as $private) {
            $response->assertDontSee($private);
        }

        $this->getJson($path.'?limit=1&page=2')->assertOk()->assertJsonCount(1, 'items')
            ->assertJsonPath('items.0.id', (string) $second->id)
            ->assertJsonPath('items.0.sku', null)->assertJsonPath('items.0.description', null)
            ->assertJsonPath('nextPage', null)->assertDontSee('AJENO-EXCLUIDO');
        $this->getJson($path.'?limit=1&page=3')->assertOk()->assertJsonCount(0, 'items')
            ->assertJsonPath('page', 3)->assertJsonPath('nextPage', null);
        $this->getJson($path.'?limit=101')->assertUnprocessable();
        $this->assertDatabaseHas('merchandise_requests', ['id' => $order->id, 'status' => MerchandiseRequest::STATUS_COMPLETED]);
        $this->assertDatabaseCount('merchandise_request_lines', 2);
    }

    public function test_reuses_list_permissions_and_hides_other_clients_inactive_clients_and_drafts(): void
    {
        $client = Client::factory()->create(['active' => true]);
        $other = Client::factory()->create(['active' => true]);
        $own = MerchandiseRequest::factory()->for($client)->create();
        $foreign = MerchandiseRequest::factory()->for($other)->create();
        $draft = MerchandiseRequest::factory()->for($client)->create(['status' => MerchandiseRequest::STATUS_DRAFT]);
        $owner = $this->user(Role::CLIENTE, $client);
        $director = $this->user(Role::SUPERADMIN);

        $this->getJson($this->path($own))->assertUnauthorized();
        $this->authenticate($owner);
        $this->getJson($this->path($own))->assertOk()->assertJsonCount(0, 'items');
        $this->getJson($this->path($foreign))->assertNotFound();
        $this->getJson($this->path($draft))->assertNotFound();

        $this->authenticate($director);
        $this->getJson($this->path($foreign))->assertOk();
        $this->getJson($this->path($draft))->assertNotFound();
        $other->update(['active' => false]);
        $this->getJson($this->path($foreign))->assertNotFound();
    }

    private function path(MerchandiseRequest $order): string
    {
        return '/api/mobile/v1/orders/pedido-'.$order->id;
    }

    private function user(string $role, ?Client $client = null): User
    {
        return User::factory()->withRole(Role::query()->where('slug', $role)->sole())->create([
            'client_id' => $client?->id,
            'active' => true,
            'password' => self::PASSWORD,
        ]);
    }

    private function authenticate(User $actor): void
    {
        $session = app(MobileSessionService::class)->signIn(
            Request::create('/api/mobile/v1/auth/sessions', 'POST'),
            $actor->email,
            self::PASSWORD,
            ['id' => 'fixture-order-detail', 'platform' => 'web'],
        );
        $this->withToken($session['accessToken']);
    }
}
