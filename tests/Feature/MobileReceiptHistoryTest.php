<?php

namespace Tests\Feature;

use App\Http\Middleware\MobileAwareCors;
use App\Http\Middleware\MobileLabRequest;
use App\Models\Client;
use App\Models\GoodsReceipt;
use App\Models\GoodsReceiptLine;
use App\Models\Item;
use App\Models\Location;
use App\Models\OperationalTaskScope;
use App\Models\Role;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Mobile\MobileSessionService;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

final class MobileReceiptHistoryTest extends TestCase
{
    use RefreshDatabase;

    private const PASSWORD = 'Fixture-only-mobile-history-380';

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);

        // Se prueba la consulta con SQLite efímero y Bearer real. El recinto TLS/MySQL se verifica aparte.
        $this->withoutMiddleware([MobileAwareCors::class, MobileLabRequest::class]);
    }

    public function test_completed_receipt_remains_visible_after_retirement_until_scope_is_revoked(): void
    {
        $client = Client::factory()->create(['active' => true]);
        $warehouse = Warehouse::factory()->create(['client_id' => $client->id]);
        $actor = $this->operator();
        $scope = $this->scope($actor, $client, $warehouse);
        $location = Location::factory()->create(['warehouse_id' => $warehouse->id, 'active' => true]);
        $receipt = $this->savedReceipt($actor, $client, $location, $warehouse, 'HIST-RETIRO');
        $this->authenticate($actor);

        $location->forceFill(['active' => false, 'catalog_version' => $location->id])->save();
        $response = $this->getJson('/api/mobile/v1/operations/'.$receipt['key']);
        $response->assertOk()->assertJsonPath('key', $receipt['key'])->assertJsonPath('state', 'completed');
        $this->getJson('/api/mobile/v1/receipts/confirmation-history')->assertOk()
            ->assertJsonPath('items.0.subjectId', $response->json('subjectId'));

        $this->call('POST', '/api/mobile/v1/receipts/'.$response->json('subjectId').'/confirmation',
            server: $this->transformHeadersToServerVars(['Content-Type' => 'application/json', 'Idempotency-Key' => (string) Str::uuid()]),
            content: '{}',
        )->assertNotFound();
        $this->assertDatabaseCount('mobile_operation_receipts', 1);

        $scope->update(['enabled' => false]);
        $this->getJson('/api/mobile/v1/operations/'.$receipt['key'])->assertNotFound();
        $this->getJson('/api/mobile/v1/receipts/confirmation-history')->assertOk()->assertExactJson(['items' => []]);
    }

    public function test_history_shows_only_own_completed_receipts_in_current_exact_scope(): void
    {
        $this->freezeSecond();
        $client = Client::factory()->create(['active' => true]);
        $warehouse = Warehouse::factory()->create(['client_id' => $client->id]);
        $otherWarehouse = Warehouse::factory()->create(['client_id' => $client->id]);
        $location = Location::factory()->create(['warehouse_id' => $warehouse->id]);
        $otherLocation = Location::factory()->create(['warehouse_id' => $otherWarehouse->id]);
        $otherClient = Client::factory()->create(['active' => true]);
        $otherClientWarehouse = Warehouse::factory()->create(['client_id' => $otherClient->id]);
        $otherClientLocation = Location::factory()->create(['warehouse_id' => $otherClientWarehouse->id]);
        $actor = $this->operator();
        $peer = $this->operator();
        $this->scope($actor, $client, $warehouse);
        $this->scope($peer, $client, $warehouse);

        $older = $this->savedReceipt($actor, $client, $location, $warehouse, 'HIST-ANTERIOR', completedAt: now()->subMinute()->toDateTimeString());
        $newest = $this->savedReceipt($actor, $client, $location, $warehouse, 'HIST-RECIENTE');
        $this->savedReceipt($peer, $client, $location, $warehouse, 'HIST-OTRO-ACTOR');
        $this->savedReceipt($actor, $client, $otherLocation, $otherWarehouse, 'HIST-OTRA-NAVE');
        $this->savedReceipt($actor, $otherClient, $otherClientLocation, $otherClientWarehouse, 'HIST-OTRO-CLIENTE');
        $this->savedReceipt($actor, $client, $location, $otherWarehouse, 'HIST-NAVE-DISTINTA');
        $this->savedReceipt($actor, $client, $location, $warehouse, 'HIST-SIN-COMPLETAR', completed: false);
        $this->authenticate($actor);

        $this->getJson('/api/mobile/v1/receipts/confirmation-history')
            ->assertOk()->assertJsonCount(2, 'items')
            ->assertJsonPath('items.0.reference', 'HIST-RECIENTE')
            ->assertJsonPath('items.1.reference', 'HIST-ANTERIOR')
            ->assertJsonPath('items.1.correlationId', $older['correlation'])
            ->assertJsonPath('items.0.state', 'completed');

        $this->getJson('/api/mobile/v1/receipts/confirmation-history?limit=1')
            ->assertOk()->assertJsonCount(1, 'items')
            ->assertJsonPath('items.0.correlationId', $newest['correlation'])
            ->assertJsonMissingPath('items.0.key');

        $this->getJson('/api/mobile/v1/receipts/confirmation-history?limit=21')->assertUnprocessable();
    }

    private function operator(): User
    {
        return User::factory()->create([
            'client_id' => null,
            'role_id' => Role::query()->where('slug', Role::ALMACEN)->sole()->id,
            'active' => true,
            'password' => self::PASSWORD,
        ]);
    }

    private function scope(User $actor, Client $client, Warehouse $warehouse): OperationalTaskScope
    {
        return OperationalTaskScope::query()->create([
            'user_id' => $actor->id,
            'client_id' => $client->id,
            'warehouse_id' => $warehouse->id,
            'enabled' => true,
        ]);
    }

    private function authenticate(User $actor): void
    {
        $session = app(MobileSessionService::class)->signIn(
            Request::create('/api/mobile/v1/auth/sessions', 'POST'),
            $actor->email,
            self::PASSWORD,
            ['id' => 'fixture-history', 'platform' => 'web'],
        );
        $this->withToken($session['accessToken']);
    }

    private function savedReceipt(
        User $actor,
        Client $client,
        Location $location,
        Warehouse $recordedWarehouse,
        string $reference,
        ?string $completedAt = null,
        bool $completed = true,
    ): array {
        $receipt = GoodsReceipt::factory()->create([
            'client_id' => $client->id,
            'receipt_number' => $reference,
            'status' => $completed ? GoodsReceipt::STATUS_CONFIRMED : GoodsReceipt::STATUS_DRAFT,
            'created_by' => $actor->id,
        ]);
        GoodsReceiptLine::factory()->create([
            'goods_receipt_id' => $receipt->id,
            'location_id' => $location->id,
            'item_id' => Item::factory()->create(['client_id' => $client->id])->id,
        ]);
        $key = (string) Str::uuid();
        $correlation = (string) Str::uuid();

        DB::table('mobile_operation_receipts')->insert([
            'operation_key' => $key,
            'actor_id' => $actor->id,
            'client_id' => $client->id,
            'warehouse_id' => $recordedWarehouse->id,
            'operation' => 'receipts.confirm',
            'subject_id' => $receipt->id,
            'fingerprint' => str_repeat('0', 64),
            'correlation_id' => $correlation,
            'completed_at' => $completed ? ($completedAt ?? now()->toDateTimeString()) : null,
        ]);

        return ['key' => $key, 'correlation' => $correlation];
    }
}
