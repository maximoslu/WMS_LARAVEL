<?php

namespace Tests\Feature;

use App\Http\Middleware\MobileAwareCors;
use App\Http\Middleware\MobileLabRequest;
use App\Models\Client;
use App\Models\GoodsReceipt;
use App\Models\GoodsReceiptLine;
use App\Models\InboundNotice;
use App\Models\Item;
use App\Models\Location;
use App\Models\OperationalTask;
use App\Models\OperationalTaskScope;
use App\Models\Role;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Mobile\MobileSessionService;
use App\Services\OperationalTasks\TaskCommands;
use App\Services\Pda\PdaIdentity;
use Database\Seeders\RoleSeeder;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use RuntimeException;
use Tests\TestCase;

final class MobileReceiptTaskCreationTest extends TestCase
{
    private const API = '/api/mobile/v1';

    protected function setUp(): void
    {
        parent::setUp();
        if (! $this->app->environment('testing') || config('database.default') !== 'sqlite'
            || config('database.connections.sqlite.database') !== ':memory:' || filled(config('database.connections.sqlite.url'))
            || DB::connection()->getDriverName() !== 'sqlite' || DB::connection()->getDatabaseName() !== ':memory:') {
            throw new RuntimeException('Este ensayo exige SQLite en memoria con APP_ENV=testing.');
        }
        $this->artisan('migrate', ['--database' => 'sqlite', '--force' => true])->assertSuccessful();
        $this->withoutMiddleware([MobileAwareCors::class, MobileLabRequest::class]);
        $this->seed(RoleSeeder::class);
        config(['mobile.variant' => 'grouped', 'mobile.task_supervisor_creation' => true, 'wms.pda_guided_receipts' => true]);
        Queue::fake();
    }

