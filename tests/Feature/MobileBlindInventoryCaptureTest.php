<?php

namespace Tests\Feature;

use App\Http\Middleware\MobileAwareCors;
use App\Http\Middleware\MobileLabRequest;
use App\Models\OperationalTaskScope;
use App\Models\StockInventorySession;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Mobile\MobileSessionService;
use App\Services\Stock\BlindStockCount;
use App\Services\Stock\StockSerials;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;
use Tests\Support\BlindInventoryFixture as Fixture;
use Tests\TestCase;

final class MobileBlindInventoryCaptureTest extends TestCase
{
    use RefreshDatabase;

    private const API = '/api/mobile/v1/inventory/blind-counts';

    protected function setUp(): void
    {
        parent::setUp();

        config(['mobile.blind_counts' => true, 'mobile.blind_capture' => true]);
        $this->withoutMiddleware([MobileAwareCors::class, MobileLabRequest::class]);
    }

    public function test_a_closed_matching_round_has_one_neutral_receipt_across_sessions_and_keys(): void
    {
        ['counter' => $first, 'recounter' => $second, 'count' => $count, 'batch' => $batch] = $this->fixture();
        $line = $count->countLines()->sole();
        $actor = $this->headers($first);
        $other = $this->headers($second);
        $path = $this->path($count);
        $payload = Fixture::reading(1, physical: 137);
        $key = (string) Str::uuid();
        $operation = self::API.'/reading-operations/'.$key;
        $before = $batch->fresh()->getRawOriginal();

        $this->getJson('/api/mobile/v1/me', $actor)->assertOk()->assertJsonFragment(['key' => 'blind-counts.capture']);
        $this->getJson($path.'/reading-context', $actor)->assertOk()->assertExactJson([
            'countId' => (string) $count->id, 'lineId' => (string) $line->id,
            'round' => 1, 'version' => 1, 'requiresSerials' => false,
        ]);
        $this->getJson($path.'/reading-context', $other)->assertNotFound();
        $complete = $this->postJson($path.'/readings', $payload, $actor + ['Idempotency-Key' => $key])->assertOk()->json();
        $this->assertSame(
            ['operationKey', 'countId', 'lineId', 'round', 'version', 'state', 'recordedAt', 'correlationId'],
            array_keys($complete),
        );
        $this->assertSame($key, $complete['operationKey']);
        $this->assertSame('recorded', $complete['state']);
        $this->assertSame(StockInventorySession::STATUS_COMPLETED, $count->fresh()->status);
        $this->assertSame('matched', $line->fresh()->state);
        $later = $this->headers($first);
        $this->getJson($operation, $later)->assertOk()->assertExactJson($complete);
        $this->postJson($path.'/readings', $payload, $later + ['Idempotency-Key' => $key])->assertOk()->assertExactJson($complete);
        $this->postJson($path.'/readings', array_replace($payload, ['physical' => 130]), $later + ['Idempotency-Key' => $key])
            ->assertConflict()->assertJsonPath('code', 'idempotency_conflict');
        $this->postJson($path.'/readings', $payload, $later + ['Idempotency-Key' => (string) Str::uuid()])
            ->assertConflict()->assertJsonPath('code', 'reading_unavailable');
        $this->getJson($operation, $other)->assertNotFound();
        $this->assertDatabaseCount('mobile_blind_reading_receipts', 1);
        $this->assertDatabaseCount('stock_inventory_readings', 1);
        $this->assertDatabaseCount('inventory_movements', 0);
        $this->assertSame($before, $batch->fresh()->getRawOriginal());
    }

