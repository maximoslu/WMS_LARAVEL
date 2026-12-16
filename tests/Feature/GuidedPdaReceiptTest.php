<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\GoodsReceipt;
use App\Models\GoodsReceiptLine;
use App\Models\InboundNotice;
use App\Models\InventoryMovement;
use App\Models\Item;
use App\Models\Location;
use App\Models\OperationalTask;
use App\Models\OperationalTaskScope;
use App\Models\PdaSession;
use App\Models\Role;
use App\Models\StockPallet;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\GoodsReceipts\GoodsReceiptConfirmationService;
use App\Services\GoodsReceipts\InboundNotices;
use App\Services\OperationalTasks\TaskCommands;
use App\Services\Pda\PdaIdentity;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class GuidedPdaReceiptTest extends TestCase
{
    use RefreshDatabase;

    private const GTIN = '00012345600012';

    public function test_partial_receipts_keep_physical_arrivals_and_admission_distinct(): void
    {
        [$client, $warehouse, $item, $admin, $operator, $notice, $login] = $this->fixture();
        [$first, $firstLine, $firstTask] = $this->receiptTask($notice, $item, $admin, 100);
        [$second, $secondLine, $secondTask] = $this->receiptTask($notice, $item, $admin, 40);
        $login();
        $assignment = $this->start($firstTask);
        $snapshot = $this->getJson(route('pda.tasks.show', $firstTask))->assertOk();
        $snapshot->assertJsonPath('step.receipt.notice', $notice->referenceCode())
            ->assertJsonPath('step.receipt.received_on', '2026-12-16')
            ->assertJsonPath('step.receipt.lines.0.location', 'Nicaragua 8 - Calle 7')
            ->assertJsonPath('step.receipt.lines.0.articleCodes.1', self::GTIN);
        $this->assertDatabaseCount('inventory_movements', 0);

        $firstInput = $this->payload($firstTask, [
            'assignment_id' => $assignment, 'action' => 'confirm_step', 'step_id' => $firstTask->steps()->sole()->id,
            'receipt_lines' => [$this->lineInput($firstLine, 60)],
        ]);
        $command = route('pda.tasks.command', $firstTask);
        $proof = route('pda.tasks.receipt', [$firstTask, $firstInput['operation_key']]);
        // The original request never reached Laravel.
        $this->getJson($proof)->assertOk()->assertExactJson(['receipt' => null]);
        $this->postJson($command, $firstInput)->assertOk();
        // Now disregard the HTTP response and recover the actual committed result.
        $receipt = $this->getJson($proof)->assertOk()->assertJsonPath('receipt.confirmation.quantity_units', 60)
            ->assertJsonPath('receipt.confirmation.confirmed_by', $operator->id)
            ->assertJsonPath('receipt.confirmation.operation_key', $firstInput['operation_key'])->json('receipt');
        $this->postJson($command, $firstInput)->assertOk()->assertExactJson($receipt);
        $this->postJson($command, array_replace($firstInput, ['receipt_lines' => [$this->lineInput($firstLine, 61)]]))->assertConflict();
        $this->assertSame('00LOTE', $firstLine->fresh()->lot);
        $this->assertNotNull($first->fresh()->confirmed_at);
        $this->assertDatabaseCount('inventory_movements', 1);

        $assignment = $this->start($secondTask);
        $secondInput = $this->payload($secondTask, [
            'assignment_id' => $assignment, 'action' => 'confirm_step', 'step_id' => $secondTask->steps()->sole()->id,
            'receipt_lines' => [$this->lineInput($secondLine, 45)],
        ]);
        $command = route('pda.tasks.command', $secondTask);
        $this->postJson($command, array_replace_recursive($secondInput, ['receipt_lines' => [['condition' => 'damaged']]]))
            ->assertUnprocessable()->assertJsonValidationErrors('receipt_lines');
        $this->postJson($command, $secondInput + ['reason' => 'Un operario no puede autorizarse el exceso.'])
            ->assertUnprocessable()->assertJsonValidationErrors('excess_reason');
        $this->assertSame(40, $secondLine->fresh()->quantity_units);

        $review = array_replace($secondInput, ['action' => 'review_receipt', 'operation_key' => (string) Str::uuid()]);
        $ack = $this->postJson($command, $review)->assertOk()->assertJsonPath('step_status', 'in_progress')
            ->assertJsonPath('confirmation.mode', 'receipt_review')->json();
        $this->postJson($command, $review)->assertOk()->assertExactJson($ack);
        $this->getJson(route('pda.tasks.receipt', [$secondTask, $review['operation_key']]))
            ->assertOk()->assertExactJson(['receipt' => $ack]);
        $this->getJson(route('pda.tasks.show', $secondTask))->assertOk()
            ->assertJsonPath('step.receipt.lines.0.summary.expected_units', 100)
            ->assertJsonPath('step.receipt.lines.0.summary.received_units', 105)
            ->assertJsonPath('step.receipt.lines.0.summary.pending_units', 0)
            ->assertJsonPath('step.receipt.lines.0.summary.excess_units', 5)
            ->assertJsonPath('step.receipt.lines.0.summary.admitted_units', 60);
        $this->assertSame(GoodsReceipt::STATUS_PENDING_REVIEW, $second->fresh()->status);
        $this->assertSame(60, (int) StockPallet::query()->sum('quantity_units'));
        $this->assertDatabaseCount('inventory_movements', 1);

        app(GoodsReceiptConfirmationService::class)->confirm($second->fresh(), $admin, 'Exceso íntegro y conforme tras revisión');
        $proof = InventoryMovement::query()->where('source_id', $second->id)->sole();
        $this->postJson($command, $this->payload($secondTask, [
            'assignment_id' => $assignment, 'action' => 'confirm_step', 'step_id' => $secondTask->steps()->sole()->id,
            'evidence_id' => $proof->id,
        ]))->assertOk();
        $this->assertSame(105, (int) StockPallet::query()->sum('quantity_units'));
        $this->assertDatabaseCount('inventory_movements', 2);
    }

    public function test_guided_receipt_validates_all_lines_scopes_session_and_reviewed_imports(): void
    {
        [$client, $warehouse, $item, $admin, $operator, $notice, $login] = $this->fixture();
        $item->update(['catalog' => ['shelf_life' => ['expiry' => 'required', 'best_before' => 'required', 'serial' => 'required']]]);
        [$receipt, $line, $task] = $this->receiptTask($notice, $item, $admin, 2);
        $other = $line->replicate();
        $other->fill(['lot' => '00SEGUNDO', 'quantity_units' => 1])->save();
        $receipt->update(['ai_status' => GoodsReceipt::AI_STATUS_COMPLETED, 'ai_extracted_data' => ['proposal' => true]]);
        $otherWarehouse = Warehouse::factory()->for($client)->create();
        $wrongWarehouse = $task->replicate();
        $wrongWarehouse->forceFill(['warehouse_id' => $otherWarehouse->id, 'creation_key' => (string) Str::uuid()])->save();
        $wrongClient = $task->replicate();
        $wrongClient->forceFill(['client_id' => Client::factory()->create()->id, 'creation_key' => (string) Str::uuid()])->save();

        $login();
        $this->postJson(route('pda.tasks.acquire', $wrongWarehouse), $this->payload($wrongWarehouse))->assertNotFound();
        $this->postJson(route('pda.tasks.acquire', $wrongClient), $this->payload($wrongClient))->assertNotFound();
        $assignment = $this->start($task);
        $this->getJson(route('pda.tasks.show', $task))->assertOk()
            ->assertJsonPath('step.receipt.block', 'Revisa y aplica la propuesta de importación antes de confirmar en PDA.');
        $data = $this->payload($task, [
            'assignment_id' => $assignment, 'action' => 'confirm_step', 'step_id' => $task->steps()->sole()->id,
            'receipt_lines' => [
                $this->lineInput($line, 2) + ['expiry' => '2027-12-31', 'best_before' => '2027-11-30', 'serials' => ['0001', '0002']],
                $this->lineInput($other, 1, '00SEGUNDO') + ['expiry' => '2028-12-31', 'best_before' => '2028-11-30', 'serials' => ['0003']],
            ],
        ]);
        $command = route('pda.tasks.command', $task);
        $this->postJson($command, $data)->assertUnprocessable()->assertJsonValidationErrors('receipt_lines');
        $receipt->update(['ai_status' => GoodsReceipt::AI_STATUS_REVIEWED]);
        $this->postJson($command, array_replace($data, ['receipt_lines' => [$data['receipt_lines'][0]]]))
            ->assertUnprocessable()->assertJsonValidationErrors('receipt_lines');
        $this->postJson($command, array_replace_recursive($data, ['receipt_lines' => [['article' => '12345600012']]]))
            ->assertUnprocessable()->assertJsonValidationErrors('receipt_lines');
        $this->postJson($command, array_replace_recursive($data, ['receipt_lines' => [['expiry' => null]]]))
            ->assertUnprocessable()->assertJsonValidationErrors('goods_receipt');
        $this->postJson($command, array_replace_recursive($data, ['receipt_lines' => [['serials' => ['0001', '0001']]]]))
            ->assertUnprocessable();

        config(['wms.pda_guided_receipts' => false]);
        $this->getJson(route('pda.tasks.show', $task))->assertOk()->assertJsonMissingPath('step.receipt');
        $this->postJson($command, $data)->assertConflict();
        $this->assertDatabaseCount('inventory_movements', 0);
        config(['wms.pda_guided_receipts' => true]);

        PdaSession::query()->update(['expires_at' => now()->subSecond()]);
        $this->postJson($command, $data)->assertUnauthorized();
        $login();
        $this->postJson($command, $data)->assertConflict();
        $this->travel(5)->minutes();
        $data['assignment_id'] = $this->postJson(route('pda.tasks.acquire', $task), $this->payload($task))
            ->assertOk()->json('assignment.id');
        $data['version'] = $task->fresh()->version;
        $this->postJson($command, $data)->assertOk()->assertJsonPath('confirmation.quantity_units', 3);
        $this->assertSame(['0001', '0002'], $line->fresh()->serial_numbers);
        $this->assertSame(['expiry' => '2027-12-31', 'best_before' => '2027-11-30'], $line->fresh()->shelf_life);
        $this->assertSame($operator->id, $receipt->fresh()->confirmed_by);
        $this->assertDatabaseCount('inventory_movements', 2);
    }

    private function fixture(): array
    {
        config(['wms.pda_guided_receipts' => true]);
        $this->seed(RoleSeeder::class);
        $client = Client::factory()->create(['name' => 'Cliente sintético PDA']);
        $warehouse = Warehouse::factory()->for($client)->create(['name' => 'Nicaragua 8']);
        $scope = ['client_id' => $client->id, 'warehouse_id' => $warehouse->id];
        $admin = User::factory()->create(['role_id' => Role::query()->where('slug', Role::ADMINISTRACION)->valueOrFail('id')]);
        $operator = User::factory()->create(['role_id' => Role::query()->where('slug', Role::ALMACEN)->valueOrFail('id')]);
        foreach ([$admin, $operator] as $user) {
            OperationalTaskScope::query()->create($scope + ['user_id' => $user->id, 'enabled' => true]);
        }

        $item = Item::factory()->for($client)->create(['sku' => 'PDALAB', 'units_per_pallet' => 100]);
        $item->codes()->create(['client_id' => $client->id, 'value' => self::GTIN, 'kind' => 'barcode']);
        $notice = app(InboundNotices::class)->create($admin, $scope + [
            'external_source' => 'pda-lab', 'external_id' => '00001', 'lines' => [['item_id' => $item->id, 'expected_units' => 100]],
        ]);

        $this->withCredentials()->withCookie(config('session.cookie'), Str::random(40));
        $device = $this->actingAs($admin)->postJson(route('pda.devices.store'), $scope + ['label' => 'PDA Laboratorio'])
            ->assertOk()->getCookie(PdaIdentity::DEVICE_COOKIE)->getValue();
        $this->postJson(route('pda.pins.store'), $scope + ['user_id' => $operator->id, 'pin' => '029513', 'pin_confirmation' => '029513'])->assertOk();
        $login = function () use ($operator, $device): void {
            $this->app['auth']->forgetGuards();
            $session = $this->withCookie(PdaIdentity::DEVICE_COOKIE, $device)
                ->postJson(route('pda.login'), ['email' => $operator->email, 'pin' => '029513'])
                ->assertOk()->getCookie(PdaIdentity::SESSION_COOKIE)->getValue();
            $this->withCookie(PdaIdentity::SESSION_COOKIE, $session);
        };

        return [$client, $warehouse, $item, $admin, $operator, $notice, $login];
    }

    private function receiptTask(InboundNotice $notice, Item $item, User $admin, int $quantity): array
    {
        $scope = $notice->only(['client_id', 'warehouse_id']);
        $location = Location::query()->firstOrCreate(['warehouse_id' => $notice->warehouse_id, 'code' => '7'], ['name' => 'Calle 7']);
        $receipt = GoodsReceipt::factory()->create(['client_id' => $notice->client_id, 'supplier_id' => null, 'received_at' => '2026-12-16']);
        $line = GoodsReceiptLine::factory()->for($receipt)->for($item)->for($location)->create([
            'sku' => $item->sku, 'quantity_units' => $quantity, 'lot' => '00LOTE',
            'pallet_count' => 0, 'pico_units' => null, 'units_per_pallet' => 100,
        ]);
        app(InboundNotices::class)->link($admin, $notice, $receipt);
        $task = app(TaskCommands::class)->create($admin, $scope + [
            'operation_key' => (string) Str::uuid(), 'source_type' => 'receipt', 'source_id' => $receipt->id,
            'kind' => 'recepcion', 'occurrence' => 'pda', 'priority' => 'normal', 'steps' => [
                ['instruction' => 'Comprueba la mercancía y recibe el albarán', 'kind' => 'physical', 'required' => true, 'source_ref' => $line->id],
            ],
        ]);

        return [$receipt, $line, OperationalTask::query()->findOrFail($task['task_id'])];
    }

    private function start(OperationalTask $task): string
    {
        $assignment = $this->postJson(route('pda.tasks.acquire', $task), $this->payload($task))->assertOk()->json('assignment.id');
        $command = route('pda.tasks.command', $task);
        $this->postJson($command, $this->payload($task, ['action' => 'start', 'assignment_id' => $assignment]))->assertOk();
        $this->postJson($command, $this->payload($task, [
            'action' => 'start_step', 'assignment_id' => $assignment, 'step_id' => $task->steps()->sole()->id,
        ]))->assertOk();

        return $assignment;
    }

    private function payload(OperationalTask $task, array $fields = []): array
    {
        return $fields + ['operation_key' => (string) Str::uuid(), 'version' => $task->fresh()->version];
    }

    private function lineInput(GoodsReceiptLine $line, int $quantity, string $lot = '00LOTE'): array
    {
        return ['id' => $line->id, 'article' => self::GTIN, 'quantity' => $quantity, 'lot' => $lot, 'condition' => 'intact'];
    }
}
