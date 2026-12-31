<?php

namespace Tests\Feature;

use App\Http\Middleware\MobileAwareCors;
use App\Http\Middleware\MobileLabRequest;
use App\Models\AuditLog;
use App\Models\GuidedPickingRun;
use App\Models\InventoryMovement;
use App\Models\OperationalTaskScope;
use App\Models\Role;
use App\Models\StockInventorySchedule;
use App\Models\StockInventorySession;
use App\Models\User;
use App\Services\Mobile\MobileSessionService;
use App\Services\Stock\BlindStockCount;
use App\Services\Stock\PickingShortageCounts;
use App\Services\Stock\StockAvailability;
use Database\Seeders\RoleSeeder;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;
use Tests\Support\MobilePickingLabFixture;
use Tests\Support\MobilePickingShortageReconciliationFixture;
use Tests\Support\MobilePickingShortageReviewFixture;
use Tests\TestCase;

final class MobilePickingShortageReaderTest extends TestCase
{
    use RefreshDatabase;

    private const API = '/api/mobile/v1/tasks/picking/shortages/';

    protected function setUp(): void
    {
        parent::setUp();
        config(['mobile.picking_shortage_read' => true, 'wms.picking_laboratory' => true]);
        $this->withoutMiddleware([MobileAwareCors::class, MobileLabRequest::class]);
        $this->seed(RoleSeeder::class);
        foreach ([
            'administracion' => Role::ADMINISTRACION, 'direccion' => Role::SUPERADMIN,
            'almacen' => Role::ALMACEN, 'almacen2' => Role::ALMACEN,
        ] as $name => $role) {
            User::factory()->withRole(Role::query()->where('slug', $role)->sole())->create([
                'email' => $name.'@mobile-lab.test', 'active' => true,
            ]);
        }
    }

