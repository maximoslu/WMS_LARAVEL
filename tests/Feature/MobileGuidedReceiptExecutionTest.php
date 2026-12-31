<?php

namespace Tests\Feature;

use App\Http\Middleware\MobileAwareCors;
use App\Http\Middleware\MobileLabRequest;
use App\Models\Client;
use App\Models\GoodsReceipt;
use App\Models\InventoryMovement;
use App\Models\OperationalTask;
use App\Models\OperationalTaskScope;
use App\Models\Role;
use App\Models\StockPallet;
use App\Models\User;
use App\Services\GoodsReceipts\InboundNotices;
use App\Services\Mobile\MobileSessionService;
use Database\Seeders\RoleSeeder;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use RuntimeException;
use Tests\Support\MobileGuidedReceiptFixture;
use Tests\TestCase;

final class MobileGuidedReceiptExecutionTest extends TestCase
{
    use RefreshDatabase;

    private const API = '/api/mobile/v1/tasks/';

    protected function setUp(): void
    {
        parent::setUp();
        config(['mobile.variant' => 'grouped', 'mobile.guided_receipts' => true, 'wms.pda_guided_receipts' => true]);
        $this->withoutMiddleware([MobileAwareCors::class, MobileLabRequest::class]);
        $this->seed(RoleSeeder::class);
        foreach (['administracion' => Role::ADMINISTRACION, 'almacen' => Role::ALMACEN, 'almacen2' => Role::ALMACEN] as $name => $role) {
            User::factory()->withRole(Role::query()->where('slug', $role)->sole())->create([
                'email' => $name.'@mobile-lab.test', 'active' => true,
            ]);
        }
    }

    public function test_partial_receipt_admits_only_scanned_units_and_keeps_canonical_movement_receipt_after_close(): void
    {
        [$fixture, $task, $receipt] = $this->fixture();
        $audit = new MobileGuidedReceiptFixture('RL31DEC3201');
        $this->assertSame(['guidedReceiptFixtureUntouched' => true], $audit->audit(false));
        $original = $this->headers('almacen');
        $newFamily = $this->headers('almacen');
        $other = $this->headers('almacen2');
        $path = self::API.$task->id;
        $assignment = $this->issue($task, $original);
        $context = $this->getJson($path.'/receipt-execution', $original)->assertOk()
            ->assertJsonPath('phase', 'instructed')->assertJsonPath('receiptReference', $fixture['guidedReceiptReference'])
            ->assertJsonPath('noticeReference', $fixture['guidedReceiptNotice'])->assertJsonPath('line.declaredUnits', 9)
            ->assertJsonPath('line.location', $fixture['guidedReceiptLocation'])
            ->assertJsonPath('balance', ['expectedUnits' => 9, 'receivedUnits' => 9, 'admittedUnits' => 0, 'pendingUnits' => 0])->json();
        $this->getJson('/api/mobile/v1/me', $original)->assertOk()->assertJsonFragment(['key' => 'receipts.guided.execute'])
            ->assertJsonFragment(['clientId' => $fixture['guidedReceiptClientId'], 'warehouseId' => $fixture['guidedReceiptWarehouseId']]);
        $this->getJson($path.'/receipt-execution', $other)->assertNotFound();
        $this->getJson($path.'/receipt-execution', $this->headers('administracion'))->assertForbidden();
        $input = $this->capture($fixture, $context['precondition']);
        $version = $context['version'];
        $key = (string) Str::uuid();
        $this->command($task, $newFamily, $assignment, 'confirm', $input, $key)->assertConflict()
            ->assertJsonPath('code', 'guided_receipt_assignment_unavailable');
        $this->getJson($path.'/receipt-operations/'.$key, $newFamily)->assertNotFound();
        $proof = $this->command($task, $original, $assignment, 'confirm', $input, $key)->assertOk()
            ->assertJsonPath('operationKey', $key)->assertJsonPath('action', 'confirm')->assertJsonPath('version', $version + 1)
            ->assertJsonPath('units', 6)->assertJsonPath('receiptId', 'entrada-'.$receipt->id)->json();
        $movement = InventoryMovement::query()->sole();
        $line = $receipt->lines()->sole();
        $this->assertSame((string) $movement->id, $proof['movementId']);
        $this->assertSame($movement->id, (int) $task->steps()->sole()->evidence_id);
        $this->assertSame($receipt->id, $movement->source_id);
        $this->assertSame($line->id, $movement->source_line_id);
        $this->assertSame(6, (int) $movement->units_delta);
        $this->assertSame(6, $line->quantity_units);
        $this->assertSame(6, (int) StockPallet::query()->sum('quantity_units'));
        $this->assertSame(GoodsReceipt::STATUS_CONFIRMED, $receipt->fresh()->status);
        $this->assertSame(3, app(InboundNotices::class)->summary($receipt->inboundNotice)->sole()['pending_units']);

        $this->command($task, $original, $assignment, 'confirm', $input, $key, $version)->assertOk()->assertExactJson($proof);
        $this->command($task, $original, $assignment, 'confirm', array_replace($input, ['quantityUnits' => 5]), $key, $version)->assertConflict();
        $this->getJson($path.'/receipt-operations/'.$key, $newFamily)->assertOk()->assertExactJson($proof);
        $this->getJson($path.'/receipt-operations/'.$key, $other)->assertNotFound();
        $this->getJson($path.'/receipt-execution', $original)->assertOk()->assertJsonPath('phase', 'confirmed')
            ->assertJsonPath('precondition', null)->assertJsonPath('balance.pendingUnits', 3);

        $task->update(['assignment_expires_at' => now()->subSecond()]);
        $secondAssignment = $this->acquire($task, $newFamily);
        $close = (string) Str::uuid();
        $closingVersion = $task->fresh()->version;
        $this->command($task, $newFamily, $secondAssignment, 'close', key: $close, version: $closingVersion)
            ->assertOk()->assertJsonPath('taskStatus', 'closed')->assertJsonPath('movementId', null)->assertJsonPath('version', $closingVersion + 1);
        $this->getJson($path.'/receipt-operations/'.$key, $newFamily)->assertOk()->assertExactJson($proof);
        $this->getJson($path.'/receipt-execution', $newFamily)->assertOk()->assertJsonPath('phase', 'closed');
        $this->assertDatabaseCount('inventory_movements', 1);
        $this->assertDatabaseCount('goods_dispatches', 0);
        $this->assertSame([
            'guidedReceiptAdmissions' => 1, 'guidedReceiptMovementId' => (string) $movement->id,
            'guidedReceiptAdmittedUnits' => 6, 'guidedReceiptPendingUnits' => 3, 'guidedReceiptTaskClosed' => true,
        ], $audit->audit(true));
        $this->assertSame(['guidedReceiptScopesRetired' => 3, 'guidedReceiptClientArchived' => true], $audit->close());
        $this->assertFalse(Client::query()->findOrFail($fixture['guidedReceiptClientId'])->active);
        $this->assertDatabaseCount('inventory_movements', 1);
    }