    public function test_supervisor_creates_one_scoped_documentary_check_and_the_operator_finishes_it_in_the_pda(): void
    {
        [$client, $warehouse, $admin] = $this->pair();
        [$otherClient, $otherWarehouse, $otherAdmin] = $this->pair();
        $peer = $this->actor(Role::ADMINISTRACION, $client, $warehouse);
        $operator = $this->actor(Role::ALMACEN, $client, $warehouse);
        $siteB = Warehouse::factory()->for($client)->create(['active' => true]);
        $entry = $this->entry($client, $warehouse, $admin, 'ENT-COTEJO-51');
        $draft = $this->entry($client, $warehouse, $admin, 'ENT-COTEJO-52', ['status' => GoodsReceipt::STATUS_DRAFT]);
        $foreign = $this->entry($otherClient, $otherWarehouse, $otherAdmin, 'ENT-AJENA-51');
        $this->entry($client, $siteB, $admin, 'ENT-OTRA-NAVE');
        $this->entry($client, $warehouse, $admin, 'ENT-SIN-AVISO', ['inbound_notice_id' => null]);
        $this->entry($client, $warehouse, $admin, 'ENT-CANCELADA', ['status' => GoodsReceipt::STATUS_CANCELLED]);
        $this->entry($client, $warehouse, $admin, 'ENT-SIN-LINEAS')->lines()->delete();
        $ambiguous = $this->entry($client, $warehouse, $admin, 'ENT-DESTINO-CRUZADO');
        $ambiguous->lines()->update(['location_id' => Location::factory()->for($siteB)->create()->id]);
        $open = $this->entry($client, $warehouse, $admin, 'ENT-CON-TAREA');
        $old = app(TaskCommands::class)->create($admin, [
            'client_id' => $client->id, 'warehouse_id' => $warehouse->id, 'source_type' => 'receipt', 'source_id' => $open->id,
            'kind' => 'recepcion', 'occurrence' => 'previa-web', 'priority' => 'normal', 'operation_key' => (string) Str::uuid(),
            'steps' => [['kind' => 'check', 'required' => true, 'instruction' => 'Comprobación de una entrada en Web.']],
        ]);
        $path = self::API.'/tasks/receipt-checks';
        $queue = self::API.'/tasks/receipt-check-options?'.http_build_query(['clientId' => $client->id, 'warehouseId' => $warehouse->id]);
        $adminHeaders = $this->headers($admin);
        $peerHeaders = $this->headers($peer);
        $operatorHeaders = $this->headers($operator);
        $foreignHeaders = $this->headers($otherAdmin);
        $key = (string) Str::uuid();
        $operation = self::API.'/tasks/receipt-check-operations/'.$key;
        $input = ['clientId' => (string) $client->id, 'warehouseId' => (string) $warehouse->id, 'receiptId' => 'entrada-'.$entry->id, 'priority' => 'urgent'];
        $write = $adminHeaders + ['Idempotency-Key' => $key];
        $scope = collect($this->getJson(self::API.'/me', $adminHeaders)->assertOk()->json('capabilities'))->firstWhere('key', 'tasks.supervisor.create');
        $this->assertSame([(string) $client->id], array_column($scope['scopes'], 'clientId'));
        $this->assertSame([(string) $warehouse->id], array_column($scope['scopes'], 'warehouseId'));
        $this->getJson($queue, $operatorHeaders)->assertForbidden();
        $this->getJson($queue, $foreignHeaders)->assertNotFound();
        $this->getJson($queue.'&limit=1', $adminHeaders)->assertOk()->assertJsonCount(1, 'items')
            ->assertJsonPath('items.0.receiptId', 'entrada-'.$draft->id)->assertJsonPath('nextPage', 2);
        $this->getJson($queue.'&query=COTEJO-51', $adminHeaders)->assertOk()->assertExactJson([
            'clientId' => (string) $client->id, 'warehouseId' => (string) $warehouse->id,
            'items' => [['receiptId' => 'entrada-'.$entry->id, 'reference' => 'ENT-COTEJO-51', 'receiptStatus' => 'pending_review']],
            'page' => 1, 'nextPage' => null,
        ]);
        $this->getJson($queue.'&query=COTEJO-51', $peerHeaders)->assertOk()->assertJsonPath('items.0.receiptId', $input['receiptId']);
        $this->getJson($queue, $adminHeaders)->assertOk()->assertJsonCount(2, 'items');
        $this->getJson($operation, $adminHeaders)->assertNotFound();
        $this->postJson($path, $input + ['steps' => []], $write)->assertUnprocessable();
        $this->postJson($path, array_replace($input, ['priority' => 'unknown']), $write)->assertUnprocessable();
        $this->postJson($path, array_replace($input, ['receiptId' => 'entrada-'.$foreign->id]), $write)->assertNotFound();
        $this->postJson($path, array_replace($input, ['receiptId' => 'entrada-'.$ambiguous->id]), $write)->assertUnprocessable();
        $this->postJson($path, array_replace($input, ['receiptId' => 'entrada-'.$open->id]), $write)->assertConflict();
        $this->assertDatabaseCount('operational_tasks', 1);
        $this->assertDatabaseCount('operational_task_events', 1);
        $stock = $this->stockSnapshot();

        $proof = $this->postJson($path, $input, $write)->assertCreated()
            ->assertJsonPath('operationKey', $key)->assertJsonPath('correlationId', $key)->assertJsonPath('receiptId', $input['receiptId'])
            ->assertJsonPath('priority', 'urgent')->assertJsonPath('taskStatus', 'pending')->assertJsonPath('version', 1)
            ->assertJsonMissingPath('fingerprint')->assertJsonMissingPath('receiptLines')->json();
        $task = OperationalTask::query()->findOrFail($proof['taskId']);
        $step = $task->steps()->sole();
        $this->assertSame('recepcion', $task->kind);
        $this->assertSame('comprobacion', $task->occurrence);
        $this->assertSame(OperationalTask::PRIORITIES['urgent'], $task->priority);
        $this->assertSame($entry->id, $task->source_id);
        $this->assertNull($task->assignee_id);
        $this->assertNull($task->assignment_id);
        $this->assertEquals($step->id, $proof['nextStepId']);
        $this->assertSame('check', $step->kind);
        $this->assertTrue($step->required);
        $this->assertNull($step->source_ref);
        $this->assertSame('Coteja la documentación de la entrada.', $step->instruction);
        $this->assertDatabaseHas('audit_logs', ['event' => 'operational_task_create', 'source' => 'mobile', 'correlation_id' => $key, 'user_id' => $admin->id]);
        $this->postJson($path, $input, $peerHeaders + ['Idempotency-Key' => (string) Str::uuid()])->assertConflict();
        $this->postJson($path, $input, $peerHeaders + ['Idempotency-Key' => $key])->assertNotFound();
        $this->postJson($path, array_replace($input, ['priority' => 'high']), $write)->assertConflict()->assertJsonPath('code', 'idempotency_conflict');
        $this->postJson($path, $input, $write)->assertCreated()->assertExactJson($proof);
        $this->getJson($operation, $peerHeaders)->assertNotFound();
        $this->getJson(self::API.'/tasks/receipt-check-operations/'.OperationalTask::query()->findOrFail($old['task_id'])->creation_key, $adminHeaders)
            ->assertNotFound();
        $this->getJson($queue.'&query=COTEJO-51', $adminHeaders)->assertOk()->assertJsonCount(0, 'items');
        $this->getJson(self::API.'/tasks?available=1', $operatorHeaders)->assertOk()->assertJsonPath('items.0.id', (string) $task->id);
        $this->assertSame(1, $task->events()->where('action', 'create')->count());
        $this->assertDatabaseCount('mobile_operation_receipts', 0);

        $this->finishInPda($task, $admin, $operator);
        $this->assertSame('closed', $task->refresh()->status);
        $this->assertNull($task->assignment_id);
        $this->assertSame($operator->id, $task->closed_by);
        $this->assertNull($step->refresh()->evidence_id);
        $this->assertEquals($stock, $this->stockSnapshot());
        Queue::assertNothingPushed();

        $this->deleteJson(self::API.'/auth/sessions/current', [], $adminHeaders)->assertNoContent();
        $resumed = $this->headers($admin);
        $this->getJson($operation, $resumed)->assertOk()->assertExactJson($proof);
        $this->postJson($path, $input, $resumed + ['Idempotency-Key' => $key])->assertCreated()->assertExactJson($proof);
        $this->postJson($path, $input, $resumed + ['Idempotency-Key' => (string) Str::uuid()])->assertConflict();
        OperationalTaskScope::query()->where('user_id', $admin->id)->update(['enabled' => false]);
        $this->getJson($operation, $resumed)->assertForbidden();
    }