    public function test_reader_tracks_canonical_count_and_explicit_reconciliation_without_disclosing_readings(): void
    {
        [$fixture, $run, $reference] = $this->report('RL30DEC32F7');
        $url = $this->url($reference, $fixture);
        $admin = $this->actor('administracion');
        $headers = $this->headers($admin);
        $actor = $this->actor('almacen');
        $reserve = $run->lines()->sole()->reservation;
        $stock = $reserve->batch()->firstOrFail()->getRawOriginal();
        $movementCount = InventoryMovement::query()->count();

        $reported = $this->getJson($url, $headers)->assertOk()
            ->assertJsonPath('reference', $reference)->assertJsonPath('runId', $fixture['pickingId'])
            ->assertJsonPath('clientId', $fixture['pickingClientId'])->assertJsonPath('warehouseId', $fixture['pickingWarehouseId'])
            ->assertJsonPath('orderReference', $fixture['pickingOrderReference'])->assertJsonPath('sku', $fixture['pickingSku'])
            ->assertJsonPath('location', $fixture['pickingLocation'])->assertJsonPath('pickedUnits', 6)->assertJsonPath('missingUnits', 3)
            ->assertJsonPath('reconciliation', ['state' => 'reported', 'reconciledAt' => null])->json();
        $this->assertSame([
            'reference', 'runId', 'clientId', 'warehouseId', 'orderReference', 'sku', 'location',
            'pickedUnits', 'missingUnits', 'reportedAt', 'reconciliation',
        ], array_keys($reported));

        StockInventorySchedule::query()->create([
            'created_by' => $admin->id, 'scope' => [
                'client_id' => (int) $fixture['pickingClientId'], 'warehouse_id' => (int) $fixture['pickingWarehouseId'],
                'zone' => 'PICK-A', 'counter_id' => $actor->id, 'recounter_id' => $this->actor('almacen2')->id,
            ], 'interval_days' => 7, 'next_date' => today(), 'active' => true,
        ]);
        $review = app(PickingShortageCounts::class);
        $this->assertSame(1, $review->generate());
        $session = StockInventorySession::query()->sole();
        $this->getJson($url, $headers)->assertOk()->assertExactJson(array_replace($reported, [
            'reconciliation' => ['state' => 'counting', 'reconciledAt' => null],
        ]));

        app(BlindStockCount::class)->read($actor, $session, $session->countLines()->sole(), [
            'round' => 1, 'version' => 1, 'physical' => 9, 'location' => $fixture['pickingLocation'],
            'item' => $fixture['pickingSku'], 'lot' => $fixture['pickingLot'],
        ]);
        $this->getJson($url, $headers)->assertOk()->assertExactJson(array_replace($reported, [
            'reconciliation' => ['state' => 'count_closed', 'reconciledAt' => null],
        ]));

        $review->reconcile($admin, $session, 'Cotejado en el recuento vigente');
        $reconciled = $this->getJson($url, $headers)->assertOk()->assertJsonPath('reconciliation.state', 'reconciled')->json();
        $this->assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}Z$/', $reconciled['reconciliation']['reconciledAt']);
        $this->assertSame($reported['reportedAt'], $reconciled['reportedAt']);
        $this->assertSame(9, $reserve->fresh()->remaining_units);
        $this->assertSame($stock, $reserve->batch()->firstOrFail()->getRawOriginal());
        $this->assertDatabaseCount('inventory_movements', $movementCount);
        $this->assertDatabaseCount('packing_jobs', 0);
        $this->assertDatabaseCount('goods_dispatches', 0);
    }

    public function test_reference_lookup_is_exact_and_keeps_canonical_role_and_live_scope(): void
    {
        [$fixture, , $reference] = $this->report('RL30DEC32F7');
        [$outside, , $outsideReference] = $this->report('RL30DEC32F8');
        $admin = $this->actor('administracion');
        $headers = $this->headers($admin);
        $executive = $this->headers($this->actor('direccion'));
        $warehouse = $this->headers($this->actor('almacen'));
        $url = $this->url($reference, $fixture);

        $this->getJson($url, $headers)->assertOk();
        $this->getJson($url, $executive)->assertOk();
        $this->getJson($url, $warehouse)->assertForbidden();
        $this->getJson('/api/mobile/v1/me', $warehouse)->assertOk()->assertJsonMissing(['key' => 'picking.shortages.read']);
        $this->getJson('/api/mobile/v1/me', $headers)->assertOk()->assertJsonFragment(['key' => 'picking.shortages.read'])
            ->assertJsonFragment(['clientId' => $fixture['pickingClientId'], 'warehouseId' => $fixture['pickingWarehouseId']]);
        $this->getJson($this->url($reference, $outside), $headers)->assertNotFound();
        $this->getJson($this->url($outsideReference, array_replace($outside, ['pickingWarehouseId' => $fixture['pickingWarehouseId']])), $headers)
            ->assertNotFound();
        $this->getJson(self::API.$reference, $headers)->assertUnprocessable();
        $this->getJson($this->url('PICK-SHORT-999999', $fixture), $headers)->assertNotFound();
        $this->getJson($this->url('PICK-SHORT-0001', $fixture), $headers)->assertNotFound();
        OperationalTaskScope::query()->where('user_id', $admin->id)->where('client_id', $fixture['pickingClientId'])
            ->where('warehouse_id', $fixture['pickingWarehouseId'])->update(['enabled' => false]);
        $this->getJson($url, $headers)->assertNotFound();
        $this->getJson($this->url($outsideReference, $outside), $headers)->assertOk();
        $this->getJson($url, $executive)->assertOk();
        DB::table('warehouses')->where('id', $fixture['pickingWarehouseId'])->update(['active' => false]);
        $this->getJson($url, $executive)->assertNotFound();

        config(['mobile.picking_shortage_read' => false]);
        $this->getJson($this->url($outsideReference, $outside), $headers)->assertNotFound();
        $this->getJson('/api/mobile/v1/me', $headers)->assertOk()->assertJsonMissing(['key' => 'picking.shortages.read']);
    }

    public function test_reconciles_one_current_closed_count_and_recovers_only_the_creators_receipt(): void
    {
        [$fixture, $run, $reference] = $this->report('RL31DEC86A01');
        [$foreign, , $foreignReference] = $this->report('RL31DEC86A02');
        $actor = $this->actor('administracion');
        $admin = $this->headers($actor);
        $newFamily = $this->headers($actor);
        $warehouse = $this->headers($this->actor('almacen'));
        $direction = $this->headers($this->actor('direccion'));
        $peerActor = User::factory()->withRole(Role::query()->where('slug', Role::ADMINISTRACION)->sole())->create();
        $peer = $this->headers($peerActor);
        OperationalTaskScope::query()->create([
            'user_id' => $peerActor->id, 'client_id' => $fixture['pickingClientId'], 'warehouse_id' => $fixture['pickingWarehouseId'], 'enabled' => true,
        ]);
        OperationalTaskScope::query()->where('user_id', $actor->id)->where('client_id', $foreign['pickingClientId'])
            ->where('warehouse_id', $foreign['pickingWarehouseId'])->update(['enabled' => false]);

        $contextPath = $this->reconciliationUrl($fixture, $reference, 'reconciliation-context');
        $writePath = $this->reconciliationUrl($fixture, $reference, 'reconcile');
        $this->getJson($contextPath, $admin)->assertNotFound();
        config(['mobile.variant' => 'grouped', 'mobile.picking_shortage_reconcile' => true]);
        $this->getJson($contextPath, $admin)->assertOk()->assertJsonPath('state', 'reported')->assertJsonPath('countId', null);
        $this->getJson($contextPath, $warehouse)->assertForbidden();
        $this->getJson($contextPath, $direction)->assertForbidden();
        $this->getJson($this->reconciliationUrl($foreign, $foreignReference, 'reconciliation-context'), $admin)->assertNotFound();
        $session = $this->startShortageCount($fixture, $reference);
        $this->getJson($contextPath, $admin)->assertOk()->assertJsonPath('state', 'counting')->assertJsonPath('precondition', null);

        $key = (string) Str::uuid();
        $receiptPath = $this->reconciliationUrl($fixture, $reference, 'reconciliation-operations/'.$key);
        $writer = $admin + ['Idempotency-Key' => $key];
        $this->postJson($writePath, ['countId' => $session->uuid, 'precondition' => str_repeat('0', 64), 'reason' => 'Aún abierto'], $writer)
            ->assertConflict()->assertJsonPath('code', 'picking_shortage_count_unavailable');
        $this->closeShortageCount($fixture, $session);
        $context = $this->getJson($contextPath, $admin)->assertOk()->assertJsonPath('state', 'count_closed')
            ->assertJsonPath('countId', $session->uuid)->assertJsonMissingPath('expectedUnits')->assertJsonMissingPath('readings')->json();
        $this->assertMatchesRegularExpression('/^[0-9a-f]{64}$/', $context['precondition']);
        $this->getJson('/api/mobile/v1/me', $admin)->assertOk()->assertJsonFragment(['key' => 'picking.shortages.reconcile']);
        $this->getJson('/api/mobile/v1/me', $direction)->assertOk()->assertJsonMissing(['key' => 'picking.shortages.reconcile']);
        $hold = $run->lines()->sole()->reservation;
        $batch = $hold->batch;
        $stock = $batch->getRawOriginal();
        $reservation = $hold->getRawOriginal();
        $availability = app(StockAvailability::class)->forBatches([$batch])->all();
        $movements = InventoryMovement::query()->count();

        $body = ['countId' => $context['countId'], 'precondition' => $context['precondition'], 'reason' => '  Conciliación sintética vigente  '];
        $this->postJson($writePath, array_replace($body, ['countId' => (string) Str::uuid()]), $writer)->assertConflict();
        $this->postJson($writePath, array_replace($body, ['reason' => '   ']), $writer)->assertUnprocessable();
        $proof = $this->postJson($writePath, $body, $writer)->assertOk()->assertJsonPath('state', 'reconciled')
            ->assertJsonPath('countClosedAt', $context['countClosedAt'])->assertJsonPath('countId', $session->uuid)
            ->assertJsonPath('operationKey', $key)->assertJsonPath('correlationId', $key)->assertJsonMissingPath('reason')->json();
        $this->postJson($writePath, $body, $writer)->assertOk()->assertExactJson($proof);
        $this->postJson($writePath, array_replace($body, ['reason' => 'Otro motivo']), $writer)->assertConflict()
            ->assertJsonPath('code', 'idempotency_conflict');
        $this->getJson($receiptPath, $newFamily)->assertOk()->assertExactJson($proof);
        $this->getJson($receiptPath, $peer)->assertNotFound();
        $this->getJson($receiptPath, $direction)->assertForbidden();
        $this->getJson($contextPath, $admin)->assertOk()->assertJsonPath('state', 'reconciled')->assertJsonPath('precondition', null);
        $this->getJson($this->url($reference, $fixture), $admin)->assertOk()->assertJsonPath('reconciliation.reconciledAt', $proof['reconciledAt']);
        app(PickingShortageCounts::class)->reconcile($actor, $session, 'Reintento por Web');
        $event = AuditLog::query()->where('event', 'picking_shortage_count_reconciled')->sole();
        $this->assertSame('mobile', $event->source);
        $this->assertSame('Conciliación sintética vigente', $event->new_values['reason']);
        $this->assertSame($key, $event->correlation_id);
        $this->assertDatabaseCount('mobile_operation_receipts', 1);
        $this->assertSame($stock, $batch->fresh()->getRawOriginal());
        $this->assertSame($reservation, $hold->fresh()->getRawOriginal());
        $this->assertSame($availability, app(StockAvailability::class)->forBatches([$batch->fresh()])->all());
        $this->assertDatabaseCount('inventory_movements', $movements);
        OperationalTaskScope::query()->where('user_id', $actor->id)->where('client_id', $fixture['pickingClientId'])->update(['enabled' => false]);
        $this->getJson($receiptPath, $newFamily)->assertNotFound();
    }

    public function test_reconciliation_rejects_stale_stock_a_web_winner_and_rolls_back_a_failed_mobile_audit(): void
    {
        [$fixture, $run, $reference] = $this->report('RL31DEC86B01');
        $actor = $this->actor('administracion');
        $admin = $this->headers($actor);
        config(['mobile.variant' => 'grouped', 'mobile.picking_shortage_reconcile' => true]);
        $count = $this->startShortageCount($fixture, $reference);
        $this->closeShortageCount($fixture, $count);
        $path = $this->reconciliationUrl($fixture, $reference, 'reconcile');
        $contextPath = $this->reconciliationUrl($fixture, $reference, 'reconciliation-context');
        $context = $this->getJson($contextPath, $admin)->assertOk()->json();
        $key = (string) Str::uuid();
        $writer = $admin + ['Idempotency-Key' => $key];
        $body = ['countId' => $count->uuid, 'precondition' => $context['precondition'], 'reason' => 'Conciliación movil'];
        $failAudit = true;
        DB::listen(static function (QueryExecuted $query) use (&$failAudit): void {
            if ($failAudit && str_starts_with($query->sql, 'insert into "audit_logs"')
                && in_array('picking_shortage_count_reconciled', $query->bindings, true)) {
                throw new RuntimeException('fixture: reconciliation audit failure');
            }
        });
        $this->postJson($path, $body, $writer)->assertInternalServerError();
        $failAudit = false;
        $this->assertDatabaseHas('guided_picking_shortages', ['reference' => $reference, 'reconciled_at' => null]);
        $this->assertDatabaseHas('inventory_shortage_cursors', ['reference' => $reference, 'result' => 'created']);
        $this->assertDatabaseCount('mobile_operation_receipts', 0);

        // Change only the isolated fixture between the original proof and the POST.
        $batch = $run->lines()->sole()->reservation->batch;
        $batch->update(['quantity_units' => 10]);
        $this->getJson($contextPath, $admin)->assertOk()->assertJsonPath('state', 'count_closed')->assertJsonPath('precondition', null);
        $this->postJson($path, $body, $writer)->assertConflict()->assertJsonPath('code', 'picking_shortage_count_unavailable');
        $replacement = app(PickingShortageCounts::class)->repeat($actor, $count, 'Fotografía de stock obsoleta');
        $this->closeShortageCount($fixture, $replacement, 10);
        $this->postJson($path, $body, $writer)->assertConflict()->assertJsonPath('code', 'picking_shortage_count_unavailable');
        $new = $this->getJson($contextPath, $admin)->assertOk()->assertJsonPath('countId', $replacement->uuid)->json();
        app(PickingShortageCounts::class)->reconcile($actor, $replacement, 'Web confirma primero');
        $this->postJson($path, array_replace($body, ['countId' => $new['countId'], 'precondition' => $new['precondition']]), $writer)->assertConflict();
        $this->getJson($this->reconciliationUrl($fixture, $reference, 'reconciliation-operations/'.$key), $admin)->assertNotFound();
        $this->assertSame('web', AuditLog::query()->where('event', 'picking_shortage_count_reconciled')->sole()->source);
        $this->assertDatabaseCount('mobile_operation_receipts', 0);
    }

    public function test_reconciliation_cohort_keeps_the_count_and_stock_and_retires_both_synthetic_clients(): void
    {
        $fixture = new MobilePickingShortageReconciliationFixture('RL31DEC86C01');
        config([
            'mobile.variant' => 'grouped', 'mobile.picking_shortage_reconcile' => true,
            'queue.default' => 'database', 'queue.connections.database.connection' => 'sqlite',
            'queue.connections.database.table' => 'jobs', 'queue.connections.database.queue' => $fixture->queueName(),
        ]);
        $manifest = $fixture->seed();
        $pair = ['pickingClientId' => $manifest['clientId'], 'pickingWarehouseId' => $manifest['warehouseId']];
        $outside = ['pickingClientId' => $manifest['otherClientId'], 'pickingWarehouseId' => $manifest['otherWarehouseId']];
        $writer = $this->headers($this->actor('administracion'));
        $peerActor = User::query()->where('email', $manifest['otherAdminLogin'])->sole();
        $peer = $this->headers($peerActor);
        $this->getJson($this->reconciliationUrl($outside, $manifest['otherReference'], 'reconciliation-context'), $writer)->assertNotFound();
        $contextPath = $this->reconciliationUrl($pair, $manifest['reference'], 'reconciliation-context');
        $context = $this->getJson($contextPath, $writer)->assertOk()->assertJsonPath('countId', $manifest['countId'])
            ->assertJsonPath('countClosedAt', $manifest['countClosedAt'])->json();
        $key = (string) Str::uuid();
        $writePath = $this->reconciliationUrl($pair, $manifest['reference'], 'reconcile');
        $this->postJson($writePath, ['countId' => $manifest['countId'], 'precondition' => $context['precondition'], 'reason' => $manifest['reason']],
            $writer + ['Idempotency-Key' => $key])->assertOk()->assertJsonPath('state', 'reconciled');
        $this->getJson($contextPath, $peer)->assertOk()->assertJsonPath('state', 'reconciled')->assertJsonPath('precondition', null);
        $this->getJson($this->reconciliationUrl($pair, $manifest['reference'], 'reconciliation-operations/'.$key), $peer)->assertNotFound();
        $this->assertSame(1, $fixture->audit($manifest['baseline'], true)['pickingShortageReconciliationReceipts']);
        $this->assertSame([
            'pickingShortageReconciliationScopesRetired' => 6, 'pickingShortageReconciliationClientsArchived' => 2,
            'pickingShortageReconciliationWarehousesRetired' => 2, 'pickingShortageReconciliationSchedulesRetired' => 1,
            'pickingShortageReconciliationPeerRetired' => true,
        ], $fixture->close());
        $this->getJson($contextPath, $peer)->assertUnauthorized();
        $this->assertSame(StockInventorySession::STATUS_COMPLETED, StockInventorySession::query()->sole()->status);
    }

    public function test_repeats_a_stale_closed_count_once_and_recovers_the_original_receipt_after_the_new_count_closes(): void
    {
        [$fixture, $run, $reference] = $this->report('RL31DEC87A01');
        $actor = $this->actor('administracion');
        $admin = $this->headers($actor);
        $contextPath = $this->reconciliationUrl($fixture, $reference, 'repeat-context');
        $writePath = $this->reconciliationUrl($fixture, $reference, 'repeat');
        $this->getJson($contextPath, $admin)->assertNotFound();
        config(['mobile.variant' => 'grouped', 'mobile.picking_shortage_repeat' => true]);
        $this->getJson('/api/mobile/v1/me', $admin)->assertOk()
            ->assertJsonFragment(['key' => 'picking.shortages.repeat'])->assertJsonMissing(['key' => 'picking.shortages.reconcile']);
        $this->getJson($contextPath, $this->headers($this->actor('direccion')))->assertForbidden();
        $this->getJson($contextPath, $this->headers($this->actor('almacen')))->assertForbidden();
        $this->getJson($contextPath, $admin)->assertOk()->assertJsonPath('state', 'reported')->assertJsonPath('precondition', null);

        $old = $this->startShortageCount($fixture, $reference);
        $this->getJson($contextPath, $admin)->assertOk()->assertJsonPath('state', 'counting')->assertJsonPath('precondition', null);
        $this->closeShortageCount($fixture, $old);
        $original = $old->fresh()->getRawOriginal();
        $hold = $run->lines()->sole()->reservation;
        $batch = $hold->batch;
        $batch->update(['quantity_units' => 10]);
        $stock = $batch->fresh()->getRawOriginal();
        $reservation = $hold->fresh()->getRawOriginal();
        $availability = app(StockAvailability::class)->forBatches([$batch->fresh()])->all();
        $movements = InventoryMovement::query()->count();

        $context = $this->getJson($contextPath, $admin)->assertOk()->assertJsonPath('state', 'count_closed')
            ->assertJsonPath('countId', $old->uuid)->assertJsonMissingPath('expectedUnits')->assertJsonMissingPath('readings')->json();
        $body = ['countId' => $old->uuid, 'precondition' => $context['precondition'], 'reason' => 'Repetir el recuento sintético'];
        $key = (string) Str::uuid();
        $headers = $admin + ['Idempotency-Key' => $key];
        $receiptPath = $this->reconciliationUrl($fixture, $reference, 'repeat-operations/'.$key);
        $this->postJson($writePath, array_replace($body, ['reason' => '   ']), $headers)->assertUnprocessable();
        $this->postJson($writePath, array_replace($body, ['precondition' => str_repeat('0', 64)]), $headers)
            ->assertConflict()->assertJsonPath('code', 'picking_shortage_count_unavailable');
        $receipt = $this->postJson($writePath, $body, $headers)->assertOk()->assertJsonPath('state', 'counting')
            ->assertJsonPath('previousCountId', $old->uuid)->assertJsonPath('previousCountClosedAt', $context['countClosedAt'])
            ->assertJsonPath('operationKey', $key)->assertJsonPath('correlationId', $key)->assertJsonMissingPath('reason')->json();
        $this->postJson($writePath, $body, $headers)->assertOk()->assertExactJson($receipt);
        $this->postJson($writePath, array_replace($body, ['reason' => 'Otro motivo']), $headers)
            ->assertConflict()->assertJsonPath('code', 'idempotency_conflict');
        $this->postJson($writePath, $body, $admin + ['Idempotency-Key' => (string) Str::uuid()])
            ->assertConflict()->assertJsonPath('code', 'picking_shortage_count_unavailable');

        $next = StockInventorySession::query()->where('uuid', $receipt['countId'])->sole();
        $this->assertSame([$old->id, $old->counter_id, $old->recounter_id],
            [$next->scope_filters['shortage_replaces'], $next->counter_id, $next->recounter_id]);
        $this->assertCount(0, $next->countLines()->sole()->readings);
        $this->assertSame($next->id, app(PickingShortageCounts::class)->repeat($actor, $old, 'Repetición desde Web')->id);
        $this->getJson($contextPath, $admin)->assertOk()->assertJsonPath('state', 'counting')
            ->assertJsonPath('countId', $next->uuid)->assertJsonPath('precondition', null);
        $this->assertSame($original, $old->fresh()->getRawOriginal());
        $this->assertSame($stock, $batch->fresh()->getRawOriginal());
        $this->assertSame($reservation, $hold->fresh()->getRawOriginal());
        $this->assertSame($availability, app(StockAvailability::class)->forBatches([$batch->fresh()])->all());
        $this->assertDatabaseCount('inventory_movements', $movements);

        $this->closeShortageCount($fixture, $next, 10);
        $this->getJson($contextPath, $admin)->assertOk()->assertJsonPath('state', 'count_closed')->assertJsonPath('countId', $next->uuid);
        $newFamily = $this->headers($actor);
        $this->getJson($receiptPath, $newFamily)->assertOk()->assertExactJson($receipt);
        $event = AuditLog::query()->where('event', 'picking_shortage_count_repeated')->sole();
        $this->assertSame([$key, 'mobile', $next->id, $body['reason']],
            [$event->correlation_id, $event->source, (int) $event->auditable_id, $event->new_values['reason']]);
        $this->assertDatabaseCount('mobile_operation_receipts', 1);
        $this->assertDatabaseCount('stock_inventory_sessions', 2);
        OperationalTaskScope::query()->where('user_id', $actor->id)->where('client_id', $fixture['pickingClientId'])->update(['enabled' => false]);
        $this->getJson($receiptPath, $newFamily)->assertNotFound();
    }

    public function test_repeat_rolls_back_if_its_audit_fails_and_does_not_claim_a_web_replacement(): void
    {
        [$fixture, , $reference] = $this->report('RL31DEC87B01');
        $actor = $this->actor('administracion');
        $admin = $this->headers($actor);
        config(['mobile.variant' => 'grouped', 'mobile.picking_shortage_repeat' => true]);
        $old = $this->startShortageCount($fixture, $reference);
        $this->closeShortageCount($fixture, $old);
        $context = $this->getJson($this->reconciliationUrl($fixture, $reference, 'repeat-context'), $admin)->assertOk()->json();
        $body = ['countId' => $old->uuid, 'precondition' => $context['precondition'], 'reason' => 'Repetición sintética'];
        $key = (string) Str::uuid();
        $writePath = $this->reconciliationUrl($fixture, $reference, 'repeat');
        $headers = $admin + ['Idempotency-Key' => $key];
        $failAudit = true;
        DB::listen(static function (QueryExecuted $query) use (&$failAudit): void {
            if ($failAudit && str_starts_with($query->sql, 'insert into "audit_logs"')
                && in_array('picking_shortage_count_repeated', $query->bindings, true)) {
                throw new RuntimeException('fixture: repeat audit failure');
            }
        });
        $this->postJson($writePath, $body, $headers)->assertInternalServerError();
        $failAudit = false;
        $this->assertDatabaseHas('inventory_shortage_cursors', ['reference' => $reference, 'stock_inventory_session_id' => $old->id]);
        $this->assertDatabaseCount('stock_inventory_sessions', 1);
        $this->assertDatabaseCount('mobile_operation_receipts', 0);

        $next = app(PickingShortageCounts::class)->repeat($actor, $old, 'Web repite primero');
        $this->postJson($writePath, $body, $headers)->assertConflict()->assertJsonPath('code', 'picking_shortage_count_unavailable');
        $this->getJson($this->reconciliationUrl($fixture, $reference, 'repeat-operations/'.$key), $admin)->assertNotFound();
        $this->assertDatabaseHas('inventory_shortage_cursors', ['reference' => $reference, 'stock_inventory_session_id' => $next->id]);
        $this->assertSame('web', AuditLog::query()->where('event', 'picking_shortage_count_repeated')->sole()->source);
        $this->assertDatabaseCount('mobile_operation_receipts', 0);
        $this->assertDatabaseCount('stock_inventory_sessions', 2);
    }

    public function test_repeat_cohort_audits_the_replacement_and_retires_access_to_both_pairs(): void
    {
        $fixture = new MobilePickingShortageReconciliationFixture('RL31DEC87C01', repeat: true);
        config([
            'mobile.variant' => 'grouped', 'mobile.picking_shortage_repeat' => true,
            'queue.default' => 'database', 'queue.connections.database.connection' => 'sqlite',
            'queue.connections.database.table' => 'jobs', 'queue.connections.database.queue' => $fixture->queueName(),
        ]);
        $manifest = $fixture->seed();
        $pair = ['pickingClientId' => $manifest['clientId'], 'pickingWarehouseId' => $manifest['warehouseId']];
        $outside = ['pickingClientId' => $manifest['otherClientId'], 'pickingWarehouseId' => $manifest['otherWarehouseId']];
        $writer = $this->headers($this->actor('administracion'));
        $peer = $this->headers(User::query()->where('email', $manifest['otherAdminLogin'])->sole());
        $this->getJson($this->reconciliationUrl($outside, $manifest['otherReference'], 'repeat-context'), $writer)->assertNotFound();
        $contextPath = $this->reconciliationUrl($pair, $manifest['reference'], 'repeat-context');
        $context = $this->getJson($contextPath, $writer)->assertOk()->assertJsonPath('countId', $manifest['countId'])
            ->assertJsonPath('countClosedAt', $manifest['countClosedAt'])->json();
        $key = (string) Str::uuid();
        $writePath = $this->reconciliationUrl($pair, $manifest['reference'], 'repeat');
        $receiptPath = $this->reconciliationUrl($pair, $manifest['reference'], 'repeat-operations/'.$key);
        $receipt = $this->postJson($writePath, ['countId' => $manifest['countId'], 'precondition' => $context['precondition'], 'reason' => $manifest['reason']],
            $writer + ['Idempotency-Key' => $key])->assertOk()->assertJsonPath('state', 'counting')->json();
        $this->getJson($contextPath, $peer)->assertOk()->assertJsonPath('state', 'counting')->assertJsonPath('precondition', null);
        $this->getJson($receiptPath, $peer)->assertNotFound();
        $this->assertSame([
            'pickingShortageRepetitions' => 1, 'pickingShortageRepetitionReceipts' => 1,
            'pickingShortageRepetitionPreviousCount' => $manifest['countId'], 'pickingShortageRepetitionCurrentCount' => $receipt['countId'],
            'pickingShortageRepetitionState' => StockInventorySession::STATUS_IN_PROGRESS, 'pickingShortageRepetitionReservedUnits' => 9,
            'pickingShortageRepetitionNewMovements' => 0, 'pickingShortageRepetitionAvailabilityDelta' => 0,
        ], $fixture->auditRepeat($manifest['baseline'], $manifest['countId'], true));
        $this->assertSame([
            'pickingShortageReconciliationScopesRetired' => 6, 'pickingShortageReconciliationClientsArchived' => 2,
            'pickingShortageReconciliationWarehousesRetired' => 2, 'pickingShortageReconciliationSchedulesRetired' => 1,
            'pickingShortageReconciliationPeerRetired' => true,
        ], $fixture->close());
        $this->getJson($contextPath, $peer)->assertUnauthorized();
        $this->getJson($receiptPath, $writer)->assertNotFound();
    }

    private function reconciliationUrl(array $fixture, string $reference, string $action): string
    {
        return self::API.$reference.'/'.$action.'?'.http_build_query([
            'clientId' => $fixture['pickingClientId'], 'warehouseId' => $fixture['pickingWarehouseId'],
        ]);
    }

    private function startShortageCount(array $fixture, string $reference): StockInventorySession
    {
        StockInventorySchedule::query()->create([
            'created_by' => $this->actor('administracion')->id, 'scope' => [
                'client_id' => (int) $fixture['pickingClientId'], 'warehouse_id' => (int) $fixture['pickingWarehouseId'],
                'zone' => 'PICK-A', 'counter_id' => $this->actor('almacen')->id, 'recounter_id' => $this->actor('almacen2')->id,
            ], 'interval_days' => 7, 'next_date' => today(), 'active' => true,
        ]);
        $this->assertSame(1, app(PickingShortageCounts::class)->generate($reference));
        $sessionId = DB::table('inventory_shortage_cursors')->where('reference', $reference)->value('stock_inventory_session_id');

        return StockInventorySession::query()->findOrFail($sessionId);
    }

    private function closeShortageCount(array $fixture, StockInventorySession $count, int $units = 9): void
    {
        app(BlindStockCount::class)->read($this->actor('almacen'), $count, $count->countLines()->sole(), [
            'round' => 1, 'version' => 1, 'physical' => $units, 'location' => $fixture['pickingLocation'],
            'item' => $fixture['pickingSku'], 'lot' => $fixture['pickingLot'],
        ]);
    }

    public function test_cursor_with_a_different_location_or_without_reconciliation_marker_proves_no_state_change(): void
    {
        [$fixture, $run, $reference] = $this->report('RL30DEC32F7');
        $actor = $this->actor('administracion');
        $headers = $this->headers($actor);
        $url = $this->url($reference, $fixture);
        $line = $run->lines()->sole();
        $session = StockInventorySession::query()->create([
            'mode' => StockInventorySession::MODE_BLIND, 'status' => StockInventorySession::STATUS_COMPLETED,
            'uuid' => (string) Str::uuid(), 'client_id' => $fixture['pickingClientId'], 'started_by' => $actor->id,
            'started_at' => now(), 'completed_at' => now(),
            'scope_filters' => [
                'shortage_reference' => $reference, 'warehouse_id' => $run->task->warehouse_id,
                'shortage_location_id' => $line->plan['location_id'] + 10, 'shortage_item_id' => $line->plan['item_id'],
                'shortage_stock_pallet_id' => $line->stock_pallet_id,
            ],
        ]);
        DB::table('inventory_shortage_cursors')->insert([
            'reference' => $reference, 'result' => 'created', 'stock_inventory_session_id' => $session->id,
        ]);
        $this->getJson($url, $headers)->assertOk()->assertJsonPath('reconciliation', ['state' => 'reported', 'reconciledAt' => null]);
        DB::table('inventory_shortage_cursors')->where('reference', $reference)->update(['result' => 'reconciled']);
        $this->getJson($url, $headers)->assertOk()->assertJsonPath('reconciliation', ['state' => 'reported', 'reconciledAt' => null]);
    }

    public function test_review_window_prepares_one_canonical_count_and_protects_its_two_cases_during_reads(): void
    {
        [$outside, , $outsideReference] = $this->report('RL30DEC32F8');
        $admin = $this->actor('administracion');
        StockInventorySchedule::query()->create([
            'created_by' => $admin->id, 'scope' => [
                'client_id' => (int) $outside['pickingClientId'], 'warehouse_id' => (int) $outside['pickingWarehouseId'],
                'zone' => 'PICK-A', 'counter_id' => $this->actor('almacen')->id, 'recounter_id' => $this->actor('almacen2')->id,
            ], 'interval_days' => 7, 'next_date' => today(), 'active' => true,
        ]);
        $scenario = new MobilePickingShortageReviewFixture('RL30DEC32F7');
        $fixture = $scenario->seed();
        $this->assertDatabaseCount('stock_inventory_sessions', 1);
        $this->assertDatabaseMissing('inventory_shortage_cursors', ['reference' => $outsideReference]);
        $this->assertDatabaseHas('inventory_shortage_cursors', ['reference' => $fixture['reviewReference'], 'result' => 'reconciled']);
        $this->assertDatabaseMissing('inventory_shortage_cursors', ['reference' => $fixture['reviewOtherReference']]);

        $pair = ['pickingClientId' => $fixture['reviewClientId'], 'pickingWarehouseId' => $fixture['reviewWarehouseId']];
        $this->getJson($this->url($fixture['reviewReference'], $pair), $this->headers($admin))
            ->assertOk()->assertJsonPath('reconciliation.state', 'reconciled');
        $this->assertSame([
            'pickingShortageReviewCases' => 2, 'pickingShortageReviewReconciled' => 1, 'pickingShortageReviewWrites' => 0,
        ], $scenario->audit($fixture['reviewAuditSha256']));
        $this->assertSame(['pickingShortageReviewScopesRetired' => 6, 'pickingShortageReviewArchived' => true], $scenario->close());
        $this->assertDatabaseHas('clients', ['id' => $fixture['reviewClientId'], 'active' => false]);
        $this->assertSame(StockInventorySession::STATUS_COMPLETED, StockInventorySession::query()->sole()->status);
    }

    private function report(string $cohort): array
    {
        $scenario = new MobilePickingLabFixture($cohort, shortage: true);
        $fixture = $scenario->seed();
        $run = GuidedPickingRun::query()->findOrFail($fixture['pickingId']);

        return [$fixture, $run, $scenario->reportShortage()->reference];
    }

    private function url(string $reference, array $fixture): string
    {
        return self::API.$reference.'?'.http_build_query([
            'clientId' => $fixture['pickingClientId'], 'warehouseId' => $fixture['pickingWarehouseId'],
        ]);
    }

    private function actor(string $name): User
    {
        return User::query()->where('email', $name.'@mobile-lab.test')->sole();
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