    public function test_rejects_stale_precondition_scans_and_out_of_scope_without_admitting_stock(): void
    {
        [$fixture, $task, $receipt] = $this->fixture();
        $actor = $this->headers('almacen');
        $assignment = $this->issue($task, $actor);
        $path = self::API.$task->id;
        $precondition = $this->getJson($path.'/receipt-execution', $actor)->assertOk()->json('precondition');
        $fields = $this->capture($fixture, $precondition);
        foreach ([
            ['quantityUnits' => 0], ['quantityUnits' => 10], ['quantityUnits' => '6'],
            ['article' => 'SKU-INCORRECTO'], ['location' => 'DESTINO-INCORRECTO'], ['lot' => null], ['serials' => []],
        ] as $invalid) {
            $this->command($task, $actor, $assignment, 'confirm', array_replace($fields, $invalid))->assertUnprocessable();
        }
        $this->command($task, $actor, $assignment, 'close')->assertConflict()->assertJsonPath('code', 'guided_receipt_review_required');
        $receipt->lines()->sole()->update(['quantity_units' => 8]);
        $this->command($task, $actor, $assignment, 'confirm', $fields)->assertConflict()
            ->assertJsonPath('code', 'guided_receipt_review_required');
        $this->getJson($path.'/receipt-execution', $actor)->assertOk()->assertJsonPath('line.declaredUnits', 8);
        $this->assertDatabaseCount('inventory_movements', 0);
        $this->assertDatabaseCount('stock_pallets', 0);
        $this->assertSame(OperationalTask::IN_PROGRESS, $task->steps()->sole()->status);
        $line = $receipt->lines()->sole();
        $line->update(['units_per_pallet' => 4]);
        $this->getJson($path.'/receipt-execution', $actor)->assertNotFound();
        $this->command($task, $actor, $assignment, 'confirm', $fields)->assertNotFound();
        $line->update(['units_per_pallet' => 0]);
        $receipt->update(['notify_on_confirmation' => true]);
        $this->getJson($path.'/receipt-execution', $actor)->assertNotFound();
        $this->command($task, $actor, $assignment, 'confirm', $fields)->assertNotFound();

        config(['mobile.guided_receipts' => false]);
        $this->getJson('/api/mobile/v1/me', $actor)->assertOk()->assertJsonMissing(['key' => 'receipts.guided.execute']);
    }