    public function test_the_second_round_rechecks_actor_and_exact_pair_without_an_inventory_adjustment(): void
    {
        ['counter' => $first, 'recounter' => $second, 'count' => $count, 'client' => $client,
            'warehouse' => $warehouse, 'batch' => $batch] = $this->fixture();
        $line = $count->countLines()->sole();
        $actor = $this->headers($first);
        $other = $this->headers($second);
        $path = $this->path($count);
        $firstKey = (string) Str::uuid();
        $secondKey = (string) Str::uuid();
        $this->postJson($path.'/readings', Fixture::reading(1), $actor + ['Idempotency-Key' => $firstKey])
            ->assertOk()->assertJsonPath('state', 'recorded');
        $this->assertSame('second', $line->fresh()->state);
        $this->getJson($path.'/reading-context', $actor)->assertNotFound();
        $this->getJson($path.'/reading-context', $other)->assertOk()->assertJsonPath('round', 2);
        $this->postJson($path.'/readings', Fixture::reading(2), $actor + ['Idempotency-Key' => $secondKey])->assertNotFound();
        $this->postJson($path.'/readings', Fixture::reading(2, version: 2), $other + ['Idempotency-Key' => $secondKey])
            ->assertConflict()->assertJsonPath('code', 'reading_unavailable');
        $this->postJson($path.'/readings', Fixture::reading(2), $other + ['Idempotency-Key' => $secondKey])
            ->assertOk()->assertJsonPath('state', 'recorded');
        $this->assertSame('review', $line->fresh()->state);
        $this->assertSame(137, $batch->fresh()->quantity_units);
        $this->assertDatabaseCount('inventory_movements', 0);

        $otherWarehouse = Warehouse::factory()->for($client)->create(['code' => 'MOB-BLIND-SECONDARY', 'active' => true]);
        OperationalTaskScope::query()->create([
            'user_id' => $first->id, 'client_id' => $client->id, 'warehouse_id' => $otherWarehouse->id, 'enabled' => true,
        ]);
        OperationalTaskScope::query()->where('user_id', $first->id)->where('warehouse_id', $warehouse->id)
            ->update(['enabled' => false]);
        $this->getJson(self::API.'/reading-operations/'.$firstKey, $actor)->assertNotFound();
        $this->postJson($path.'/readings', Fixture::reading(1), $actor + ['Idempotency-Key' => $firstKey])->assertNotFound();
        OperationalTaskScope::query()->where('user_id', $first->id)->where('warehouse_id', $warehouse->id)
            ->update(['enabled' => true]);
        $new = User::factory()->for($first->role)->create();
        $count->update(['counter_id' => $new->id]);
        $this->getJson(self::API.'/reading-operations/'.$firstKey, $actor)->assertNotFound();
        $this->getJson(self::API.'/reading-operations/'.$secondKey, $other)->assertOk()->assertJsonPath('round', 2);
        $this->assertDatabaseCount('mobile_blind_reading_receipts', 2);
        $this->assertDatabaseCount('stock_inventory_readings', 2);
    }

    public function test_stale_stock_gets_a_durable_review_receipt_without_recording_the_submitted_units(): void
    {
        ['counter' => $first, 'count' => $count, 'batch' => $batch] = $this->fixture();
        $line = $count->countLines()->sole();
        $batch->update(['quantity_units' => 138]);
        $key = (string) Str::uuid();
        $actor = $this->headers($first);
        $path = $this->path($count).'/readings';
        $receipt = $this->postJson($path, Fixture::reading(1), $actor + ['Idempotency-Key' => $key])
            ->assertOk()->assertJsonPath('state', 'review_required')->json();
        $this->getJson(self::API.'/reading-operations/'.$key, $actor)->assertOk()->assertExactJson($receipt);
        $this->assertSame('stale', $line->fresh()->state);
        $this->assertDatabaseHas('mobile_blind_reading_receipts', ['operation_key' => $key, 'reading_id' => null]);
        $this->assertDatabaseCount('stock_inventory_readings', 0);
        $this->assertDatabaseCount('inventory_movements', 0);
        $this->assertSame(138, $batch->fresh()->quantity_units);
    }

