<?php

namespace Tests\Feature;

use App\Http\Middleware\MobileAwareCors;
use App\Http\Middleware\MobileLabRequest;
use App\Models\Client;
use App\Models\GoodsDispatch;
use App\Models\MerchandiseRequest;
use App\Models\OperationalTaskScope;
use App\Models\Role;
use App\Models\StockPallet;
use App\Models\User;
use App\Services\Mobile\MobileSessionService;
use App\Services\Stock\PackingStation;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\MobilePackingLabFixture;
use Tests\TestCase;

final class MobilePackingLabelTest extends TestCase
{
    use RefreshDatabase;

    private User $operator;

    private User $control;

    private User $owner;

    private array $fixture;

    private string $path;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware([MobileAwareCors::class, MobileLabRequest::class]);
        config(['mobile.variant' => 'grouped', 'mobile.packing_read' => true, 'mobile.packing_labels_read' => true]);
        $this->seed(RoleSeeder::class);
        $client = Client::factory()->create(['code' => 'MOB-AURORA', 'active' => true]);
        $this->owner = $this->actor('aurora', Role::CLIENTE, $client);
        $this->operator = $this->actor('almacen', Role::ALMACEN);
        $this->control = $this->actor('almacen2', Role::ALMACEN);
        $this->fixture = (new MobilePackingLabFixture('RL30DEC32F8', confirmation: true))->seed();
        $this->path = '/api/mobile/v1/tasks/packing/'.$this->fixture['packingId'].'/parcel-labels';
    }

    public function test_the_label_page_reuses_warehouse_codes_and_never_touches_stock_or_shipping(): void
    {
        $station = app(PackingStation::class);
        $job = (int) $this->fixture['packingId'];
        $record = $station->job($this->operator, $job);
        $order = MerchandiseRequest::query()->findOrFail($record->merchandise_request_id);
        $line = $order->lines()->sole();
        $voided = $station->parcels($job)[0];
        $station->voidParcel($this->operator, $job, $voided->id);
        $station->add($this->operator, $job, [
            'packaging' => 'envelope', 'weight_g' => 210, 'length_mm' => 250, 'width_mm' => 170, 'height_mm' => 22,
        ], [$line->id => 3], (string) Str::uuid(), null);
        $station->advance($this->operator, $job, 'confirm');

        $stock = StockPallet::factory()->create([
            'client_id' => $order->client_id, 'item_id' => $line->item_id, 'quantity_units' => 32, 'units_per_pallet' => 8,
            'full_pallets' => 4, 'peaks_count' => 0, 'peak_1' => 0,
        ]);
        DB::table('stock_reservations')->insert([
            'client_id' => $order->client_id, 'merchandise_request_id' => $order->id, 'merchandise_request_line_id' => $line->id,
            'stock_pallet_id' => $stock->id, 'remaining_units' => 8, 'created_at' => now(), 'updated_at' => now(),
        ]);
        GoodsDispatch::factory()->create([
            'client_id' => $order->client_id, 'created_by' => $this->operator->id, 'merchandise_request_id' => $order->id,
            'status' => GoodsDispatch::STATUS_SENT, 'sent_at' => now(),
        ]);
        $first = $station->parcels($job)[0];
        $second = $station->parcels($job)[1];
        DB::table('packing_parcels')->where('id', $second->id)->update([
            'evidence_mime' => 'image/png', 'evidence' => base64_encode('evidencia sintética reservada'),
        ]);
        $headers = $this->headers($this->operator);
        $before = $this->snapshot();
        $page = [
            'jobId' => (string) $job, 'clientId' => (string) $order->client_id,
            'warehouseId' => $this->fixture['packingWarehouseId'], 'orderReference' => $order->referenceCode(),
        ];
        $this->getJson($this->path.'?limit=1', $headers)->assertOk()->assertHeader('Cache-Control', 'no-store, private')
            ->assertExactJson($page + ['page' => 1, 'nextPage' => 2, 'items' => [[
                'id' => (string) $first->id, 'code' => $first->code, 'packaging' => 'box', 'packagingLabel' => 'Caja',
                'units' => 5, 'weightGrams' => 50, 'lengthMm' => 80, 'widthMm' => 70, 'heightMm' => 60,
            ]]])->assertDontSee($voided->code);
        $this->getJson($this->path.'?page=2&limit=1', $headers)->assertOk()
            ->assertExactJson($page + ['page' => 2, 'nextPage' => null, 'items' => [[
                'id' => (string) $second->id, 'code' => $second->code, 'packaging' => 'envelope', 'packagingLabel' => 'Sobre',
                'units' => 3, 'weightGrams' => 210, 'lengthMm' => 250, 'widthMm' => 170, 'heightMm' => 22,
            ]]]);
        $this->getJson($this->path.'?page=3&limit=1', $headers)->assertOk()
            ->assertExactJson($page + ['page' => 3, 'nextPage' => null, 'items' => []]);
        self::assertEquals($before, $this->snapshot());
    }

    public function test_the_opt_in_preserves_packing_permissions_and_only_admits_packed_or_handed_jobs(): void
    {
        $station = app(PackingStation::class);
        $job = (int) $this->fixture['packingId'];
        $headers = $this->headers($this->operator);
        config(['mobile.packing_labels_read' => false]);
        $this->getJson('/api/mobile/v1/me', $headers)->assertOk()->assertJsonMissing(['key' => 'packing.labels.read'])
            ->assertJsonFragment(['key' => 'packing.read']);
        $this->getJson($this->path, $headers)->assertNotFound();
        config(['mobile.packing_labels_read' => true]);
        $this->getJson('/api/mobile/v1/me', $headers)->assertOk()->assertJsonFragment(['key' => 'packing.labels.read']);
        $this->getJson($this->path, $headers)->assertNotFound();
        $station->advance($this->operator, $job, 'confirm');
        $station->advance($this->operator, $job, 'handoff');
        $this->getJson($this->path, $headers)->assertOk()->assertJsonCount(2, 'items');
        $this->getJson($this->path.'?limit=51', $headers)->assertUnprocessable();
        $this->getJson($this->path.'?page=0', $headers)->assertUnprocessable();

        $control = $this->headers($this->control);
        $this->getJson($this->path, $control)->assertNotFound();
        DB::table('warehouses')->where('id', $this->fixture['packingWarehouseId'])->update(['client_id' => null]);
        $otherClient = Client::factory()->create(['active' => true]);
        OperationalTaskScope::query()->create([
            'user_id' => $this->control->id, 'client_id' => $otherClient->id,
            'warehouse_id' => $this->fixture['packingWarehouseId'], 'enabled' => true,
        ]);
        $this->getJson($this->path, $control)->assertNotFound();
        $exact = OperationalTaskScope::query()->create([
            'user_id' => $this->control->id, 'client_id' => $this->fixture['packingClientId'],
            'warehouse_id' => $this->fixture['packingWarehouseId'], 'enabled' => true,
        ]);
        $this->getJson($this->path, $control)->assertOk();
        $exact->update(['enabled' => false]);
        $this->getJson($this->path, $control)->assertNotFound();
        $this->getJson($this->path, $this->headers($this->owner))->assertForbidden();
        config(['mobile.packing_read' => false]);
        $this->getJson($this->path, $headers)->assertNotFound();
        config(['mobile.packing_read' => true]);
        OperationalTaskScope::query()->where('user_id', $this->operator->id)->update(['enabled' => false]);
        $this->getJson($this->path, $headers)->assertForbidden();
        $this->getJson('/api/mobile/v1/me', $headers)->assertOk()->assertJsonMissing(['key' => 'packing.labels.read']);
    }

    private function actor(string $name, string $role, ?Client $client = null): User
    {
        return User::factory()->withRole(Role::query()->where('slug', $role)->sole())->create([
            'email' => $name.'@mobile-lab.test', 'client_id' => $client?->id,
        ]);
    }

    private function headers(User $actor): array
    {
        $session = app(MobileSessionService::class)->signIn(
            Request::create('https://localhost:18191'), $actor->email, 'password', ['id' => (string) Str::uuid(), 'platform' => 'web'],
        );

        return ['X-Mobile-Revision' => '1', 'Authorization' => 'Bearer '.$session['accessToken']];
    }

    private function snapshot(): array
    {
        return collect([
            'stock_pallets' => 'id',
            'stock_reservations' => 'id',
            'stock_reservation_events' => 'id',
            'inventory_movements' => 'id',
            'goods_dispatches' => 'id',
            'goods_dispatch_lines' => 'id',
            'goods_dispatch_line_allocations' => 'id',
            'packing_jobs' => 'id',
            'packing_parcels' => 'id',
            'audit_logs' => 'id',
            'mobile_operation_receipts' => 'operation_key',
        ])->map(fn (string $key, string $table): array => DB::table($table)->orderBy($table.'.'.$key)->get()->all())->all();
    }
}