    public function test_failed_operation_event_rolls_back_stock_and_can_retry_the_same_intention(): void
    {
        [$fixture, $task, $receipt] = $this->fixture();
        $actor = $this->headers('almacen');
        $assignment = $this->issue($task, $actor);
        $path = self::API.$task->id;
        $precondition = $this->getJson($path.'/receipt-execution', $actor)->assertOk()->json('precondition');
        $input = $this->capture($fixture, $precondition);
        $key = (string) Str::uuid();
        $failEvent = true;
        DB::listen(static function (QueryExecuted $query) use (&$failEvent): void {
            if ($failEvent && str_starts_with($query->sql, 'insert into "operational_task_events"')) {
                throw new RuntimeException('fixture: guided receipt event failed');
            }
        });

        $this->command($task, $actor, $assignment, 'confirm', $input, $key)->assertInternalServerError();
        $this->getJson($path.'/receipt-operations/'.$key, $actor)->assertNotFound();
        $this->assertSame(9, $receipt->lines()->sole()->quantity_units);
        $this->assertFalse($receipt->fresh()->hasStockApplied());
        $this->assertDatabaseCount('inventory_movements', 0);
        $this->assertDatabaseCount('stock_pallets', 0);
        $failEvent = false;
        $this->command($task, $actor, $assignment, 'confirm', $input, $key)->assertOk()->assertJsonPath('units', 6);
        $this->assertDatabaseCount('inventory_movements', 1);

        (new MobileGuidedReceiptFixture('RL31DEC3202'))->seed();
        $actorId = User::query()->where('email', 'almacen@mobile-lab.test')->sole()->id;
        OperationalTaskScope::query()->where('user_id', $actorId)->where('client_id', $task->client_id)
            ->where('warehouse_id', $task->warehouse_id)->update(['enabled' => false]);
        $this->getJson($path.'/receipt-operations/'.$key, $actor)->assertNotFound();
    }

    private function fixture(): array
    {
        $manifest = (new MobileGuidedReceiptFixture('RL31DEC3201'))->seed();
        $task = OperationalTask::query()->findOrFail($manifest['guidedReceiptTaskId']);
        $receipt = GoodsReceipt::query()->findOrFail($manifest['guidedReceiptId']);
        OperationalTaskScope::query()->create([
            'client_id' => $task->client_id, 'warehouse_id' => $task->warehouse_id,
            'user_id' => User::query()->where('email', 'almacen2@mobile-lab.test')->sole()->id, 'enabled' => true,
        ]);

        return [$manifest, $task, $receipt];
    }

    private function capture(array $fixture, string $precondition): array
    {
        return [
            'precondition' => $precondition, 'quantityUnits' => $fixture['guidedReceiptAcceptedUnits'],
            'article' => $fixture['guidedReceiptArticle'], 'location' => $fixture['guidedReceiptLocation'],
            'lot' => $fixture['guidedReceiptLot'],
        ];
    }

    private function acquire(OperationalTask $task, array $actor): string
    {
        $assignment = (string) Str::uuid();
        $this->postJson(self::API.$task->id.'/assignment', ['version' => $task->fresh()->version],
            $actor + ['Idempotency-Key' => $assignment])->assertOk()->assertJsonPath('assignment.id', $assignment);

        return $assignment;
    }

    private function issue(OperationalTask $task, array $actor): string
    {
        $assignment = $this->acquire($task, $actor);
        $this->command($task, $actor, $assignment, 'start')->assertOk();
        $this->command($task, $actor, $assignment, 'issue')->assertOk();

        return $assignment;
    }

    private function command(OperationalTask $task, array $actor, string $assignment, string $action, array $fields = [], ?string $key = null, ?int $version = null): TestResponse
    {
        return $this->postJson(self::API.$task->id.'/receipt-actions', [
            'action' => $action, 'assignmentId' => $assignment, 'version' => $version ?? $task->fresh()->version,
        ] + $fields, $actor + ['Idempotency-Key' => $key ?? (string) Str::uuid()]);
    }

    private function headers(string $actor): array
    {
        $user = User::query()->where('email', $actor.'@mobile-lab.test')->sole();
        $session = app(MobileSessionService::class)->signIn(
            Request::create('https://localhost:18191'), $user->email, 'password',
            ['id' => (string) Str::uuid(), 'platform' => 'web'],
        );

        return ['X-Mobile-Revision' => '1', 'Authorization' => 'Bearer '.$session['accessToken']];
    }
}