    public function test_create_rolls_back_if_its_event_fails_and_can_retry_with_the_same_key(): void
    {
        [$client, $warehouse, $admin] = $this->pair();
        $entry = $this->entry($client, $warehouse, $admin, 'ENT-REINTENTO-51');
        $input = ['clientId' => (string) $client->id, 'warehouseId' => (string) $warehouse->id, 'receiptId' => 'entrada-'.$entry->id, 'priority' => 'low'];
        $key = (string) Str::uuid();
        $request = $this->headers($admin) + ['Idempotency-Key' => $key];
        $fail = true;
        DB::listen(static function (QueryExecuted $query) use (&$fail): void {
            if ($fail && str_starts_with($query->sql, 'insert into "operational_task_events"')) {
                throw new RuntimeException('fixture: falló el evento de alta');
            }
        });
        $stock = $this->stockSnapshot();
        $this->postJson(self::API.'/tasks/receipt-checks', $input, $request)->assertInternalServerError();
        $this->assertDatabaseCount('operational_tasks', 0);
        $this->assertDatabaseCount('operational_task_steps', 0);
        $this->assertDatabaseCount('operational_task_events', 0);
        $this->assertDatabaseMissing('audit_logs', ['event' => 'operational_task_create', 'correlation_id' => $key]);
        $fail = false;
        $this->postJson(self::API.'/tasks/receipt-checks', $input, $request)->assertCreated()->assertJsonPath('priority', 'low');
        $this->assertDatabaseCount('operational_tasks', 1);
        $this->assertDatabaseCount('operational_task_events', 1);
        $this->assertEquals($stock, $this->stockSnapshot());
    }

