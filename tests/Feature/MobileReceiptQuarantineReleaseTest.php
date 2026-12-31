<?php

namespace Tests\Feature;

use App\Http\Middleware\MobileAwareCors;
use App\Http\Middleware\MobileLabRequest;
use App\Models\GoodsReceipt;
use App\Models\InventoryMovement;
use App\Models\LocationCapacitySetting;
use App\Models\OperationalTaskScope;
use App\Models\ReceiptQuarantineCase;
use App\Models\ReturnCase;
use App\Models\Role;
use App\Models\StockPallet;
use App\Models\User;
use App\Services\GoodsReceipts\GoodsReceiptConfirmationService;
use App\Services\GoodsReceipts\ReceiptQuarantine;
use App\Services\Mobile\MobileReceiptQuarantineRelease;
use App\Services\Mobile\MobileSessionService;
use Database\Seeders\RoleSeeder;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Tests\Support\MobileReceiptQuarantineFixture;
use Tests\TestCase;

final class MobileReceiptQuarantineReleaseTest extends TestCase
{
    use RefreshDatabase;

    private const API = '/api/mobile/v1/receipts/quarantines';

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware([MobileAwareCors::class, MobileLabRequest::class]);
        $this->seed(RoleSeeder::class);
        Storage::fake('local');
        config(['mobile.variant' => 'grouped', 'mobile.receipt_quarantine_read' => true, 'mobile.receipt_quarantine_release' => true]);
    }

    public function test_releases_once_in_the_same_location_and_recovers_for_the_administrator_who_committed(): void
    {
        [$admin, $operator, $manifest, $receipt, $case] = $this->fixture();
        $base = self::API.'/'.$case->id;
        $pair = $this->pair($manifest);
        $key = (string) Str::uuid();
        $session = $this->headers($admin);
        $contender = $this->actor('otro-admin', Role::ADMINISTRACION);
        OperationalTaskScope::query()->create([
            'user_id' => $contender->id, 'client_id' => $manifest['quarantineClientId'],
            'warehouse_id' => $manifest['quarantineWarehouseId'], 'enabled' => true,
        ]);
        $otherSession = $this->headers($contender);
        $operatorSession = $this->headers($operator);
        $this->getJson($base.'/release-context'.$pair, $operatorSession)->assertForbidden();
        $this->getJson('/api/mobile/v1/me', $operatorSession)->assertOk()->assertJsonMissing(['key' => MobileReceiptQuarantineRelease::OPERATION]);
        $capability = collect($this->getJson('/api/mobile/v1/me', $session)->assertOk()->json('capabilities'))->firstWhere('key', MobileReceiptQuarantineRelease::OPERATION);
        $this->assertSame([$manifest['quarantineClientId']], array_column($capability['scopes'], 'clientId'));
        $this->assertSame([$manifest['quarantineWarehouseId']], array_column($capability['scopes'], 'warehouseId'));
        $this->getJson($base.'/release-context'.$this->pair($manifest, 'Other'), $session)->assertNotFound();
        $pending = GoodsReceipt::query()->where('receipt_number', $manifest['quarantinePendingReference'])->sole()->quarantineCases()->sole();
        $this->getJson(self::API.'/'.$pending->id.'/release-context'.$pair, $session)->assertConflict();
        $controlReceipt = GoodsReceipt::query()->where('receipt_number', $manifest['quarantineOtherReference'])->sole();
        $controlOperator = User::query()->where('email', 'almacen2@mobile-lab.test')->sole();
        app(GoodsReceiptConfirmationService::class)->confirm($controlReceipt, $controlOperator);
        $this->assertDatabaseHas('stock_pallets', ['goods_receipt_id' => $controlReceipt->id, 'status' => StockPallet::STATUS_BLOCKED]);

        $stock = StockPallet::query()->findOrFail($case->stock_pallet_id);
        $before = $stock->getRawOriginal();
        $untouched = $this->otherRecords($stock->id);
        $ledgerCount = InventoryMovement::query()->count();
        $context = $this->getJson($base.'/release-context'.$pair, $session)->assertOk()
            ->assertJsonPath('caseId', (string) $case->id)->assertJsonPath('receiptId', 'entrada-'.$receipt->id)
            ->assertJsonPath('receiptReference', $receipt->receipt_number)->assertJsonPath('stockId', (string) $stock->id)
            ->assertJsonPath('lineId', (string) $case->goods_receipt_line_id)->assertJsonPath('state', 'held')
            ->assertJsonPath('clientId', $manifest['quarantineClientId'])->assertJsonPath('warehouseId', $manifest['quarantineWarehouseId'])
            ->assertJsonPath('units', 6)->assertJsonPath('lot', $stock->lot)->assertJsonPath('location', $stock->location->code)
            ->assertJsonMissingPath('reason')->assertJsonMissingPath('evidence_path')->json();
        $this->getJson($base.'/release-context'.$pair, $otherSession)->assertOk()->assertExactJson($context);
        $this->assertMatchesRegularExpression('/^[0-9a-f]{64}$/', $context['precondition']);
        $input = ['precondition' => $context['precondition'], 'reason' => '  Inspección sintética conforme  '];
        $proof = $this->postJson($base.'/release'.$pair, $input, $session + ['Idempotency-Key' => $key])->assertOk()
            ->assertJsonPath('operationKey', $key)->assertJsonPath('state', 'released')->assertJsonPath('stockId', (string) $stock->id)
            ->assertJsonPath('units', 6)->assertJsonPath('lot', $stock->lot)->assertJsonPath('unitsDelta', 0)
            ->assertJsonPath('movementType', 'unblock')->assertJsonMissingPath('reason')->json();

        $after = $stock->refresh()->getRawOriginal();
        $this->assertSame(StockPallet::STATUS_AVAILABLE, $stock->status);
        $this->assertNull($stock->blocked_reason);
        $this->assertEquals($before, array_replace($after, array_intersect_key($before, array_flip(['status', 'stock_category', 'blocked_reason', 'updated_at']))));
        $this->assertEquals($untouched, $this->otherRecords($stock->id));
        $this->assertDatabaseCount('inventory_movements', $ledgerCount + 1);
        $this->assertDatabaseHas('inventory_movements', [
            'id' => $proof['movementId'], 'correlation_id' => $proof['correlationId'], 'movement_type' => InventoryMovement::UNBLOCK,
            'units_before' => 6, 'units_delta' => 0, 'units_after' => 6, 'stock_pallet_id' => $stock->id,
            'from_location_id' => $stock->location_id, 'to_location_id' => $stock->location_id,
            'from_warehouse_id' => $case->warehouse_id, 'to_warehouse_id' => $case->warehouse_id,
        ]);
        $this->assertDatabaseHas('mobile_operation_receipts', ['operation_key' => $key, 'inventory_movement_id' => $proof['movementId']]);
        $this->assertSame(1, DB::table('audit_logs')->where('event', 'receipt_quarantine_released')->where('correlation_id', $proof['correlationId'])->count());
        $this->assertSame('Inspección sintética conforme', $case->refresh()->release_reason);

        $readback = $base.'/release-operations/'.$key.$pair;
        $newSession = $this->headers($admin);
        $this->getJson($readback, $newSession)->assertOk()->assertExactJson($proof);
        $this->postJson($base.'/release'.$pair, $input, $newSession + ['Idempotency-Key' => $key])->assertOk()->assertExactJson($proof);
        $this->postJson($base.'/release'.$pair, array_replace($input, ['reason' => 'Otro motivo']), $newSession + ['Idempotency-Key' => $key])
            ->assertConflict()->assertJsonPath('code', 'idempotency_conflict');
        $this->getJson($readback, $otherSession)->assertNotFound();
        $this->postJson($base.'/release'.$pair, $input, $otherSession + ['Idempotency-Key' => $key])->assertNotFound();
        $this->postJson($base.'/release'.$pair, $input, $otherSession + ['Idempotency-Key' => (string) Str::uuid()])->assertConflict();
        $this->getJson(self::API.$pair, $newSession)->assertOk()->assertJsonPath('totals.heldCases', 0);
        $historical = collect($this->getJson('/api/mobile/v1/me', $newSession)->assertOk()->json('capabilities'))->firstWhere('key', MobileReceiptQuarantineRelease::OPERATION);
        $this->assertContains($manifest['quarantineClientId'], array_column($historical['scopes'], 'clientId'));
        OperationalTaskScope::query()->where('user_id', $admin->id)->where('warehouse_id', $case->warehouse_id)->update(['enabled' => false]);
        $this->getJson($readback, $newSession)->assertNotFound();
        $this->assertDatabaseCount('inventory_movements', $ledgerCount + 1);
        $this->assertSame(1, DB::table('mobile_operation_receipts')->where('operation', MobileReceiptQuarantineRelease::OPERATION)->count());
    }

    public function test_rejects_stale_lot_protected_location_revoked_opt_in_and_release_done_on_web(): void
    {
        [$admin, , $manifest, $receipt, $case] = $this->fixture();
        $session = $this->headers($admin);
        $base = self::API.'/'.$case->id;
        $pair = $this->pair($manifest);
        $key = (string) Str::uuid();
        $stock = StockPallet::query()->findOrFail($case->stock_pallet_id);
        $lot = $stock->lot;
        $ledger = InventoryMovement::query()->count();
        $this->getJson($base.'/release-context', $session)->assertUnprocessable();
        config(['mobile.receipt_quarantine_release' => false]);
        $this->getJson($base.'/release-context'.$pair, $session)->assertNotFound();
        config(['mobile.receipt_quarantine_release' => true]);
        $context = $this->getJson($base.'/release-context'.$pair, $session)->assertOk()->json();
        $input = ['precondition' => $context['precondition'], 'reason' => 'Inspección sintética'];
        $this->postJson($base.'/release'.$pair, $input + ['returnDestination' => 19], $session + ['Idempotency-Key' => $key])->assertUnprocessable();
        $this->postJson($base.'/release'.$pair, array_replace($input, ['reason' => '  ']), $session + ['Idempotency-Key' => $key])->assertUnprocessable();
        DB::table('stock_pallets')->where('id', $stock->id)->update(['lot' => 'LOTE-SINTETICO-ALTERADO']);
        $this->getJson($base.'/release-context'.$pair, $session)->assertConflict();
        $this->postJson($base.'/release'.$pair, $input, $session + ['Idempotency-Key' => $key])->assertConflict();
        DB::table('stock_pallets')->where('id', $stock->id)->update(['lot' => $lot]);

        $location = $stock->location;
        $location->update(['code' => 'CUARENTENA-UBICACION-SINTETICA']);
        $updated = $this->getJson($base.'/release-context'.$pair, $session)->assertOk()->json();
        $this->assertNotSame($context['precondition'], $updated['precondition']);
        $this->postJson($base.'/release'.$pair, $input, $session + ['Idempotency-Key' => $key])->assertConflict();
        $input['precondition'] = $updated['precondition'];

        $zone = LocationCapacitySetting::query()->create([
            'location_id' => $stock->location_id, 'version' => 1, 'facts' => ['use' => ['status' => 'accredited', 'value' => 'quarantine']],
        ]);
        $this->getJson($base.'/release-context'.$pair, $session)->assertConflict();
        $this->postJson($base.'/release'.$pair, $input, $session + ['Idempotency-Key' => $key])->assertUnprocessable();
        $this->assertDatabaseMissing('mobile_operation_receipts', ['operation_key' => $key]);
        $this->assertDatabaseCount('inventory_movements', $ledger);
        $this->assertSame(ReceiptQuarantineCase::HELD, $case->refresh()->status);

        $zone->update(['version' => 2, 'facts' => ['use' => ['status' => 'accredited', 'value' => 'available']]]);
        app(ReceiptQuarantine::class)->release($admin, $receipt, $case, $input['reason'], $key);
        $this->postJson($base.'/release'.$pair, $input, $session + ['Idempotency-Key' => $key])->assertConflict();
        $this->getJson($base.'/release-operations/'.$key.$pair, $session)->assertNotFound();
        $this->assertDatabaseCount('inventory_movements', $ledger + 1);
        $this->assertDatabaseMissing('mobile_operation_receipts', ['operation_key' => $key]);
    }

    public function test_rejects_returns_and_rolls_back_the_canonical_ledger_and_receipt_if_audit_fails(): void
    {
        [$admin, , $manifest, $receipt, $case] = $this->fixture();
        $session = $this->headers($admin);
        $base = self::API.'/'.$case->id;
        $pair = $this->pair($manifest);
        $key = (string) Str::uuid();
        $context = $this->getJson($base.'/release-context'.$pair, $session)->assertOk()->json();
        $input = ['precondition' => $context['precondition'], 'reason' => 'Inspección sintética'];
        $returned = ReturnCase::query()->create([
            'client_id' => $receipt->client_id, 'warehouse_id' => $case->warehouse_id, 'public_id' => (string) Str::uuid(),
            'creation_hash' => str_repeat('a', 64), 'kind' => 'client', 'state' => 'inspection', 'reason' => 'Devolución sintética',
        ]);
        $line = $returned->lines()->create([
            'goods_receipt_id' => $receipt->id, 'operation_key' => (string) Str::uuid(),
            'creation_hash' => str_repeat('b', 64), 'description' => 'Control sintético',
        ]);
        $this->getJson($base.'/release-context'.$pair, $session)->assertNotFound();
        $this->postJson($base.'/release'.$pair, $input, $session + ['Idempotency-Key' => $key])->assertNotFound();
        $line->update(['goods_receipt_id' => null]);

        $fail = true;
        DB::listen(static function (QueryExecuted $query) use (&$fail): void {
            if ($fail && str_starts_with($query->sql, 'insert into "audit_logs"')) {
                throw new RuntimeException('fixture: release audit failed');
            }
        });
        $ledger = InventoryMovement::query()->count();
        $this->postJson($base.'/release'.$pair, $input, $session + ['Idempotency-Key' => $key])->assertInternalServerError();
        $this->assertDatabaseCount('inventory_movements', $ledger);
        $this->assertDatabaseMissing('mobile_operation_receipts', ['operation_key' => $key]);
        $this->assertSame(ReceiptQuarantineCase::HELD, $case->refresh()->status);
        $this->assertDatabaseHas('stock_pallets', ['id' => $case->stock_pallet_id, 'status' => StockPallet::STATUS_BLOCKED]);
        $fail = false;
        $this->postJson($base.'/release'.$pair, $input, $session + ['Idempotency-Key' => $key])->assertOk();
        $this->assertDatabaseCount('inventory_movements', $ledger + 1);
    }

    private function fixture(): array
    {
        $admin = $this->actor('administracion', Role::ADMINISTRACION);
        $operator = $this->actor('almacen', Role::ALMACEN);
        $this->actor('almacen2', Role::ALMACEN);
        $manifest = (new MobileReceiptQuarantineFixture('RL31DEC40A1'))->seed();
        $receipt = GoodsReceipt::query()->where('receipt_number', $manifest['quarantineHeldReference'])->sole();

        return [$admin, $operator, $manifest, $receipt, $receipt->quarantineCases()->sole()];
    }

    private function otherRecords(int $stock): array
    {
        return [
            DB::table('stock_pallets')->where('id', '<>', $stock)->orderBy('id')->get()->all(),
            DB::table('stock_reservations')->orderBy('id')->get()->all(),
            DB::table('goods_dispatches')->orderBy('id')->get()->all(),
            DB::table('locations')->orderBy('id')->get()->all(),
            DB::table('goods_receipts')->orderBy('id')->get()->all(),
        ];
    }

    private function pair(array $manifest, string $prefix = ''): string
    {
        return '?'.http_build_query(['clientId' => $manifest['quarantine'.$prefix.'ClientId'], 'warehouseId' => $manifest['quarantine'.$prefix.'WarehouseId']]);
    }

    private function actor(string $name, string $role): User
    {
        return User::factory()->withRole(Role::query()->where('slug', $role)->sole())->create(['email' => $name.'@mobile-lab.test']);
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
