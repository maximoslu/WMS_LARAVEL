<?php

namespace Tests\Feature;

use App\Http\Middleware\MobileAwareCors;
use App\Http\Middleware\MobileLabRequest;
use App\Models\OperationalTaskScope;
use App\Models\Role;
use App\Models\User;
use App\Services\Mobile\MobilePackingParcelVoids;
use App\Services\Mobile\MobileSessionService;
use App\Services\Stock\PackingStation;
use Database\Seeders\RoleSeeder;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;
use Tests\Support\MobilePackingFromPickingFixture;
use Tests\TestCase;

final class MobilePackingParcelVoidTest extends TestCase
{
    use RefreshDatabase;

    private const SIZE = ['packaging' => 'box', 'weightGrams' => 1200, 'lengthMm' => 300, 'widthMm' => 200, 'heightMm' => 150];

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware([MobileAwareCors::class, MobileLabRequest::class]);
        $this->seed(RoleSeeder::class);
        config([
            'mobile.variant' => 'grouped', 'mobile.packing_read' => true, 'mobile.packing_parcel' => true,
            'mobile.packing_parcel_mixed' => true, 'mobile.packing_parcel_void' => true, 'wms.picking_laboratory' => true,
        ]);
    }

    public function test_returns_units_to_packing_once_and_keeps_both_acknowledgements_after_the_job_advances(): void
    {
        [$manifest, $actor, $other, $path, $mixed, $single, $contents] = $this->packedParcels();
        $session = $this->headers($actor);
        $otherSession = $this->headers($other);
        $capabilities = collect($this->getJson('/api/mobile/v1/me', $session)->assertOk()->json('capabilities'));
        $permission = $capabilities->firstWhere('key', MobilePackingParcelVoids::OPERATION);
        $this->assertSame($manifest['clientId'], $permission['scopes'][0]['clientId']);
        $this->assertSame($manifest['warehouseId'], $permission['scopes'][0]['warehouseId']);
        $candidates = $this->getJson($path.'/parcel-corrections', $session)->assertOk()
            ->assertJsonPath('jobId', $manifest['jobId'])->assertJsonPath('clientId', $manifest['clientId'])
            ->assertJsonPath('warehouseId', $manifest['warehouseId'])->assertJsonPath('page', 1)->assertJsonPath('nextPage', null)
            ->assertJsonCount(2, 'items')->json('items');
        [$target, $survivor] = $candidates;
        $this->assertSame([$mixed['parcelId'], $mixed['labelCode'], 7], [$target['parcelId'], $target['code'], $target['units']]);
        $this->assertSame([$single['parcelId'], $single['labelCode'], 6], [$survivor['parcelId'], $survivor['code'], $survivor['units']]);
        $this->assertNotSame($target['precondition'], $survivor['precondition']);
        $this->getJson($path.'/parcel-corrections?code='.$target['code'], $session)->assertOk()->assertJsonPath('items', [$target]);
        $seenByContender = $this->getJson($path.'/parcel-corrections?code='.$target['code'], $otherSession)->assertOk()->json('items.0');
        $this->assertSame($target, $seenByContender);
        $this->getJson($path.'/parcel-corrections?page=2', $session)->assertOk()->assertJsonPath('items', []);
        $this->getJson($path.'/parcel-corrections?code=PKG-'.str_repeat('B', 32), $session)->assertOk()->assertJsonPath('items', []);
        $this->getJson($path, $session)->assertOk()->assertJsonPath('remainingUnits', 0);

        $inventory = $this->inventory();
        $original = DB::table('packing_parcels')->where('id', $mixed['parcelId'])->first();
        $jobBefore = DB::table('packing_jobs')->where('id', $manifest['jobId'])->first();
        $key = (string) Str::uuid();
        $action = $this->action($path, $target);
        $input = $this->input($target);
        $receipt = $this->postJson($action, $input, $session + ['Idempotency-Key' => $key])->assertOk()->json();
        $this->assertSame([
            'operationKey' => $key, 'jobId' => $manifest['jobId'], 'parcelId' => $mixed['parcelId'], 'code' => $mixed['labelCode'],
            'state' => 'voided', 'returnedUnits' => 7, 'recordedAt' => $receipt['recordedAt'], 'correlationId' => $key,
        ], $receipt);
        $this->assertEquals($inventory, $this->inventory());
        $this->assertEquals($jobBefore, DB::table('packing_jobs')->where('id', $manifest['jobId'])->first());
        $voided = DB::table('packing_parcels')->where('id', $mixed['parcelId'])->first();
        $this->assertSame($actor->id, $voided->voided_by);
        $this->assertNotNull($voided->voided_at);
        $this->assertEquals((array) $original, array_replace((array) $voided, ['voided_by' => null, 'voided_at' => null]));
        $this->getJson($path, $session)->assertOk()->assertJsonPath('parcels', 1)->assertJsonPath('remainingUnits', 7);
        $this->getJson($path.'/parcel-corrections', $session)->assertOk()->assertJsonPath('items', [$survivor]);
        $this->getJson($path.'/parcel-corrections?code='.$mixed['labelCode'], $session)->assertOk()->assertJsonPath('items', []);
        $this->getJson($path.'/parcel-operations/'.$mixed['operationKey'], $session)->assertOk()
            ->assertJsonPath('state', 'voided')->assertJsonPath('labelCode', $mixed['labelCode']);

        $newSession = $this->headers($actor);
        $this->getJson($path.'/parcel-void-operations/'.$key, $newSession)->assertOk()->assertExactJson($receipt);
        $this->getJson($path.'/parcel-void-operations/'.$key, $otherSession)->assertNotFound();
        $this->postJson($action, $input, $otherSession + ['Idempotency-Key' => $key])->assertNotFound();
        $this->postJson($action, $this->input($seenByContender), $otherSession + ['Idempotency-Key' => (string) Str::uuid()])
            ->assertConflict()->assertJsonPath('code', 'conflict');
        $this->postJson($action, $input, $newSession + ['Idempotency-Key' => $key])->assertOk()->assertExactJson($receipt);
        $this->postJson($action, $input, $newSession + ['Idempotency-Key' => (string) Str::uuid()])->assertConflict()->assertJsonPath('code', 'conflict');
        $this->postJson($action, $this->input($survivor), $newSession + ['Idempotency-Key' => $key])
            ->assertConflict()->assertJsonPath('code', 'idempotency_conflict');
        $this->assertSame(1, DB::table('mobile_operation_receipts')->where('operation', MobilePackingParcelVoids::OPERATION)->count());
        $this->assertSame(1, DB::table('audit_logs')->where('event', MobilePackingParcelVoids::EVENT)->count());

        $this->postJson($path.'/parcels', self::SIZE + ['contents' => $contents], $newSession + ['Idempotency-Key' => (string) Str::uuid()])->assertOk();
        app(PackingStation::class)->advance($actor, (int) $manifest['jobId'], 'confirm');
        $this->getJson($path.'/parcel-corrections', $newSession)->assertConflict();
        $this->getJson($path.'/parcel-void-operations/'.$key, $newSession)->assertOk()->assertExactJson($receipt);
        DB::table('packing_profiles')->where('client_id', $manifest['clientId'])->where('warehouse_id', $manifest['warehouseId'])->update(['enabled' => false]);
        $this->getJson('/api/mobile/v1/me', $newSession)->assertOk()->assertJsonFragment(['key' => MobilePackingParcelVoids::OPERATION]);
        $this->getJson($path.'/parcel-void-operations/'.$key, $newSession)->assertOk()->assertExactJson($receipt);
        OperationalTaskScope::query()->where('user_id', $actor->id)->where('warehouse_id', $manifest['warehouseId'])->update(['enabled' => false]);
        $this->getJson($path.'/parcel-void-operations/'.$key, $newSession)->assertForbidden();
        $this->assertEquals($inventory, $this->inventory());
    }

    public function test_requires_role_pair_flag_exact_code_and_current_parcel_after_a_web_correction(): void
    {
        [$manifest, $actor, , $path] = $this->packedParcels();
        $session = $this->headers($actor);
        $job = (int) $manifest['jobId'];
        $admin = User::query()->where('email', 'administracion@mobile-lab.test')->sole();
        $this->getJson($path.'/parcel-corrections', $this->headers($admin))->assertForbidden();
        config(['mobile.packing_parcel_void' => false]);
        $this->getJson($path.'/parcel-corrections', $session)->assertNotFound();
        config(['mobile.packing_parcel_void' => true]);
        $this->getJson($path.'/parcel-corrections?code=pack', $session)->assertUnprocessable();
        $this->getJson($path.'/parcel-corrections?page=1001', $session)->assertUnprocessable();
        [$target, $survivor] = $this->getJson($path.'/parcel-corrections', $session)->assertOk()->json('items');
        $action = $this->action($path, $target);
        $input = $this->input($target);
        $key = (string) Str::uuid();
        $this->postJson($action, $input, $session)->assertUnprocessable()->assertJsonPath('code', 'invalid_idempotency_key');
        $this->postJson($action, $input + ['units' => 7], $session + ['Idempotency-Key' => $key])->assertUnprocessable();
        $this->postJson($action, $input + ['evidence' => str_repeat('A', 1024)], $session + ['Idempotency-Key' => $key])->assertStatus(413);
        $this->postJson($action, array_replace($input, ['code' => $survivor['code']]), $session + ['Idempotency-Key' => $key])->assertConflict();
        $this->postJson($action, array_replace($input, ['precondition' => $survivor['precondition']]), $session + ['Idempotency-Key' => $key])->assertConflict();
        $this->assertDatabaseMissing('mobile_operation_receipts', ['operation_key' => $key]);

        $station = app(PackingStation::class);
        $station->advance($actor, $job, 'confirm');
        $station->reopen($admin, $job, 'Revisar el bulto ficticio.', (string) Str::uuid());
        $this->postJson($action, $input, $session + ['Idempotency-Key' => $key])->assertConflict();
        $reopened = $this->getJson($path.'/parcel-corrections?code='.$target['code'], $session)->assertOk()->json('items.0');
        $this->assertNotSame($target['precondition'], $reopened['precondition']);
        $station->voidParcel($actor, $job, (int) $target['parcelId']);
        $this->postJson($action, $this->input($reopened), $session + ['Idempotency-Key' => $key])->assertConflict()->assertJsonPath('code', 'conflict');
        $this->getJson($path.'/parcel-void-operations/'.$key, $session)->assertNotFound();
        $this->assertDatabaseMissing('mobile_operation_receipts', ['operation_key' => $key]);
        $this->assertDatabaseMissing('audit_logs', ['event' => MobilePackingParcelVoids::EVENT]);
        $this->getJson($path, $session)->assertOk()->assertJsonPath('parcels', 1)->assertJsonPath('remainingUnits', 7);
    }

    public function test_audit_failure_rolls_back_the_void_and_allows_the_original_intent_to_finish(): void
    {
        [, $actor, , $path] = $this->packedParcels();
        $session = $this->headers($actor);
        $candidate = $this->getJson($path.'/parcel-corrections', $session)->assertOk()->json('items.0');
        $action = $this->action($path, $candidate);
        $key = (string) Str::uuid();
        $input = $this->input($candidate);
        $fail = true;
        DB::listen(static function (QueryExecuted $query) use (&$fail): void {
            if ($fail && str_starts_with($query->sql, 'insert into "audit_logs"')) {
                throw new RuntimeException('fixture: packing void audit failed');
            }
        });
        $inventory = $this->inventory();
        $this->postJson($action, $input, $session + ['Idempotency-Key' => $key])->assertInternalServerError();
        $this->assertDatabaseHas('packing_parcels', ['id' => $candidate['parcelId'], 'voided_at' => null, 'voided_by' => null]);
        $this->assertDatabaseMissing('mobile_operation_receipts', ['operation_key' => $key]);
        $this->getJson($path.'/parcel-void-operations/'.$key, $session)->assertNotFound();
        $fail = false;
        $this->postJson($action, $input, $session + ['Idempotency-Key' => $key])->assertOk()->assertJsonPath('returnedUnits', 7);
        $this->assertEquals($inventory, $this->inventory());
    }

    private function packedParcels(): array
    {
        $this->actor('administracion', Role::ADMINISTRACION);
        $actor = $this->actor('almacen', Role::ALMACEN);
        $other = $this->actor('almacen2', Role::ALMACEN);
        $manifest = (new MobilePackingFromPickingFixture('RL31DEC38B1'))->seed();
        $path = '/api/mobile/v1/tasks/packing/'.$manifest['jobId'];
        $session = $this->headers($actor);
        $contents = array_map(fn (array $row): array => ['lineId' => $row['lineId'], 'quantityUnits' => $row['quantityUnits']], $manifest['parcels'][0]['contents']);
        $single = array_diff_key($manifest['parcels'][1]['contents'][0], ['sku' => true]);
        $mixedReceipt = $this->postJson($path.'/parcels', self::SIZE + ['contents' => $contents], $session + ['Idempotency-Key' => (string) Str::uuid()])->assertOk()->json();
        $singleReceipt = $this->postJson($path.'/parcels', self::SIZE + $single, $session + ['Idempotency-Key' => (string) Str::uuid()])->assertOk()->json();

        return [$manifest, $actor, $other, $path, $mixedReceipt, $singleReceipt, $contents];
    }

    private function inventory(): array
    {
        return collect(['stock_pallets', 'stock_reservations', 'inventory_movements', 'goods_dispatches', 'goods_dispatch_lines'])
            ->mapWithKeys(fn (string $table): array => [$table => DB::table($table)->orderBy('id')->get()->all()])->all();
    }

    private function action(string $path, array $candidate): string
    {
        return $path.'/parcels/'.$candidate['parcelId'].'/void';
    }

    private function input(array $candidate): array
    {
        return ['code' => $candidate['code'], 'precondition' => $candidate['precondition']];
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
