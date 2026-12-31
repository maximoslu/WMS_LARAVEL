<?php

namespace Tests\Feature;

use App\Http\Middleware\MobileAwareCors;
use App\Http\Middleware\MobileLabRequest;
use App\Models\AuditLog;
use App\Models\Location;
use App\Models\OperationalTaskScope;
use App\Models\Role;
use App\Models\StockInventorySession;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Mobile\MobileSessionService;
use App\Services\Stock\BlindStockCount;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Tests\Support\BlindInventoryFixture as Fixture;
use Tests\Support\MobileBlindInventoryStartLabFixture;
use Tests\TestCase;

final class MobileBlindInventoryStartTest extends TestCase
{
    use RefreshDatabase;

    private const API = '/api/mobile/v1/inventory/blind-counts';

    private const CAPABILITY = 'blind-counts.start';

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware([MobileAwareCors::class, MobileLabRequest::class]);
        config(['mobile.variant' => 'grouped', 'mobile.blind_counts' => true, 'mobile.blind_count_start' => true]);
        Queue::fake();
        Notification::fake();
        Mail::fake();
    }

    public function test_manual_count_is_created_once_and_recoverable_after_reassignment_and_closure(): void
    {
        $scenario = $this->scenario();
        ['admin' => $admin, 'counter' => $counter, 'recounter' => $recounter, 'scope' => $scope] = $scenario;
        Queue::fake();
        $manager = $this->headers($admin);
        $pair = $this->pair($scope);
        $key = (string) Str::uuid();
        $payload = $this->payload($scope);
        $receiptPath = self::API.'/start-operations/'.$key.$pair;
        $before = DB::table('stock_pallets')->orderBy('id')->get()->all();

        $actorsScope = [[
            'clientId' => (string) $scope['client_id'], 'clientName' => $scenario['client']->name,
            'warehouseId' => (string) $scope['warehouse_id'], 'warehouseName' => $scenario['warehouse']->name,
        ]];
        $this->getJson('/api/mobile/v1/me', $manager)->assertOk()->assertJsonFragment(['key' => self::CAPABILITY, 'scopes' => $actorsScope]);
        $this->getJson($receiptPath, $manager)->assertNotFound();
        $options = $this->getJson(self::API.'/start-options'.$pair, $manager)->assertOk()->json();
        $this->assertSame([$scope['zone']], $options['zones']);
        $this->assertEqualsCanonicalizing([(string) $counter->id, (string) $recounter->id], array_column($options['operators'], 'id'));

        $this->postJson(self::API.'/starts'.$pair, $payload, $manager + ['Idempotency-Key' => $key])->assertCreated();
        $count = StockInventorySession::query()->sole();
        $receipt = [
            'operationKey' => $key, 'countId' => (string) $count->id, 'clientId' => (string) $scope['client_id'],
            'warehouseId' => (string) $scope['warehouse_id'], 'zone' => $scope['zone'], 'counterId' => (string) $counter->id,
            'recounterId' => (string) $recounter->id, 'state' => 'created', 'recordedAt' => $count->started_at->utc()->toIso8601ZuluString(),
        ];
        $this->assertSame($counter->id, $count->counter_id);
        $this->assertSame($recounter->id, $count->recounter_id);
        $this->assertSame($admin->id, $count->started_by);
        $this->assertSame('manual', $count->scope_filters['origin']);
        $this->assertSame(137, $count->countLines()->sole()->expected_units);
        $operator = $this->headers($counter);
        $this->getJson(self::API.'/start-options'.$pair, $operator)->assertForbidden();
        $this->getJson('/api/mobile/v1/me', $operator)->assertOk()->assertJsonMissing(['key' => self::CAPABILITY]);
        $blind = $this->getJson(self::API.'/'.$count->id, $operator)->assertOk()->assertJsonCount(1, 'items');
        foreach (['expectedUnits', 'expected_units', 'stock_signature', 'deltaUnits', 'expected_serials'] as $field) {
            $this->assertStringNotContainsString($field, $blind->getContent());
        }
        $this->getJson($receiptPath, $operator)->assertForbidden();

        $this->deleteJson('/api/mobile/v1/auth/sessions/current', [], $manager)->assertNoContent();
        $this->getJson($receiptPath, $manager)->assertUnauthorized();
        $newSession = $this->headers($admin);
        $this->getJson($receiptPath, $newSession)->assertOk()->assertExactJson($receipt);
        $this->postJson(self::API.'/starts'.$pair, $payload, $newSession + ['Idempotency-Key' => $key])->assertCreated()->assertExactJson($receipt);
        $this->postJson(self::API.'/starts'.$pair, [
            'counterId' => $payload['recounterId'], 'recounterId' => $payload['counterId'],
        ] + $payload, $newSession + ['Idempotency-Key' => $key])->assertConflict()->assertJsonPath('code', 'idempotency_conflict');
        $this->postJson(self::API.'/starts'.$pair, ['zone' => 'Zona diferente'] + $payload,
            $newSession + ['Idempotency-Key' => $key])->assertConflict();

        $replacement = User::factory()->withRole($counter->role)->create(['active' => true]);
        $this->grant($replacement, $scope);
        $counts = app(BlindStockCount::class);
        $counts->assign($admin, $count, $replacement->id, $recounter->id);
        $counts->read($replacement, $count, $count->countLines()->sole(), Fixture::reading(1, 137));
        $this->assertSame(StockInventorySession::STATUS_COMPLETED, $count->refresh()->status);
        $this->getJson($receiptPath, $newSession)->assertOk()->assertExactJson($receipt);
        $this->postJson(self::API.'/starts'.$pair, $payload, $newSession + ['Idempotency-Key' => $key])->assertCreated()->assertExactJson($receipt);

        $anotherManager = User::factory()->withRole($admin->role)->create(['active' => true]);
        $this->grant($anotherManager, $scope);
        $other = $this->headers($anotherManager);
        $this->getJson($receiptPath, $other)->assertNotFound();
        $this->postJson(self::API.'/starts'.$pair, $payload, $other + ['Idempotency-Key' => $key])->assertNotFound();
        $otherWarehouse = Warehouse::factory()->for($scenario['client'])->create(['active' => true]);
        $wrong = ['warehouse_id' => $otherWarehouse->id] + $scope;
        $this->grant($admin, $wrong);
        $this->getJson(self::API.'/start-operations/'.$key.$this->pair($wrong), $newSession)->assertNotFound();
        $this->postJson(self::API.'/starts'.$this->pair($wrong), $payload, $newSession + ['Idempotency-Key' => $key])->assertNotFound();

        $scenario['location']->update(['active' => false]);
        $this->getJson(self::API.'/start-options'.$pair, $newSession)->assertOk()->assertJsonPath('zones', []);
        $this->getJson('/api/mobile/v1/me', $newSession)->assertOk()->assertJsonFragment(['key' => self::CAPABILITY, 'scopes' => $actorsScope]);
        $this->getJson($receiptPath, $newSession)->assertOk()->assertExactJson($receipt);
        OperationalTaskScope::query()->where('user_id', $admin->id)->update(['enabled' => false]);
        $this->getJson($receiptPath, $newSession)->assertNotFound();
        $this->getJson('/api/mobile/v1/me', $newSession)->assertOk()->assertJsonMissing(['key' => self::CAPABILITY]);
        $this->assertDatabaseCount('stock_inventory_sessions', 1);
        $this->assertDatabaseCount('stock_inventory_count_lines', 1);
        $this->assertSame(1, AuditLog::query()->where('event', 'stock_count_started')->count());
        $this->assertEquals($before, DB::table('stock_pallets')->orderBy('id')->get()->all());
        Queue::assertNothingPushed();
        $this->assertNoMovementsOrNotifications();
    }

    public function test_options_filter_catalog_and_scopes_and_paginate_zones_and_operators_independently(): void
    {
        $own = $this->scenario();
        $foreign = Fixture::make();
        $own['warehouse']->update(['client_id' => null]);
        $alt = Location::factory()->for($own['warehouse'])->create(['zone' => 'Almacén secundario', 'active' => true]);
        $empty = Location::factory()->for($own['warehouse'])->create(['zone' => 'Zona vacía', 'active' => true]);
        $foreignZone = Location::factory()->for($own['warehouse'])->create(['zone' => 'Zona de otro cliente', 'active' => true]);
        $retired = Location::factory()->for($own['warehouse'])->create(['zone' => 'Zona retirada', 'active' => true]);
        $retired->forceFill(['catalog_version' => 1])->save();
        foreach ([$alt, $empty] as $location) {
            $own['batch']->replicate()->forceFill([
                'location_id' => $location->id, 'pallet_code' => 'LAB-COUNT-'.$location->id, 'lot' => 'L-COUNT-'.$location->id,
                'quantity_units' => $location->is($empty) ? 0 : 20,
            ])->save();
        }
        $foreign['batch']->update(['location_id' => $foreignZone->id]);
        $this->grant($foreign['counter'], $foreign['scope']);
        User::factory()->withRole($own['counter']->role)->create(['active' => true]);
        $outOfClient = User::factory()->withRole($own['counter']->role)->create(['active' => true, 'client_id' => $foreign['client']->id]);
        $this->grant($outOfClient, $own['scope']);
        $this->grant($own['recounter'], $foreign['scope']);
        $manager = $this->headers($own['admin']);
        $url = self::API.'/start-options'.$this->pair($own['scope']);
        $first = $this->getJson($url.'&limit=1&zonePage=1&operatorPage=2', $manager)->assertOk()
            ->assertJsonPath('zones', [$alt->zone])->assertJsonPath('nextZonePage', 2)->assertJsonCount(1, 'operators')
            ->assertJsonPath('operatorPage', 2)->assertJsonPath('nextOperatorPage', null)->json();
        $second = $this->getJson($url.'&limit=1&zonePage=2&operatorPage=1', $manager)->assertOk()
            ->assertJsonPath('zones', [$own['scope']['zone']])->assertJsonPath('nextZonePage', null)->assertJsonCount(1, 'operators')
            ->assertJsonPath('operatorPage', 1)->assertJsonPath('nextOperatorPage', 2)->json();
        $this->assertEqualsCanonicalizing([(string) $own['counter']->id, (string) $own['recounter']->id], [
            $first['operators'][0]['id'], $second['operators'][0]['id'],
        ]);
        $this->getJson($url.'&operatorPage=1001', $manager)->assertUnprocessable();
        $this->getJson($url.'&limit=51', $manager)->assertUnprocessable();
        $this->getJson(self::API.'/start-options'.$this->pair($foreign['scope']), $manager)->assertNotFound();

        $direction = User::factory()->withRole(Role::query()->where('slug', Role::SUPERADMIN)->sole())->create(['active' => true]);
        $directionHeaders = $this->headers($direction);
        $foreignShared = ['warehouse_id' => $own['warehouse']->id] + $foreign['scope'];
        $this->getJson(self::API.'/start-options'.$this->pair($foreignShared), $directionHeaders)->assertOk()
            ->assertJsonPath('zones', [$foreignZone->zone])->assertJsonPath('operators', []);
        $this->getJson('/api/mobile/v1/me', $directionHeaders)->assertOk()->assertJsonFragment(['key' => self::CAPABILITY]);
        $this->assertDatabaseCount('stock_inventory_sessions', 0);
        $this->assertDatabaseCount('inventory_movements', 0);
    }

    public function test_post_rechecks_both_operator_grants_and_the_catalog_before_creating_anything(): void
    {
        $scenario = $this->scenario();
        $scope = $scenario['scope'];
        $key = (string) Str::uuid();
        $headers = $this->headers($scenario['admin']);
        $pair = $this->pair($scope);
        $payload = $this->payload($scope);
        $post = fn (array $body) => $this->postJson(self::API.'/starts'.$pair, $body, $headers + ['Idempotency-Key' => $key]);

        $this->getJson(self::API.'/start-options'.$pair, $headers)->assertOk()->assertJsonCount(2, 'operators');
        $post(['origin' => 'shortage'] + $payload)->assertUnprocessable();
        $post(['counterId' => $payload['recounterId']] + $payload)->assertUnprocessable();
        $post(['counterId' => 1] + $payload)->assertUnprocessable();
        $post(['zone' => 'Zona ajena'] + $payload)->assertUnprocessable();
        $post(['zone' => '  '] + $payload)->assertUnprocessable();

        $recounterScope = OperationalTaskScope::query()->where('user_id', $scenario['recounter']->id)->sole();
        $recounterScope->update(['enabled' => false]);
        $post($payload)->assertUnprocessable()->assertJsonPath('invalidFields', ['counterId']);
        $this->getJson(self::API.'/start-operations/'.$key.$pair, $headers)->assertNotFound();
        $recounterScope->update(['enabled' => true]);
        $scenario['counter']->update(['active' => false]);
        $post($payload)->assertUnprocessable();
        $scenario['counter']->update(['active' => true]);
        $scenario['location']->update(['active' => false]);
        $post($payload)->assertUnprocessable();
        $scenario['location']->update(['active' => true]);

        $otherWarehouse = Warehouse::factory()->for($scenario['client'])->create(['active' => true]);
        $wrong = ['warehouse_id' => $otherWarehouse->id] + $scope;
        $this->postJson(self::API.'/starts'.$this->pair($wrong), $payload, $headers + ['Idempotency-Key' => $key])->assertNotFound();
        config(['mobile.blind_count_start' => false]);
        $post($payload)->assertNotFound();
        $this->assertDatabaseCount('stock_inventory_sessions', 0);
        $this->assertDatabaseCount('stock_inventory_count_lines', 0);
        $this->assertSame(0, AuditLog::query()->where('event', 'stock_count_started')->count());
        $this->assertNoMovementsOrNotifications();
    }

    public function test_standalone_laboratory_fixture_audits_both_pda_assignments_without_readings(): void
    {
        $actors = Fixture::make();
        foreach (['administracion' => 'admin', 'almacen' => 'counter', 'almacen2' => 'recounter'] as $login => $actor) {
            $actors[$actor]->update(['email' => $login.'@mobile-lab.test']);
        }
        $fixture = new MobileBlindInventoryStartLabFixture('RL4700000068');
        $manifest = $fixture->seed();
        $digest = $manifest['sha256'];
        $this->assertSame(0, $fixture->audit($digest, submitted: false)['newCounts']);
        $pair = $this->pair(['client_id' => $manifest['clientId'], 'warehouse_id' => $manifest['warehouseId']]);
        $admin = $this->headers($actors['admin']);
        $key = (string) Str::uuid();
        $this->getJson(self::API.'/start-options'.$pair, $admin)->assertOk()->assertJsonPath('zones', [$manifest['zone']]);
        $receipt = $this->postJson(self::API.'/starts'.$pair, [
            'zone' => $manifest['zone'], 'counterId' => $manifest['counterId'], 'recounterId' => $manifest['recounterId'],
        ], $admin + ['Idempotency-Key' => $key])->assertCreated()->json();
        $receiptUrl = self::API.'/start-operations/'.$key.$pair;
        $this->getJson($receiptUrl, $this->headers($actors['admin']))->assertOk()->assertExactJson($receipt);
        $audit = $fixture->audit($digest, submitted: true);
        $this->assertSame($receipt['countId'], $audit['countId']);
        $this->assertSame($key, $audit['operationKey']);
        $this->assertSame(0, $audit['newStockWrites']);

        $countUrl = self::API.'/'.$receipt['countId'];
        $counter = $this->headers($actors['counter']);
        $recounter = $this->headers($actors['recounter']);
        $this->getJson($countUrl, $counter)->assertOk()->assertJsonPath('count.pendingLines', 1)
            ->assertJsonPath('items.0.id', $audit['lineId'])->assertJsonPath('items.0.round', 1)->assertJsonMissingPath('items.0.expectedUnits');
        $this->getJson($countUrl, $recounter)->assertOk()->assertJsonPath('count.pendingLines', 0)->assertJsonPath('items', []);
        $this->assertSame($audit, $fixture->audit($digest, submitted: true));
        $this->assertSame(['retiredScopes' => 3, 'clientArchived' => true], $fixture->close());
        $this->getJson($receiptUrl, $admin)->assertNotFound();
        $this->getJson($countUrl, $counter)->assertForbidden();
        $this->getJson($countUrl, $recounter)->assertForbidden();
        $this->assertDatabaseCount('stock_inventory_sessions', 1);
        $this->assertDatabaseCount('stock_inventory_readings', 0);
        $this->assertDatabaseCount('inventory_movements', 1);
    }

    private function scenario(): array
    {
        $scenario = Fixture::make();
        foreach (['admin', 'counter', 'recounter'] as $actor) {
            $this->grant($scenario[$actor], $scenario['scope']);
        }

        return $scenario;
    }

    private function pair(array $scope): string
    {
        return '?'.http_build_query(['clientId' => $scope['client_id'], 'warehouseId' => $scope['warehouse_id']]);
    }

    private function payload(array $scope): array
    {
        return ['zone' => $scope['zone'], 'counterId' => (string) $scope['counter_id'], 'recounterId' => (string) $scope['recounter_id']];
    }

    private function grant(User $actor, array $scope): void
    {
        OperationalTaskScope::query()->create([
            'user_id' => $actor->id, 'client_id' => $scope['client_id'], 'warehouse_id' => $scope['warehouse_id'], 'enabled' => true,
        ]);
    }

    private function headers(User $actor): array
    {
        $session = app(MobileSessionService::class)->signIn(
            Request::create('https://localhost:18191'), $actor->email, 'password',
            ['id' => (string) Str::uuid(), 'platform' => 'web'],
        );

        return ['X-Mobile-Revision' => '1', 'Authorization' => 'Bearer '.$session['accessToken']];
    }

    private function assertNoMovementsOrNotifications(): void
    {
        $this->assertDatabaseCount('inventory_movements', 0);
        $this->assertDatabaseCount('notifications', 0);
        $this->assertDatabaseCount('notification_deliveries', 0);
        Mail::assertNothingSent();
        Notification::assertNothingSent();
    }
}