    public function test_invalid_scans_flags_and_receipt_failure_never_leave_a_reading_behind(): void
    {
        ['counter' => $first, 'count' => $count] = $this->fixture();
        $line = $count->countLines()->sole();
        $key = (string) Str::uuid();
        $actor = $this->headers($first);
        $path = $this->path($count).'/readings';
        $headers = $actor + ['Idempotency-Key' => $key];

        $this->postJson($path, Fixture::reading(1) + ['expected' => 137], $headers)->assertUnprocessable();
        $this->postJson($path, array_replace(Fixture::reading(1), ['physical' => '129']), $headers)->assertUnprocessable();
        $this->postJson($path, array_replace(Fixture::reading(1), ['item' => 'AJENO']), $headers)->assertUnprocessable();
        $this->postJson($path, Fixture::reading(1) + ['serials' => 'SERIE-AJENA'], $headers)->assertUnprocessable();
        config(['mobile.blind_capture' => false]);
        $this->getJson('/api/mobile/v1/me', $actor)->assertOk()->assertJsonMissing(['key' => 'blind-counts.capture']);
        $this->postJson($path, Fixture::reading(1), $headers)->assertNotFound();
        config(['mobile.blind_capture' => true]);

        $failReceipt = true;
        DB::listen(static function (QueryExecuted $query) use (&$failReceipt): void {
            if ($failReceipt && str_starts_with($query->sql, 'insert into "mobile_blind_reading_receipts"')) {
                throw new RuntimeException('fixture: receipt insert failed');
            }
        });
        $this->postJson($path, Fixture::reading(1), $headers)->assertInternalServerError();
        $this->assertSame('first', $line->fresh()->state);
        $this->assertDatabaseCount('stock_inventory_readings', 0);
        $this->assertDatabaseCount('mobile_blind_reading_receipts', 0);
        $failReceipt = false;
        $this->postJson($path, Fixture::reading(1), $headers)->assertOk();
        $this->assertDatabaseCount('stock_inventory_readings', 1);
        $this->assertDatabaseCount('mobile_blind_reading_receipts', 1);
    }

    public function test_serial_capture_uses_the_canonical_blind_round_without_returning_serial_numbers(): void
    {
        $fixture = $this->fixture(start: false);
        ['admin' => $admin, 'counter' => $first, 'batch' => $batch, 'scope' => $scope] = $fixture;
        $batch->update(['quantity_units' => 2, 'serial_tracked' => true]);
        $receiptId = DB::table('goods_receipts')->insertGetId([
            'client_id' => $batch->client_id, 'created_by' => $admin->id, 'status' => 'confirmed',
        ]);
        $receiptLineId = DB::table('goods_receipt_lines')->insertGetId([
            'goods_receipt_id' => $receiptId, 'item_id' => $batch->item_id, 'quantity_units' => 2, 'pallet_count' => 0,
        ]);
        StockSerials::register($batch, [
            ['number' => 'SERIE-A', 'goods_receipt_line_id' => $receiptLineId],
            ['number' => 'SERIE-B', 'goods_receipt_line_id' => $receiptLineId],
        ], 'count');
        $count = app(BlindStockCount::class)->start($admin, $scope);
        $path = $this->path($count);
        $actor = $this->headers($first);
        $headers = $actor + ['Idempotency-Key' => (string) Str::uuid()];
        $this->getJson($path.'/reading-context', $actor)->assertOk()->assertJsonPath('requiresSerials', true)->assertDontSee('SERIE-A');
        $this->postJson($path.'/readings', Fixture::reading(1, physical: 2), $headers)->assertUnprocessable();
        $this->postJson($path.'/readings', Fixture::reading(1, physical: 2) + ['serials' => "SERIE-A\nserie-a"], $headers)
            ->assertUnprocessable();
        $this->postJson($path.'/readings', Fixture::reading(1, physical: 2) + ['serials' => "SERIE-A\nSERIE-X"], $headers)
            ->assertOk()->assertJsonPath('state', 'recorded')->assertDontSee('SERIE');
        $this->assertSame('second', $count->countLines()->sole()->state);
        $this->assertSame(['SERIE-A', 'SERIE-B'], $batch->fresh()->serialNumbers());
        $this->assertDatabaseCount('inventory_movements', 0);
    }

    private function fixture(bool $start = true): array
    {
        $fixture = Fixture::make();
        foreach ([$fixture['counter'], $fixture['recounter']] as $actor) {
            OperationalTaskScope::query()->create([
                'user_id' => $actor->id, 'client_id' => $fixture['client']->id, 'warehouse_id' => $fixture['warehouse']->id, 'enabled' => true,
            ]);
        }
        if ($start) {
            $fixture['count'] = app(BlindStockCount::class)->start($fixture['admin'], $fixture['scope']);
        }

        return $fixture;
    }

    private function path(StockInventorySession $count): string
    {
        return self::API.'/'.$count->id.'/lines/'.$count->countLines()->sole()->id;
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
