<?php

namespace Tests\Feature;

use App\Http\Middleware\MobileAwareCors;
use App\Http\Middleware\MobileLabRequest;
use App\Models\AuditLog;
use App\Models\InventoryMovement;
use App\Models\OperationalTaskScope;
use App\Models\Role;
use App\Models\StockInventorySession;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Mobile\MobileSessionService;
use App\Services\Stock\BlindStockCount;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Tests\Support\BlindInventoryFixture as Fixture;
use Tests\Support\MobileCountDiscrepancyLabFixture;
use Tests\TestCase;

final class MobileCountDiscrepancyApprovalTest extends TestCase
{
    use RefreshDatabase;

    private const API = '/api/mobile/v1/inventory/count-discrepancies';

    private const CAPABILITY = 'inventory-count-discrepancies.approve';

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware([MobileAwareCors::class, MobileLabRequest::class]);
        config(['mobile.variant' => 'grouped', 'mobile.count_discrepancy_approval' => true, 'mobile.blind_counts' => true]);
        Queue::fake();
    }

    public function test_a_supervisor_gets_one_canonical_adjustment_and_recovers_it_after_closure(): void
    {
        $scenario = $this->scenario();
        ['admin' => $admin, 'client' => $client, 'warehouse' => $warehouse, 'batch' => $batch,
            'count' => $count, 'line' => $line, 'scope' => $scope] = $scenario;
        $pair = $this->query($scope);
        $actorsScope = [[
            'clientId' => (string) $client->id, 'clientName' => $client->name,
            'warehouseId' => (string) $warehouse->id, 'warehouseName' => $warehouse->name,
        ]];
        $auth = $this->headers($admin);
        $operator = $this->headers($scenario['counter']);
        $this->getJson(self::API.'/pending'.$pair, $operator)->assertForbidden();
        $this->getJson('/api/mobile/v1/me', $operator)->assertOk()->assertJsonMissing(['key' => self::CAPABILITY]);
        $this->getJson('/api/mobile/v1/me', $auth)->assertOk()->assertJsonFragment(['key' => self::CAPABILITY, 'scopes' => $actorsScope]);
        $this->getJson(self::API.'/pending'.$pair.'&limit=1', $auth)->assertOk()->assertExactJson([
            'items' => [[
                'countId' => (string) $count->id, 'lineId' => (string) $line->id, 'version' => 1,
                'location' => 'A-01', 'sku' => 'DEMO-CT-01', 'lot' => 'U07-LOTE',
            ]], 'page' => 1, 'nextPage' => null,
        ]);

        $path = $this->linePath($scenario);
        $context = $this->getJson($path.'/approval-context'.$pair, $auth)->assertOk()
            ->assertJsonPath('state', 'ready')->assertJsonPath('expectedUnits', 24)->assertJsonPath('countedUnits', 18)
            ->assertJsonPath('deltaUnits', -6)->assertJsonMissingPath('reason')->assertJsonMissingPath('readings');
        $key = (string) Str::uuid();
        $request = ['version' => 1, 'precondition' => $context->json('precondition'), 'reason' => 'Diferencia cotejada físicamente'];
        $this->assertMatchesRegularExpression('/^[0-9a-f]{64}$/', $request['precondition']);
        $this->getJson(self::API.'/approval-operations/'.$key.$pair, $auth)->assertNotFound();
        $record = $this->postJson($path.'/approve'.$pair, $request, $auth + ['Idempotency-Key' => $key])->assertOk()
            ->assertJsonPath('operationKey', $key)->assertJsonPath('state', 'adjusted')->assertJsonPath('deltaUnits', -6)
            ->assertJsonMissingPath('reason')->json();
        $this->assertSame(18, $batch->refresh()->quantity_units);
        $this->assertSame(StockInventorySession::STATUS_COMPLETED, $count->refresh()->status);
        $movement = InventoryMovement::query()->sole();
        $this->assertSame((string) $movement->id, $record['movementId']);
        $this->assertSame('approved_inventory_count', $movement->source);
        $this->assertSame($line->id, $movement->source_line_id);
        $this->assertSame($admin->id, $movement->user_id);
        $audit = AuditLog::query()->where('event', 'stock_count_adjusted')->sole();
        $this->assertSame($key, $audit->correlation_id);
        $this->assertSame($request['reason'], $audit->new_values['reason']);
        $this->assertDatabaseCount('stock_inventory_readings', 2);

        $this->deleteJson('/api/mobile/v1/auth/sessions/current', [], $auth)->assertNoContent();
        $resumed = $this->headers($admin);
        $this->getJson('/api/mobile/v1/me', $resumed)->assertOk()->assertJsonFragment(['key' => self::CAPABILITY, 'scopes' => $actorsScope]);
        $this->getJson(self::API.'/pending'.$pair, $resumed)->assertOk()->assertJsonPath('items', []);
        $this->getJson(self::API.'/approval-operations/'.$key.$pair, $resumed)->assertOk()->assertExactJson($record);
        $this->postJson($path.'/approve'.$pair, $request, $resumed + ['Idempotency-Key' => $key])->assertOk()->assertExactJson($record);
        $this->postJson($path.'/approve'.$pair, ['reason' => 'Alternativa sintética'] + $request, $resumed + ['Idempotency-Key' => $key])->assertConflict();
        $this->postJson($path.'/approve'.$pair, $request, $resumed + ['Idempotency-Key' => (string) Str::uuid()])->assertConflict();

        $other = User::factory()->withRole($admin->role)->create(['active' => true]);
        $this->grant($other, $scope);
        $otherSession = $this->headers($other);
        $this->getJson(self::API.'/approval-operations/'.$key.$pair, $otherSession)->assertNotFound();
        $this->postJson($path.'/approve'.$pair, $request, $otherSession + ['Idempotency-Key' => $key])->assertNotFound();
        OperationalTaskScope::query()->where('user_id', $admin->id)->update(['enabled' => false]);
        $this->getJson(self::API.'/approval-operations/'.$key.$pair, $resumed)->assertNotFound();
        $this->getJson('/api/mobile/v1/me', $resumed)->assertOk()->assertJsonMissing(['key' => self::CAPABILITY]);
        $this->assertDatabaseCount('inventory_movements', 1);
        $this->assertDatabaseCount('mobile_operation_receipts', 1);
    }

    public function test_stock_changes_require_the_canonical_review_and_leave_an_immutable_receipt(): void
    {
        $scenario = $this->scenario();
        $auth = $this->headers($scenario['admin']);
        $pair = $this->query($scenario['scope']);
        $path = $this->linePath($scenario);
        $token = $this->getJson($path.'/approval-context'.$pair, $auth)->assertOk()->json('precondition');
        $scenario['batch']->update(['quantity_units' => 25]);
        $this->getJson($path.'/approval-context'.$pair, $auth)->assertOk()
            ->assertJsonPath('state', 'review_required')->assertJsonPath('precondition', null);
        $this->assertSame('review', $scenario['line']->refresh()->state);

        $key = (string) Str::uuid();
        $body = ['version' => 1, 'precondition' => $token, 'reason' => 'Intento sintético tras cambio de stock'];
        $reply = $this->postJson($path.'/approve'.$pair, $body, $auth + ['Idempotency-Key' => $key])->assertOk()
            ->assertJsonPath('state', 'review_required')->assertJsonPath('movementId', null)->assertJsonPath('deltaUnits', null)->json();
        $this->assertSame('stale', $scenario['line']->refresh()->state);
        $this->assertSame(25, $scenario['batch']->refresh()->quantity_units);
        $this->assertDatabaseCount('inventory_movements', 0);
        $this->assertSame(1, AuditLog::query()->where('event', 'stock_count_stale')->where('correlation_id', $key)->count());

        app(BlindStockCount::class)->decide($scenario['admin'], $scenario['count'], $scenario['line'], ['decision' => 'restart'] + Fixture::approval());
        $this->assertSame(2, $scenario['line']->refresh()->version);
        $this->getJson($path.'/approval-context'.$pair, $auth)->assertNotFound();
        $this->getJson(self::API.'/approval-operations/'.$key.$pair, $this->headers($scenario['admin']))->assertOk()->assertExactJson($reply);
        $this->postJson($path.'/approve'.$pair, $body, $auth + ['Idempotency-Key' => $key])->assertOk()->assertExactJson($reply);
        $this->assertDatabaseCount('inventory_movements', 0);
        $this->assertDatabaseCount('mobile_operation_receipts', 1);
    }

    public function test_foreign_pair_disagreement_shortage_and_serial_scope_cannot_be_approved(): void
    {
        $candidate = $this->scenario();
        $pair = $this->query($candidate['scope']);
        $path = $this->linePath($candidate);
        $direction = User::factory()->withRole(Role::query()->where('slug', Role::SUPERADMIN)->sole())->create(['active' => true]);
        $headers = $this->headers($direction);
        $foreignWarehouse = Warehouse::factory()->create(['active' => true, 'client_id' => null]);
        $wrong = $this->query(['warehouse_id' => $foreignWarehouse->id] + $candidate['scope']);
        $this->getJson($path.'/approval-context'.$wrong, $headers)->assertNotFound();
        $this->getJson($path.'/approval-context'.$pair, $headers)->assertOk();
        $this->getJson(self::API.'/pending'.$pair.'&limit=51', $headers)->assertUnprocessable();
        $this->postJson($path.'/approve'.$pair, ['version' => 1, 'precondition' => str_repeat('f', 64), 'reason' => 'Suficiente'],
            $headers + ['Idempotency-Key' => (string) Str::uuid()])->assertConflict();
        foreach ([
            ['origin' => 'shortage', 'location_code' => 'A-01', 'sku' => 'DEMO-CT-01', 'shortage_reference' => 'PICK-SHORT-SYNTHETIC'],
            ['second' => 17],
            ['serials' => []],
        ] as $test) {
            $ineligible = $this->scenario($test);
            $params = $this->query($ineligible['scope']);
            $this->getJson(self::API.'/pending'.$params, $headers)->assertOk()->assertJsonPath('items', []);
            $this->getJson($this->linePath($ineligible).'/approval-context'.$params, $headers)->assertNotFound();
        }
        config(['mobile.count_discrepancy_approval' => false]);
        $this->getJson(self::API.'/pending'.$pair, $headers)->assertNotFound();
        $this->assertDatabaseCount('inventory_movements', 0);
        $this->assertDatabaseCount('mobile_operation_receipts', 0);
    }

    public function test_web_can_win_the_decision_and_mobile_rolls_back_its_unused_key(): void
    {
        $scenario = $this->scenario();
        $auth = $this->headers($scenario['admin']);
        $pair = $this->query($scenario['scope']);
        $path = $this->linePath($scenario);
        $context = $this->getJson($path.'/approval-context'.$pair, $auth)->assertOk()->json();
        $key = (string) Str::uuid();
        $body = ['version' => 1, 'precondition' => $context['precondition'], 'reason' => 'Revisión sintética'];
        $this->postJson($path.'/approve'.$pair, ['reason' => '  '] + $body, $auth + ['Idempotency-Key' => $key])->assertUnprocessable();
        $this->postJson($path.'/approve'.$pair, $body + ['deltaUnits' => -5], $auth + ['Idempotency-Key' => $key])->assertUnprocessable();
        app(BlindStockCount::class)->decide($scenario['admin'], $scenario['count'], $scenario['line'], Fixture::approval());
        $this->postJson($path.'/approve'.$pair, $body, $auth + ['Idempotency-Key' => $key])->assertConflict();
        $this->getJson(self::API.'/approval-operations/'.$key.$pair, $auth)->assertNotFound();
        $this->assertDatabaseCount('inventory_movements', 1);
        $this->assertDatabaseCount('mobile_operation_receipts', 0);
        $this->assertSame('web', AuditLog::query()->where('event', 'stock_count_adjusted')->sole()->source);
    }

    public function test_standalone_fixture_audits_the_single_approval_and_removes_access(): void
    {
        $actors = Fixture::make();
        foreach (['administracion' => 'admin', 'almacen' => 'counter', 'almacen2' => 'recounter'] as $login => $actor) {
            $actors[$actor]->update(['email' => $login.'@mobile-lab.test']);
        }
        $fixture = new MobileCountDiscrepancyLabFixture('RL4700000066', approval: true);
        $manifest = $fixture->seed();
        $digest = $manifest['sha256'];
        $this->assertSame(0, $fixture->audit($digest)['countDiscrepancyApprovals']);
        $path = self::API.'/'.$manifest['countId'].'/lines/'.$manifest['lineId'];
        $pair = $this->query(['client_id' => $manifest['clientId'], 'warehouse_id' => $manifest['warehouseId']]);
        $auth = $this->headers($actors['admin']);
        $context = $this->getJson($path.'/approval-context'.$pair, $auth)->assertOk()
            ->assertJsonPath('sku', $manifest['sku'])->assertJsonPath('expectedUnits', $manifest['expectedUnits'])
            ->assertJsonPath('countedUnits', $manifest['countedUnits'])->assertJsonPath('deltaUnits', $manifest['deltaUnits'])->json();
        $key = (string) Str::uuid();
        $receiptPath = self::API.'/approval-operations/'.$key.$pair;
        $receipt = $this->postJson($path.'/approve'.$pair, [
            'version' => 1, 'precondition' => $context['precondition'], 'reason' => 'Aprobación sintética de una discrepancia',
        ], $auth + ['Idempotency-Key' => $key])->assertOk()->assertJsonPath('state', 'adjusted')->json();
        $this->getJson($receiptPath, $this->headers($actors['admin']))->assertOk()->assertExactJson($receipt);
        $this->assertSame([
            'countDiscrepancyApprovals' => 1, 'countDiscrepancyDelta' => -6,
            'countDiscrepancyReceipts' => 1, 'otherStockWrites' => 0,
        ], $fixture->audit($digest, submitted: true));
        $this->assertSame(['countDiscrepancyScopesRetired' => 3, 'countDiscrepancyClientsArchived' => 1], $fixture->close());
        $this->getJson($receiptPath, $auth)->assertNotFound();
        $this->assertDatabaseCount('inventory_movements', 2);
    }

    private function scenario(array $variation = []): array
    {
        $fixture = Fixture::make();
        $fixture['batch']->update(['quantity_units' => 24]);
        $counts = app(BlindStockCount::class);
        $scope = array_intersect_key($variation, array_flip(['location_code', 'sku', 'shortage_reference'])) + $fixture['scope'];
        $count = $counts->start($fixture['admin'], $scope, $variation['origin'] ?? 'manual');
        $line = $count->countLines()->sole();
        $counts->read($fixture['counter'], $count, $line, Fixture::reading(1, 18));
        $counts->read($fixture['recounter'], $count, $line, Fixture::reading(2, $variation['second'] ?? 18));
        if (isset($variation['serials'])) {
            $line->update(['identity' => $line->identity + ['expected_serials' => $variation['serials']]]);
        }
        $this->grant($fixture['admin'], $scope);

        return $fixture + ['count' => $count, 'line' => $line];
    }

    private function linePath(array $scenario): string
    {
        return self::API.'/'.$scenario['count']->id.'/lines/'.$scenario['line']->id;
    }

    private function query(array $scope): string
    {
        return '?'.http_build_query(['clientId' => $scope['client_id'], 'warehouseId' => $scope['warehouse_id']]);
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
}