    private function finishInPda(OperationalTask $task, User $admin, User $operator): void
    {
        $this->withCredentials()->withCookie(config('session.cookie'), Str::random(40));
        $pair = ['client_id' => $task->client_id, 'warehouse_id' => $task->warehouse_id];
        $device = $this->actingAs($admin)->postJson(route('pda.devices.store'), $pair + ['label' => 'PDA sintética'])
            ->assertOk()->getCookie(PdaIdentity::DEVICE_COOKIE)->getValue();
        $this->postJson(route('pda.pins.store'), $pair + [
            'user_id' => $operator->id, 'pin' => '029513', 'pin_confirmation' => '029513',
        ])->assertOk();
        $this->app['auth']->forgetGuards();
        $cookie = $this->withCookie(PdaIdentity::DEVICE_COOKIE, $device)
            ->postJson(route('pda.login'), ['email' => $operator->email, 'pin' => '029513'])
            ->assertOk()->getCookie(PdaIdentity::SESSION_COOKIE)->getValue();
        $this->withCookie(PdaIdentity::SESSION_COOKIE, $cookie);
        $this->getJson(route('pda.tasks.index'))->assertOk()->assertJsonPath('data.0.id', $task->id);
        $lease = $this->postJson(route('pda.tasks.acquire', $task), ['operation_key' => (string) Str::uuid(), 'version' => 1])
            ->assertOk()->json('assignment.id');
        $this->putJson(route('pda.tasks.renew', $task), ['assignment_id' => $lease])->assertOk();
        $write = fn (array $command) => $this->postJson(route('pda.tasks.command', $task), $command + [
            'assignment_id' => $lease, 'version' => $task->fresh()->version, 'operation_key' => (string) Str::uuid(),
        ]);
        $write(['action' => 'start'])->assertOk();
        $write(['action' => 'close'])->assertConflict();
        $write(['action' => 'confirm_step', 'step_id' => $task->steps()->sole()->id])->assertOk()
            ->assertJsonPath('confirmation.mode', 'instruction');
        $write(['action' => 'close'])->assertOk()->assertJsonPath('status', 'closed');
    }

    private function pair(): array
    {
        $client = Client::factory()->create(['active' => true]);
        $warehouse = Warehouse::factory()->for($client)->create(['active' => true]);

        return [$client, $warehouse, $this->actor(Role::ADMINISTRACION, $client, $warehouse)];
    }

    private function actor(string $role, Client $client, Warehouse $warehouse): User
    {
        $actor = User::factory()->withRole(Role::query()->where('slug', $role)->sole())->create();
        OperationalTaskScope::query()->create([
            'user_id' => $actor->id, 'client_id' => $client->id, 'warehouse_id' => $warehouse->id, 'enabled' => true,
        ]);

        return $actor;
    }

    private function entry(Client $client, Warehouse $warehouse, User $admin, string $reference, array $attributes = []): GoodsReceipt
    {
        $notice = InboundNotice::query()->create(['client_id' => $client->id, 'warehouse_id' => $warehouse->id, 'created_by' => $admin->id]);
        $receipt = GoodsReceipt::factory()->for($client)->create($attributes + [
            'inbound_notice_id' => $notice->id, 'receipt_number' => $reference,
            'status' => GoodsReceipt::STATUS_PENDING_REVIEW, 'stock_applied_at' => null,
        ]);
        $location = Location::factory()->for($warehouse)->create(['active' => true]);
        GoodsReceiptLine::factory()->for($receipt)->for(Item::factory()->for($client))->create(['location_id' => $location->id]);

        return $receipt;
    }

    private function headers(User $actor): array
    {
        $session = app(MobileSessionService::class)->signIn(
            Request::create('https://localhost:18191'), $actor->email, 'password', ['id' => (string) Str::uuid(), 'platform' => 'web'],
        );

        return ['X-Mobile-Revision' => '1', 'Authorization' => 'Bearer '.$session['accessToken']];
    }

    private function stockSnapshot(): array
    {
        return array_map(fn (string $table): array => DB::table($table)->orderBy('id')->get()->all(), [
            'goods_receipts', 'goods_receipt_lines', 'inventory_movements', 'stock_pallets', 'receipt_quarantine_cases',
        ]);
    }
}
