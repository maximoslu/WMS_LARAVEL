<?php

namespace Tests\Feature;

use App\Http\Middleware\MobileAwareCors;
use App\Http\Middleware\MobileLabRequest;
use App\Models\Client;
use App\Models\InventoryMovement;
use App\Models\Item;
use App\Models\OperationalTaskScope;
use App\Models\Role;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Inventory\InventoryMovementService;
use App\Services\Mobile\MobileSessionService;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use RuntimeException;
use Tests\Support\MobileInventoryMovementHistoryLabFixture;
use Tests\TestCase;

final class MobileInventoryMovementHistoryTest extends TestCase
{
    use RefreshDatabase;

    private const PATH = '/api/mobile/v1/inventory/movements';

    private Client $client;

    private Warehouse $site;

    private User $admin;

    private Item $item;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware([MobileAwareCors::class, MobileLabRequest::class]);
        $this->seed(RoleSeeder::class);
        Queue::fake();
        config(['mobile.variant' => 'grouped', 'mobile.inventory_movement_history' => true]);
        $this->client = Client::factory()->create(['active' => true]);
        $this->site = Warehouse::factory()->for($this->client)->create(['active' => true]);
        $this->item = Item::factory()->for($this->client)->create(['sku' => 'MOB-SKU-INTERNO']);
        $this->admin = $this->actor(Role::ADMINISTRACION);
        $this->grant($this->admin, $this->site);
    }

    public function test_pages_and_filters_the_canonical_ledger_without_private_fields_or_precision_loss(): void
    {
        $first = $this->movement(InventoryMovement::RECEIPT, null, $this->site, 9007199254740993);
        $latest = $this->movement(InventoryMovement::DISPATCH, $this->site, $this->site, -3);
        $this->movement(InventoryMovement::RECEIPT, null, $this->site, 5, '2026-12-29 23:59:59');
        $this->movement(InventoryMovement::RECEIPT, null, $this->site, 5, '2026-12-31 00:00:00');
        $this->getJson(self::PATH.$this->pair())->assertUnauthorized();
        $this->authenticate($this->admin);
        $capability = collect($this->getJson('/api/mobile/v1/me')->assertOk()->json('capabilities'))->firstWhere('key', 'inventory-movements.read');
        $this->assertSame((string) $this->site->id, $capability['scopes'][0]['warehouseId']);
        $this->assertSame((string) $this->client->id, $capability['scopes'][0]['clientId']);
        $this->getJson(self::PATH.$this->pair(['limit' => 1]))->assertOk()->assertJsonCount(1, 'items')
            ->assertJsonPath('items.0.id', $latest->uuid)->assertJsonPath('items.0.unitsDelta', '-3')->assertJsonPath('nextPage', 2);
        $this->getJson(self::PATH.$this->pair(['page' => 2, 'limit' => 1]))->assertOk()->assertExactJson([
            'items' => [[
                'id' => $first->uuid, 'type' => InventoryMovement::RECEIPT, 'effectiveAt' => '2026-12-30T08:00:00Z',
                'itemId' => (string) $this->item->id, 'unitsDelta' => '9007199254740993', 'confidence' => 'exact',
                'fromWarehouseId' => null, 'toWarehouseId' => (string) $this->site->id,
            ]],
            'page' => 2, 'nextPage' => null,
        ])->assertDontSee('MOB-SKU-INTERNO')->assertDontSee('MOB-TEXTO-PRIVADO');
        $this->getJson(self::PATH.$this->pair(['type' => InventoryMovement::DISPATCH]))->assertOk()->assertJsonCount(1, 'items');
        $this->getJson(self::PATH.$this->pair(['type' => 'arbitrario']))->assertUnprocessable();
        $this->getJson(self::PATH.$this->pair(['from' => '2026-04-01']))->assertUnprocessable();
        $this->getJson(self::PATH.$this->pair(['from' => '2026-12-31']))->assertUnprocessable();
        $this->getJson(self::PATH.$this->pair(['to' => '2026-02-31']))->assertUnprocessable();
        $this->assertDatabaseCount('inventory_movements', 4);
    }

    public function test_requires_authority_over_both_ends_and_preserves_known_legacy_movements(): void
    {
        $destination = Warehouse::factory()->for($this->client)->create(['active' => true]);
        $foreign = Warehouse::factory()->for(Client::factory())->create(['active' => true]);
        $this->movement(InventoryMovement::TRANSFER, $this->site, $destination, 0);
        $this->movement(InventoryMovement::TRANSFER, $this->site, $foreign, 0);
        $this->movement(InventoryMovement::RECEIPT, null, null, 2);
        $legacy = $this->movement(InventoryMovement::OPENING_BALANCE, null, $this->site, 5, confidence: 'opening_balance');
        $this->authenticate($this->admin);
        $this->getJson(self::PATH.$this->pair())->assertOk()->assertJsonCount(1, 'items')
            ->assertJsonPath('items.0.id', $legacy->uuid)->assertJsonPath('items.0.confidence', 'reconstructed');

        $scope = $this->grant($this->admin, $destination);
        $this->getJson(self::PATH.$this->pair(['type' => InventoryMovement::TRANSFER]))->assertOk()->assertJsonCount(1, 'items')
            ->assertJsonPath('items.0.fromWarehouseId', (string) $this->site->id)->assertJsonPath('items.0.toWarehouseId', (string) $destination->id);
        $scope->update(['enabled' => false]);
        $this->getJson(self::PATH.$this->pair(['type' => InventoryMovement::TRANSFER]))->assertOk()->assertJsonPath('items', []);
        $this->getJson(self::PATH.$this->pair(['warehouseId' => $destination->id]))->assertNotFound();
        $scope->update(['enabled' => true]);
        $destination->update(['active' => false]);
        $this->getJson(self::PATH.$this->pair(['type' => InventoryMovement::TRANSFER]))->assertOk()->assertJsonPath('items', []);
        $this->getJson(self::PATH.$this->pair(['warehouseId' => $destination->id]))->assertNotFound();
    }

    public function test_direction_discovers_only_live_pairs_and_mobile_does_not_escalate_other_roles(): void
    {
        $director = $this->actor(Role::SUPERADMIN);
        $warehouseAccount = $this->actor(Role::ALMACEN);
        $shared = Warehouse::factory()->create(['client_id' => null, 'active' => true]);
        $other = Client::factory()->create(['active' => true]);
        $grant = $this->grant($warehouseAccount, $shared);
        $this->authenticate($warehouseAccount);
        $this->getJson('/api/mobile/v1/me')->assertOk()->assertJsonMissing(['key' => 'inventory-movements.read']);
        $this->getJson(self::PATH.$this->pair(['warehouseId' => $shared->id]))->assertForbidden();
        $this->authenticate($director);
        $identity = $this->getJson('/api/mobile/v1/me')->assertOk()->json('capabilities');
        $scopes = collect($identity)->firstWhere('key', 'inventory-movements.read')['scopes'];
        $this->assertSame([(string) $this->site->id, (string) $shared->id], array_column($scopes, 'warehouseId'));
        $this->getJson(self::PATH.$this->pair(['warehouseId' => $shared->id]))->assertOk()->assertJsonPath('items', []);
        $this->getJson(self::PATH.$this->pair(['clientId' => $other->id, 'warehouseId' => $shared->id]))->assertNotFound();
        $grant->update(['enabled' => false]);
        $this->getJson(self::PATH.$this->pair(['warehouseId' => $shared->id]))->assertNotFound();
        config(['mobile.inventory_movement_history' => false]);
        $this->getJson('/api/mobile/v1/me')->assertOk()->assertJsonMissing(['key' => 'inventory-movements.read']);
        $this->getJson(self::PATH.$this->pair())->assertNotFound();
    }

    public function test_the_window_uses_canonical_receipts_and_retires_only_the_temporary_scopes(): void
    {
        $this->client->update(['code' => 'MOB-AURORA']);
        $this->admin->update(['email' => 'administracion@mobile-lab.test']);
        $operator = $this->actor(Role::ALMACEN);
        $operator->update(['email' => 'almacen@mobile-lab.test']);
        $this->actor(Role::ALMACEN)->update(['email' => 'almacen2@mobile-lab.test']);
        $director = $this->actor(Role::SUPERADMIN);
        $director->update(['email' => 'direccion@mobile-lab.test']);
        $fixture = new MobileInventoryMovementHistoryLabFixture('RL30DEC32F9');
        $manifest = $fixture->seed();
        $pair = [
            'warehouseId' => $manifest['inventoryMovementWarehouseId'], 'type' => $manifest['inventoryMovementType'],
            'from' => $manifest['inventoryMovementDate'], 'to' => $manifest['inventoryMovementDate'],
        ];
        $otherPair = ['warehouseId' => $manifest['inventoryMovementOtherWarehouseId']] + $pair;
        $this->authenticate($this->admin);
        $this->getJson(self::PATH.$this->pair($pair))->assertOk()->assertJsonCount(1, 'items')
            ->assertJsonPath('items.0.id', $manifest['inventoryMovementId'])->assertJsonPath('items.0.unitsDelta', '17')
            ->assertJsonPath('items.0.confidence', 'exact')->assertJsonPath('items.0.fromWarehouseId', null)
            ->assertJsonPath('items.0.toWarehouseId', $manifest['inventoryMovementWarehouseId']);
        $this->getJson(self::PATH.$this->pair($otherPair))->assertNotFound();
        $this->getJson(self::PATH.$this->pair(['type' => 'dispatch'] + $pair))->assertOk()->assertJsonPath('items', []);
        $this->authenticate($operator);
        $this->getJson(self::PATH.$this->pair($pair))->assertForbidden();
        $this->authenticate($director);
        $this->getJson(self::PATH.$this->pair($otherPair))->assertOk()->assertJsonCount(1, 'items')
            ->assertJsonPath('items.0.id', $manifest['inventoryMovementOtherId'])->assertJsonPath('items.0.unitsDelta', '13');
        $this->assertSame([
            'inventoryHistoryReceipts' => 2, 'inventoryHistoryMovements' => 2, 'inventoryHistoryUnits' => 30,
            'inventoryHistoryNewMovements' => 0, 'inventoryHistoryConfidence' => 'exact',
        ], $fixture->audit($manifest['inventoryMovementAuditSha256']));

        $warehouse = Warehouse::query()->findOrFail($manifest['inventoryMovementWarehouseId']);
        $this->movement(InventoryMovement::MANUAL_ADJUSTMENT, $warehouse, $warehouse, -1);
        try {
            $fixture->audit($manifest['inventoryMovementAuditSha256']);
            $this->fail('La auditoría debía detectar el movimiento adicional.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('Cambió la cohorte sintética', $exception->getMessage());
        }

        $this->assertSame(['inventoryHistoryScopesRetired' => 3], $fixture->close());
        $this->assertSame(['inventoryHistoryScopesRetired' => 0], $fixture->close());
        $this->assertDatabaseCount('inventory_movements', 3);
        $this->assertDatabaseCount('stock_pallets', 2);
        $this->authenticate($this->admin);
        $this->getJson(self::PATH.$this->pair($pair))->assertNotFound();
        $this->getJson(self::PATH.$this->pair())->assertOk()->assertJsonPath('items', []);
    }

    private function movement(string $type, ?Warehouse $from, ?Warehouse $to, int $delta, string $when = '2026-12-30 08:00:00', string $confidence = 'exact'): InventoryMovement
    {
        $service = app(InventoryMovementService::class);
        $before = ['client_id' => $this->client->id, 'item_id' => $this->item->id, 'warehouse_id' => $from?->id, 'units' => max(0, -$delta)];
        $after = ['client_id' => $this->client->id, 'item_id' => $this->item->id, 'warehouse_id' => $to?->id,
            'units' => max(0, $delta), 'sku' => $this->item->sku, 'description' => 'MOB-TEXTO-PRIVADO'];

        return $service->record($before, $after, $type, (string) Str::uuid(), (string) Str::uuid(), user: $this->admin,
            effectiveAt: Carbon::parse($when, 'UTC'), metadata: ['private_notes' => 'MOB-TEXTO-PRIVADO'], confidence: $confidence);
    }

    private function actor(string $role): User
    {
        return User::factory()->withRole(Role::query()->where('slug', $role)->sole())->create();
    }

    private function grant(User $actor, Warehouse $warehouse): OperationalTaskScope
    {
        return OperationalTaskScope::query()->create([
            'user_id' => $actor->id, 'client_id' => $this->client->id, 'warehouse_id' => $warehouse->id, 'enabled' => true,
        ]);
    }

    private function authenticate(User $actor): void
    {
        $session = app(MobileSessionService::class)->signIn(
            Request::create('https://localhost:18191'), $actor->email, 'password',
            ['id' => (string) Str::uuid(), 'platform' => 'web'],
        );
        $this->withToken($session['accessToken']);
    }

    private function pair(array $input = []): string
    {
        return '?'.http_build_query($input + ['clientId' => $this->client->id, 'warehouseId' => $this->site->id, 'from' => '2026-12-30', 'to' => '2026-12-30']);
    }
}
