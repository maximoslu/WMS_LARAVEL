<?php

namespace Tests\Feature;

use App\Http\Middleware\MobileAwareCors;
use App\Http\Middleware\MobileLabRequest;
use App\Models\Client;
use App\Models\Item;
use App\Models\MerchandiseRequest;
use App\Models\OperationalTaskScope;
use App\Models\Role;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Mobile\MobileSessionService;
use App\Services\Stock\PackingStation;
use Database\Seeders\RoleSeeder;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;
use Tests\TestCase;

final class MobilePackingParcelTest extends TestCase
{
    use RefreshDatabase;

    private const API = '/api/mobile/v1/tasks/packing';

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutMiddleware([MobileAwareCors::class, MobileLabRequest::class]);
        $this->seed(RoleSeeder::class);
        config(['mobile.variant' => 'grouped', 'mobile.packing_read' => true, 'mobile.packing_parcel' => true]);
    }

    public function test_create_and_recover_one_canonical_parcel_without_stock_or_dispatch_changes(): void
    {
        [$client, $site, $actor, $other, $job, $order, $first, $second] = $this->fixture();
        $path = self::API.'/'.$job;
        $firstSession = $this->headers($actor);
        $newSession = $this->headers($actor);
        $otherSession = $this->headers($other);
        $key = (string) Str::uuid();
        $account = $this->getJson('/api/mobile/v1/me', $firstSession)->assertOk()->json('capabilities');
        $this->assertSame([[
            'clientId' => (string) $client->id, 'clientName' => $client->name,
            'warehouseId' => (string) $site->id, 'warehouseName' => $site->name,
        ]], collect($account)->firstWhere('key', 'packing.parcel.create')['scopes']);
        $this->getJson($path.'/parcel-context?limit=1', $firstSession)->assertOk()
            ->assertJsonPath('jobId', (string) $job)->assertJsonPath('clientId', (string) $client->id)
            ->assertJsonPath('warehouseId', (string) $site->id)->assertJsonPath('orderReference', $order->referenceCode())
            ->assertJsonPath('lines.0.id', (string) $first->id)->assertJsonPath('lines.0.remainingUnits', 8)
            ->assertJsonPath('nextPage', 2);
        $this->getJson($path.'/parcel-context?limit=1&page=2', $firstSession)->assertOk()
            ->assertJsonPath('lines.0.id', (string) $second->id)->assertJsonPath('nextPage', null);
        $this->getJson($path.'/parcel-context?limit=51', $firstSession)->assertUnprocessable();

        $input = $this->input($first->id, 5);
        $receipt = $this->postJson($path.'/parcels', $input, $firstSession + ['Idempotency-Key' => $key])->assertOk()
            ->assertJsonPath('operationKey', $key)->assertJsonPath('state', 'registered')->assertJsonPath('quantityUnits', 5)->json();
        $this->assertMatchesRegularExpression('/^PKG-[0-9A-F]{32}$/', $receipt['labelCode']);
        $this->postJson($path.'/parcels', $input, $newSession + ['Idempotency-Key' => $key])->assertOk()->assertExactJson($receipt);
        $this->getJson($path.'/parcel-operations/'.$key, $newSession)->assertOk()->assertExactJson($receipt);
        $this->getJson($path.'/parcel-operations/'.$key, $otherSession)->assertNotFound();
        $this->postJson($path.'/parcels', array_replace($input, ['weightGrams' => 80]), $newSession + ['Idempotency-Key' => $key])
            ->assertConflict()->assertJsonPath('code', 'idempotency_conflict');
        $this->postJson($path.'/parcels', $this->input($first->id, 4), $otherSession + ['Idempotency-Key' => (string) Str::uuid()])
            ->assertUnprocessable();
        $this->getJson($path.'/parcel-context', $firstSession)->assertOk()->assertJsonPath('lines.0.remainingUnits', 3);
        $this->assertDatabaseCount('packing_parcels', 1);
        $this->assertDatabaseHas('packing_parcels', ['id' => $receipt['parcelId'], 'code' => $receipt['labelCode'], 'evidence' => null, 'evidence_mime' => null]);
        $this->assertSame(1, DB::table('audit_logs')->where('event', 'packing.parcel_added')->where('correlation_id', $key)->count());
        $this->assertDatabaseHas('packing_jobs', ['id' => $job, 'state' => 'pending', 'goods_dispatch_id' => null]);
        $this->assertDatabaseCount('inventory_movements', 0);
        $this->assertDatabaseCount('goods_dispatches', 0);

        $this->actingAs($actor)->get(route('packing.label', [$job, $receipt['parcelId']]))->assertOk()->assertSee($receipt['labelCode']);
    }

    public function test_scope_role_flags_evidence_and_non_unit_lines_are_enforced(): void
    {
        [$client, $site, $actor, , $job, , $first, , $pallet] = $this->fixture();
        $headers = $this->headers($actor);
        $path = self::API.'/'.$job;
        $admin = User::factory()->withRole(Role::query()->where('slug', Role::ADMINISTRACION)->sole())->create();
        OperationalTaskScope::query()->create(['client_id' => $client->id, 'warehouse_id' => $site->id, 'user_id' => $admin->id, 'enabled' => true]);
        $this->getJson($path.'/parcel-context', $this->headers($admin))->assertForbidden();
        config(['mobile.packing_parcel' => false]);
        $this->getJson($path.'/parcel-context', $headers)->assertNotFound();
        config(['mobile.packing_parcel' => true]);

        $key = $headers + ['Idempotency-Key' => (string) Str::uuid()];
        $this->postJson($path.'/parcels', $this->input($pallet->id, 1), $key)->assertUnprocessable();
        $this->postJson($path.'/parcels', $this->input($first->id, 1) + ['evidence' => 'FOTO-SINTETICA'], $key)->assertUnprocessable();
        $this->postJson($path.'/parcels', array_replace($this->input($first->id, 1), ['quantityUnits' => '1']), $key)->assertUnprocessable();

        $another = Warehouse::factory()->for($client)->create(['active' => true]);
        OperationalTaskScope::query()->create(['client_id' => $client->id, 'warehouse_id' => $another->id, 'user_id' => $actor->id, 'enabled' => true]);
        OperationalTaskScope::query()->where('user_id', $actor->id)->where('warehouse_id', $site->id)->update(['enabled' => false]);
        $this->getJson($path.'/parcel-context', $headers)->assertNotFound();
        $this->postJson($path.'/parcels', $this->input($first->id, 1), $key)->assertNotFound();
        $this->assertDatabaseCount('packing_parcels', 0);
    }

    public function test_void_preserves_the_receipt_and_audit_failure_rolls_back_creation(): void
    {
        [$client, $site, $actor, , $job, , $first] = $this->fixture();
        $headers = $this->headers($actor);
        $path = self::API.'/'.$job;
        $key = (string) Str::uuid();
        $fail = true;
        DB::listen(static function (QueryExecuted $query) use (&$fail): void {
            if ($fail && str_starts_with($query->sql, 'insert into "audit_logs"')) {
                throw new RuntimeException('fixture: parcel audit write failed');
            }
        });
        $input = $this->input($first->id, 3);
        $this->postJson($path.'/parcels', $input, $headers + ['Idempotency-Key' => $key])->assertInternalServerError();
        $this->assertDatabaseCount('packing_parcels', 0);
        $fail = false;
        $receipt = $this->postJson($path.'/parcels', $input, $headers + ['Idempotency-Key' => $key])->assertOk()->json();
        app(PackingStation::class)->voidParcel($actor, $job, (int) $receipt['parcelId']);
        $this->getJson($path.'/parcel-operations/'.$key, $headers)->assertOk()->assertJsonPath('state', 'voided')
            ->assertJsonPath('labelCode', $receipt['labelCode'])->assertJsonPath('quantityUnits', 3);
        $this->postJson($path.'/parcels', $input, $headers + ['Idempotency-Key' => $key])->assertConflict();
        $this->getJson($path.'/parcel-context', $headers)->assertOk()->assertJsonPath('lines.0.remainingUnits', 8);
        DB::table('packing_profiles')->where('client_id', $client->id)->where('warehouse_id', $site->id)->update(['enabled' => false]);
        $this->getJson('/api/mobile/v1/me', $headers)->assertOk()->assertJsonFragment(['key' => 'packing.parcel.create']);
        $this->getJson($path.'/parcel-operations/'.$key, $headers)->assertOk()->assertJsonPath('state', 'voided');
        $this->getJson($path.'/parcel-context', $headers)->assertConflict();
        $this->assertDatabaseCount('inventory_movements', 0);
    }

    public function test_mixed_parcel_reuses_the_canonical_contents_and_recovers_for_the_same_operator(): void
    {
        [$client, $site, $actor, $other, $job, , $first, $second] = $this->fixture();
        $path = self::API.'/'.$job;
        $firstSession = $this->headers($actor);
        $key = (string) Str::uuid();
        $headers = $firstSession + ['Idempotency-Key' => $key];
        $lines = [
            ['lineId' => (string) $first->id, 'quantityUnits' => 3],
            ['lineId' => (string) $second->id, 'quantityUnits' => 2],
        ];
        $input = ['contents' => $lines, 'packaging' => 'box', 'weightGrams' => 90,
            'lengthMm' => 80, 'widthMm' => 70, 'heightMm' => 60];
        $this->postJson($path.'/parcels', $input, $headers)->assertNotFound();
        config(['mobile.packing_parcel_mixed' => true]);
        $capabilities = $this->getJson('/api/mobile/v1/me', $firstSession)->assertOk()->json('capabilities');
        $this->assertSame(
            collect($capabilities)->firstWhere('key', 'packing.parcel.create')['scopes'],
            collect($capabilities)->firstWhere('key', 'packing.parcel.mixed')['scopes'],
        );
        $receipt = $this->postJson($path.'/parcels', $input, $headers)->assertOk()
            ->assertJsonPath('operationKey', $key)->assertJsonPath('contents', $lines)->json();
        $newSession = $this->headers($actor);
        $this->postJson($path.'/parcels', array_replace($input, ['contents' => array_reverse($lines)]),
            $newSession + ['Idempotency-Key' => $key])->assertOk()->assertExactJson($receipt);
        $this->postJson($path.'/parcels', $this->input($first->id, 3), $headers)
            ->assertConflict()->assertJsonPath('code', 'idempotency_conflict');
        $this->getJson($path.'/parcel-operations/'.$key, $this->headers($other))->assertNotFound();
        $this->getJson($path.'/parcel-context', $newSession)->assertOk()
            ->assertJsonPath('lines.0.id', (string) $first->id)->assertJsonPath('lines.0.remainingUnits', 5)
            ->assertJsonCount(1, 'lines');

        config(['mobile.packing_parcel_mixed' => false]);
        $this->getJson($path.'/parcel-operations/'.$key, $newSession)->assertOk()->assertExactJson($receipt);
        $this->actingAs($actor)->get(route('packing.label', [$job, $receipt['parcelId']]))->assertOk()
            ->assertSee($receipt['labelCode']);
        $this->assertDatabaseCount('packing_parcels', 1);
        $this->assertSame(1, DB::table('audit_logs')->where('event', 'packing.parcel_added')
            ->where('correlation_id', $key)->count());
        $this->assertDatabaseCount('inventory_movements', 0);
        $this->assertDatabaseCount('goods_dispatches', 0);

        OperationalTaskScope::query()->where('client_id', $client->id)
            ->where('warehouse_id', $site->id)->where('user_id', $actor->id)->update(['enabled' => false]);
        $this->getJson($path.'/parcel-operations/'.$key, $newSession)->assertForbidden();
    }

    public function test_mixed_parcel_rejects_repeated_lines_invalid_units_and_insufficient_balance_atomically(): void
    {
        [, , $actor, , $job, , $first, $second, $pallet] = $this->fixture();
        config(['mobile.packing_parcel_mixed' => true]);
        $path = self::API.'/'.$job.'/parcels';
        $headers = $this->headers($actor) + ['Idempotency-Key' => (string) Str::uuid()];
        $input = ['packaging' => 'box', 'weightGrams' => 90, 'lengthMm' => 80, 'widthMm' => 70, 'heightMm' => 60];
        $line = ['lineId' => (string) $first->id, 'quantityUnits' => 3];
        $secondLine = ['lineId' => (string) $second->id, 'quantityUnits' => 1];

        foreach ([
            [$line],
            [$line, array_replace($line, ['quantityUnits' => 1])],
            [$line, array_replace($secondLine, ['quantityUnits' => '1'])],
            [$line, array_replace($secondLine, ['quantityUnits' => 3])],
            [$line, array_replace($secondLine, ['lineId' => (string) $pallet->id])],
            [$line, array_replace($secondLine, ['lineId' => '99999'])],
        ] as $invalid) {
            $this->postJson($path, $input + ['contents' => $invalid], $headers)->assertUnprocessable();
        }
        $this->postJson($path, $input + ['contents' => [$line, $secondLine], 'lineId' => $line['lineId']], $headers)
            ->assertUnprocessable();
        $this->assertDatabaseCount('packing_parcels', 0);

        $this->postJson($path, $input + ['contents' => [$line, $secondLine]], $headers)->assertOk();
        $this->assertDatabaseCount('packing_parcels', 1);
    }

    private function fixture(): array
    {
        $client = Client::factory()->create(['active' => true]);
        $site = Warehouse::factory()->for($client)->create(['active' => true]);
        $role = Role::query()->where('slug', Role::ALMACEN)->sole();
        $actor = User::factory()->withRole($role)->create();
        $other = User::factory()->withRole($role)->create();
        foreach ([$actor, $other] as $operator) {
            OperationalTaskScope::query()->create([
                'client_id' => $client->id, 'warehouse_id' => $site->id, 'user_id' => $operator->id, 'enabled' => true,
            ]);
        }
        DB::table('packing_profiles')->insert(['client_id' => $client->id, 'warehouse_id' => $site->id, 'enabled' => true]);
        $order = MerchandiseRequest::factory()->for($client)->create(['status' => MerchandiseRequest::STATUS_PREPARING]);
        $item = Item::factory()->for($client)->create(['sku' => 'MOB-PARCEL-FIXTURE']);
        $lines = [];
        foreach ([['unit', 8], ['unit', 2], ['pallet', 6]] as [$type, $units]) {
            $lines[] = $order->lines()->create([
                'item_id' => $item->id, 'line_type' => $type, 'requested_units' => $units,
                'requested_pallets' => $type === 'pallet' ? 1 : 0, 'units_per_pallet' => $type === 'pallet' ? $units : 0,
            ]);
        }
        [$first, $second, $pallet] = $lines;
        $job = app(PackingStation::class)->enqueue($order, $site->id, (string) Str::uuid(), [
            $first->id => 8, $second->id => 2, $pallet->id => 6,
        ]);

        return [$client, $site, $actor, $other, $job, $order, $first, $second, $pallet];
    }

    private function input(int $line, int $quantity): array
    {
        return [
            'lineId' => (string) $line, 'quantityUnits' => $quantity, 'packaging' => 'box',
            'weightGrams' => 50, 'lengthMm' => 80, 'widthMm' => 70, 'heightMm' => 60,
        ];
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
