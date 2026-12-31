<?php

namespace Tests\Feature;

use App\Http\Middleware\MobileAwareCors;
use App\Http\Middleware\MobileLabRequest;
use App\Models\GoodsReceipt;
use App\Models\InventoryMovement;
use App\Models\LocationCapacitySetting;
use App\Models\OperationalTask;
use App\Models\OperationalTaskScope;
use App\Models\Role;
use App\Models\StockPallet;
use App\Models\User;
use App\Services\GoodsReceipts\GoodsReceiptConfirmationService;
use App\Services\GoodsReceipts\GoodsReceiptStockApplicationService;
use App\Services\Mobile\MobileSessionService;
use Database\Seeders\RoleSeeder;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use RuntimeException;
use Tests\Support\MobileGuidedReceiptAuditException;
use Tests\Support\MobileGuidedReceiptFixture;
use Tests\TestCase;

final class MobileGuidedPalletReceiptTest extends TestCase
{
    use RefreshDatabase;

    private const API = '/api/mobile/v1/tasks/';

    private const COMPOSITION = ['unitsPerPallet' => 20, 'fullPallets' => 2, 'peakUnits' => 7];

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'mobile.variant' => 'grouped', 'mobile.guided_receipts' => true, 'mobile.guided_receipt_pallets' => true,
            'wms.pda_guided_receipts' => true,
        ]);
        $this->withoutMiddleware([MobileAwareCors::class, MobileLabRequest::class]);
        $this->seed(RoleSeeder::class);
        foreach (['administracion' => Role::ADMINISTRACION, 'almacen' => Role::ALMACEN, 'almacen2' => Role::ALMACEN] as $name => $role) {
            User::factory()->withRole(Role::query()->where('slug', $role)->sole())->create([
                'email' => $name.'@mobile-lab.test', 'active' => true,
            ]);
        }
    }

    public function test_one_intact_pallet_receipt_has_one_movement_and_survives_a_new_session_and_close(): void
    {
        [$fixture, $manifest, $task, $receipt] = $this->fixture();
        $path = self::API.$task->id;
        $first = $this->headers('almacen');
        $second = $this->headers('almacen');
        $other = $this->headers('almacen2');
        $this->assertSame(['guidedPalletReceiptFixtureUntouched' => true], $fixture->audit(false));
        $this->getJson('/api/mobile/v1/me', $first)->assertOk()
            ->assertJsonFragment(['key' => 'receipts.guided.pallets'])
            ->assertJsonFragment(['clientId' => $manifest['guidedReceiptClientId'], 'warehouseId' => $manifest['guidedReceiptWarehouseId']]);
        $assignment = $this->issue($task, $first);
        $this->getJson($path.'/receipt-execution', $first)->assertNotFound();
        $this->getJson($path.'/receipt-pallet-execution', $other)->assertNotFound();
        $this->getJson($path.'/receipt-pallet-execution', $this->headers('administracion'))->assertForbidden();
        $context = $this->getJson($path.'/receipt-pallet-execution', $first)->assertOk()
            ->assertJsonPath('composition', self::COMPOSITION)->assertJsonPath('line.lot', $manifest['guidedReceiptLot'])
            ->assertJsonPath('line.declaredUnits', 47)->assertJsonPath('phase', 'instructed')
            ->assertJsonPath('balance', ['expectedUnits' => 47, 'receivedUnits' => 47, 'admittedUnits' => 0, 'pendingUnits' => 0])->json();
        $key = (string) Str::uuid();
        $input = $this->capture($manifest, $context['precondition']);
        $this->getJson($path.'/receipt-pallet-operations/'.$key, $second)->assertNotFound();
        $this->command($task, $second, $assignment, 'confirm', $input, $key)->assertConflict();
        $proof = $this->command($task, $first, $assignment, 'confirm', $input, $key)->assertOk()
            ->assertJsonPath('version', $context['version'] + 1)->assertJsonPath('operationKey', $key)
            ->assertJsonPath('units', 47)->assertJsonPath('composition', self::COMPOSITION)
            ->assertJsonPath('lot', $manifest['guidedReceiptLot'])->json();
        $movement = InventoryMovement::query()->sole();
        $stock = StockPallet::query()->sole();
        $this->assertSame((string) $movement->id, $proof['movementId']);
        $this->assertSame((string) $stock->id, $proof['stockId']);
        $this->assertSame($receipt->lines()->sole()->id, (int) $movement->source_line_id);
        $this->assertSame(47, (int) $movement->units_delta);
        $this->assertSame(2, (int) $movement->full_pallets_delta);
        $this->assertSame([7], array_values(array_filter($movement->peaks_delta)));
        $this->assertNull($receipt->lines()->sole()->physical_pallet_count);
        $this->assertFalse((bool) $stock->pallet_count_evidenced);

        $this->command($task, $first, $assignment, 'confirm', $input, $key, $context['version'])->assertOk()->assertExactJson($proof);
        $this->command($task, $first, $assignment, 'confirm', ['peakUnits' => 6] + $input, $key, $context['version'])->assertConflict();
        $this->getJson($path.'/receipt-operations/'.$key, $second)->assertNotFound();
        $this->getJson($path.'/receipt-pallet-operations/'.$key, $other)->assertNotFound();
        $this->getJson($path.'/receipt-pallet-operations/'.$key, $second)->assertOk()->assertExactJson($proof);
        $this->getJson($path.'/receipt-pallet-execution', $first)->assertOk()->assertJsonPath('phase', 'confirmed')
            ->assertJsonPath('precondition', null)->assertJsonPath('balance.admittedUnits', 47);

        $task->update(['assignment_expires_at' => now()->subSecond()]);
        $secondAssignment = $this->acquire($task, $second);
        $this->command($task, $second, $secondAssignment, 'close')->assertOk()->assertJsonPath('taskStatus', 'closed')
            ->assertJsonPath('movementId', null)->assertJsonPath('stockId', null)->assertJsonPath('lot', null)->assertJsonPath('composition', null);
        $this->getJson($path.'/receipt-pallet-operations/'.$key, $second)->assertOk()->assertExactJson($proof);
        $event = $task->events()->where('action', 'confirm_step')->sole();
        $row = DB::table('operational_task_events')->where('id', $event->id);
        $reordered = $event->result;
        $reordered['confirmation']['pallet_receipt']['composition'] = array_reverse(self::COMPOSITION, preserve_keys: true);
        $row->update(['result' => json_encode($reordered, JSON_THROW_ON_ERROR)]);
        $this->assertSame([
            'guidedPalletReceiptAdmissions' => 1, 'guidedPalletReceiptMovementId' => (string) $movement->id,
            'guidedPalletReceiptStockId' => (string) $stock->id, 'guidedPalletReceiptLot' => $manifest['guidedReceiptLot'],
            'guidedPalletReceiptComposition' => self::COMPOSITION, 'guidedPalletReceiptAdmittedUnits' => 47,
            'guidedPalletReceiptPendingUnits' => 0, 'guidedPalletReceiptTaskClosed' => true,
        ], $fixture->audit(true));
        $invalid = $reordered;
        $invalid['confirmation']['pallet_receipt']['composition']['peakUnits'] = '7';
        $invalid['confirmation']['pallet_receipt']['lot'] = 'OTRO-LOTE';
        $row->update(['result' => json_encode($invalid, JSON_THROW_ON_ERROR)]);
        try {
            $fixture->audit(true);
            $this->fail('El auditor aceptó un tipo y un lote distintos.');
        } catch (MobileGuidedReceiptAuditException $exception) {
            $this->assertSame(['comprobante.pico', 'comprobante.lote'], $exception->failedChecks);
        }
        $row->update(['result' => json_encode($reordered, JSON_THROW_ON_ERROR)]);
        $this->assertSame(['guidedPalletReceiptScopesRetired' => 3, 'guidedPalletReceiptClientArchived' => true], $fixture->close());
        $this->assertDatabaseCount('inventory_movements', 1);
    }

    public function test_composition_is_neither_inferred_nor_changed_and_managed_capacity_is_not_overridden(): void
    {
        [, $manifest, $task, $receipt] = $this->fixture();
        $path = self::API.$task->id;
        $actor = $this->headers('almacen');
        config(['mobile.guided_receipt_pallets' => false]);
        $this->getJson($path.'/receipt-pallet-execution', $actor)->assertNotFound();
        $this->getJson('/api/mobile/v1/me', $actor)->assertOk()->assertJsonMissing(['key' => 'receipts.guided.pallets']);
        config(['mobile.guided_receipt_pallets' => true]);
        $assignment = $this->issue($task, $actor);
        $precondition = $this->getJson($path.'/receipt-pallet-execution', $actor)->assertOk()->json('precondition');
        $input = $this->capture($manifest, $precondition);
        foreach ([
            ['quantityUnits' => 46], ['fullPallets' => 1], ['peakUnits' => 6], ['fullPallets' => '2'],
            ['lot' => null], ['lot' => 'OTRO-LOTE'], ['article' => 'OTRO-SKU'], ['location' => 'OTRA-CALLE'],
            ['physical_pallet_count' => 3], ['unitsPerPallet' => 20],
        ] as $invalid) {
            $this->command($task, $actor, $assignment, 'confirm', $invalid + $input)->assertUnprocessable();
        }
        $line = $receipt->lines()->sole();
        foreach ([
            ['peak_1' => null], ['units_per_pallet' => null], ['peak_2' => 1], ['lot' => null],
            ['quantity_units' => 48], ['physical_pallet_count' => 3], ['units_per_pallet' => 24],
        ] as $invalidLine) {
            $base = array_intersect_key($line->getAttributes(), $invalidLine);
            $line->update($invalidLine);
            $this->getJson($path.'/receipt-pallet-execution', $actor)->assertNotFound();
            $line->update($base);
        }
        $line->update(['lot' => 'LOTE-CAMBIADO']);
        $this->command($task, $actor, $assignment, 'confirm', $input)->assertConflict()
            ->assertJsonPath('code', 'guided_receipt_review_required');
        $line->update(['lot' => $manifest['guidedReceiptLot']]);

        $fact = static fn ($value) => ['status' => 'accredited', 'value' => $value];
        LocationCapacitySetting::query()->create(['location_id' => $line->location_id, 'version' => 1, 'facts' => [
            'use' => $fact('available'), 'type' => $fact('calle'), 'families' => $fact(['*']),
            'clients' => $fact([$task->client_id]), 'logistic_units' => $fact(10) + ['source' => 'designer'],
            ...array_fill_keys(['product_units', 'volume_cm3', 'weight_g', 'dimensions'], ['status' => 'not_applicable']),
        ]]);
        $this->command($task, $actor, $assignment, 'confirm', $input)->assertUnprocessable();
        $this->assertDatabaseCount('inventory_movements', 0);
        $this->assertDatabaseCount('stock_pallets', 0);
        $this->assertSame(47, $line->fresh()->quantity_units);
        $this->assertFalse($receipt->fresh()->hasStockApplied());
    }

    public function test_an_existing_compatible_batch_reuses_its_id_and_rollback_preserves_its_balance(): void
    {
        [, $manifest, $task, $receipt] = $this->fixture();
        $line = $receipt->lines()->sole();
        $admin = User::query()->where('email', 'administracion@mobile-lab.test')->sole();
        $previous = GoodsReceipt::query()->create([
            'client_id' => $receipt->client_id, 'receipt_number' => 'ENTRADA-ANTERIOR', 'status' => GoodsReceipt::STATUS_DRAFT,
            'created_by' => $admin->id, 'received_at' => today()->toDateString(), 'notify_on_confirmation' => false,
        ]);
        $previous->lines()->create([
            'item_id' => $line->item_id, 'sku' => $line->sku, 'description' => $line->description, 'location_id' => $line->location_id,
            'lot' => $line->lot, 'quantity_units' => 23, 'units_per_pallet' => 20, 'pallet_count' => 1,
            'pico_units' => 3, 'peak_1' => 3,
        ]);
        app(GoodsReceiptConfirmationService::class)->confirm($previous, $admin);
        $stock = StockPallet::query()->sole();
        $path = self::API.$task->id;
        $actor = $this->headers('almacen');
        $assignment = $this->issue($task, $actor);
        $precondition = $this->getJson($path.'/receipt-pallet-execution', $actor)->assertOk()->json('precondition');
        $input = $this->capture($manifest, $precondition);
        $key = (string) Str::uuid();
        $fail = true;
        DB::listen(static function (QueryExecuted $query) use (&$fail): void {
            if ($fail && str_starts_with($query->sql, 'insert into "operational_task_events"')) {
                throw new RuntimeException('fixture: falla el comprobante después de aplicar el stock');
            }
        });
        $this->command($task, $actor, $assignment, 'confirm', $input, $key)->assertInternalServerError();
        $this->assertSame(23, $stock->fresh()->quantity_units);
        $this->assertDatabaseCount('inventory_movements', 1);
        $this->getJson($path.'/receipt-pallet-operations/'.$key, $actor)->assertNotFound();
        $fail = false;
        $proof = $this->command($task, $actor, $assignment, 'confirm', $input, $key)->assertOk()
            ->assertJsonPath('stockId', (string) $stock->id)->assertJsonPath('lot', $line->lot)->json();
        $movement = InventoryMovement::query()->where('source_id', $receipt->id)->sole();
        $this->assertSame((string) $movement->id, $proof['movementId']);
        $this->assertSame([3, 7], array_values(array_filter($movement->peaks_after)));
        $this->assertSame(70, $stock->fresh()->quantity_units);
        $this->assertDatabaseCount('inventory_movements', 2);

        DB::transaction(fn () => app(GoodsReceiptStockApplicationService::class)->revert($receipt->fresh(), $admin, (string) Str::uuid()));
        $this->getJson($path.'/receipt-pallet-operations/'.$key, $actor)->assertOk()->assertExactJson($proof);
        $this->getJson($path.'/receipt-pallet-execution', $actor)->assertOk()->assertJsonPath('phase', 'review_required');
        $this->command($task, $actor, $assignment, 'close')->assertConflict()->assertJsonPath('code', 'guided_receipt_review_required');
        $this->assertSame(23, $stock->fresh()->quantity_units);
    }

    private function fixture(): array
    {
        $fixture = new MobileGuidedReceiptFixture('RL31DEC3249', pallets: true);
        $manifest = $fixture->seed();
        $task = OperationalTask::query()->findOrFail($manifest['guidedReceiptTaskId']);
        $receipt = GoodsReceipt::query()->findOrFail($manifest['guidedReceiptId']);
        OperationalTaskScope::query()->create([
            'client_id' => $task->client_id, 'warehouse_id' => $task->warehouse_id,
            'user_id' => User::query()->where('email', 'almacen2@mobile-lab.test')->sole()->id, 'enabled' => true,
        ]);

        return [$fixture, $manifest, $task, $receipt];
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
        $this->command($task, $actor, $assignment, 'start')->assertOk()->assertJsonPath('composition', null);
        $this->command($task, $actor, $assignment, 'issue')->assertOk();

        return $assignment;
    }

    private function capture(array $fixture, string $precondition): array
    {
        return [
            'precondition' => $precondition, 'quantityUnits' => 47, 'fullPallets' => 2, 'peakUnits' => 7,
            'article' => $fixture['guidedReceiptArticle'], 'location' => $fixture['guidedReceiptLocation'],
            'lot' => $fixture['guidedReceiptLot'],
        ];
    }

    private function command(OperationalTask $task, array $actor, string $assignment, string $action, array $fields = [], ?string $key = null, ?int $version = null): TestResponse
    {
        return $this->postJson(self::API.$task->id.'/receipt-pallet-actions', [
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
