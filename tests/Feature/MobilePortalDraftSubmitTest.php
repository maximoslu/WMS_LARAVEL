<?php

namespace Tests\Feature;

use App\Http\Middleware\MobileAwareCors;
use App\Http\Middleware\MobileLabRequest;
use App\Models\Client;
use App\Models\Item;
use App\Models\Location;
use App\Models\MerchandiseRequest;
use App\Models\Role;
use App\Models\StockPallet;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\MerchandiseRequests\MerchandiseRequestScheduleService;
use App\Services\Mobile\MobileSessionService;
use App\Support\WmsLineType;
use Carbon\CarbonImmutable;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Tests\Support\MobilePortalDraftLabFixture;
use Tests\TestCase;

final class MobilePortalDraftSubmitTest extends TestCase
{
    use RefreshDatabase;

    private const API = '/api/mobile/v1';

    private const DRAFTS = self::API.'/portal/order-drafts';

    private const OPERATIONS = self::API.'/portal/order-draft-submit-operations/';

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);
        $this->withoutMiddleware([MobileAwareCors::class, MobileLabRequest::class]);
        config([
            'mobile.portal_drafts' => true,
            'wms.merchandise_requests.schedule' => [
                'timezone' => 'Europe/Madrid', 'business_days' => [1, 2, 3, 4, 5], 'start' => '07:00', 'end' => '15:00',
            ],
        ]);
        $aurora = Client::factory()->create(['code' => 'MOB-AURORA', 'active' => true]);
        $brisa = Client::factory()->create(['code' => 'MOB-BRISA', 'active' => true]);
        foreach ([
            ['administracion', Role::ADMINISTRACION, null],
            ['aurora', Role::CLIENTE, $aurora->id],
            ['cotitular', Role::CLIENTE, $aurora->id],
            ['brisa', Role::CLIENTE, $brisa->id],
        ] as [$account, $role, $clientId]) {
            User::factory()->withRole(Role::query()->where('slug', $role)->sole())->create([
                'email' => $account.'@mobile-lab.test', 'client_id' => $clientId, 'active' => true,
                'portal_permissions' => null,
            ]);
        }
        Queue::fake();
        Notification::fake();
        Mail::fake();
        Http::preventStrayRequests();
    }

    public function test_owner_confirms_one_pending_order_at_the_wms_submission_time_without_reserving_stock(): void
    {
        config(['mobile.portal_draft_submit' => true]);
        $this->travelTo(CarbonImmutable::parse('2026-12-30T08:00:00Z'));
        $fixture = new MobilePortalDraftLabFixture('RL30DEC32F9', 'submit');
        $manifest = $fixture->seed();
        $order = MerchandiseRequest::query()->findOrFail($manifest['draftSubmitId']);
        $this->assertSame('2026-12-30', $order->requested_date->toDateString());
        $balance = DB::table('stock_pallets')->orderBy('id')->get()->all();
        $movements = DB::table('inventory_movements')->orderBy('id')->get()->all();
        Queue::fake();

        $this->travelTo(CarbonImmutable::parse('2026-12-31T15:15:00Z'));
        $aurora = $this->headers('aurora');
        $brisa = $this->headers('brisa');
        $draft = self::DRAFTS.'/'.$order->id;
        $other = self::DRAFTS.'/'.$manifest['draftSubmitOtherId'];
        $schedule = app(MerchandiseRequestScheduleService::class);
        $this->getJson(self::API.'/me', $aurora)->assertOk()
            ->assertJsonFragment(['key' => 'portal.drafts.submit', 'clientIds' => [(string) $order->client_id]])
            ->assertJsonMissing(['key' => 'portal.drafts.edit']);
        $version = $this->getJson($draft.'/submit-state', $aurora)->assertOk()
            ->assertJsonPath('subjectId', (string) $order->id)->assertJsonPath('scheduleWarning', $schedule->preSubmissionWarning())->json('version');
        $this->assertNotNull($schedule->preSubmissionWarning());
        $this->getJson($draft.'/submit-state', $brisa)->assertNotFound();
        $this->getJson($other.'/submit-state', $aurora)->assertNotFound();

        $key = (string) Str::uuid();
        $intent = ['version' => $version];
        $this->postJson($draft.'/submissions', $intent, $brisa + ['Idempotency-Key' => $key])->assertNotFound();
        $this->postJson($other.'/submissions', $intent, $aurora + ['Idempotency-Key' => $key])->assertNotFound();
        $this->postJson($draft.'/submissions', $intent + ['requested_date' => '2027-01-02'], $aurora + ['Idempotency-Key' => $key])
            ->assertUnprocessable();
        $receipt = $this->postJson($draft.'/submissions', $intent, $aurora + ['Idempotency-Key' => $key])->assertOk()
            ->assertJsonPath('key', $key)->assertJsonPath('operation', 'portal.order-draft.submit')
            ->assertJsonPath('subjectId', (string) $order->id)->assertJsonPath('recordedAt', '2026-12-31T15:15:00Z')
            ->assertJsonPath('scheduleWarning', $schedule->postSubmissionWarning())->json();

        $sent = $order->fresh();
        $this->assertSame(MerchandiseRequest::STATUS_PENDING, $sent->status);
        $this->assertSame('2026-12-31', $sent->requested_date->toDateString());
        $this->assertSame('2027-01-04', $sent->requested_delivery_date->toDateString());
        $this->assertSame($order->notes, $sent->notes);
        $this->assertSame($order->service_level, $sent->service_level);
        $this->assertSame($sent->referenceCode(), $receipt['reference']);
        $this->assertStringStartsWith('SOL-', $receipt['reference']);

        $this->deleteJson(self::API.'/auth/sessions/current', [], $aurora)->assertNoContent();
        $this->getJson(self::OPERATIONS.$key, $aurora)->assertUnauthorized();
        $aurora = $this->headers('aurora');
        $this->getJson(self::OPERATIONS.$key, $aurora)->assertOk()->assertExactJson($receipt);
        $this->postJson($draft.'/submissions', $intent, $aurora + ['Idempotency-Key' => $key])->assertOk()->assertExactJson($receipt);
        $this->postJson($draft.'/submissions', $intent, $aurora + ['Idempotency-Key' => (string) Str::uuid()])
            ->assertConflict()->assertJsonPath('code', 'draft_already_submitted');
        $this->postJson($draft.'/submissions', ['version' => str_repeat('0', 64)], $aurora + ['Idempotency-Key' => $key])
            ->assertConflict()->assertJsonPath('code', 'idempotency_conflict');
        $this->getJson(self::OPERATIONS.$key, $brisa)->assertNotFound();
        $this->getJson($draft, $aurora)->assertNotFound();
        $this->getJson(self::API.'/orders/'.$receipt['orderId'], $aurora)->assertOk()->assertJsonPath('order.id', 'pedido-'.$order->id)
            ->assertJsonPath('items.0.requestedUnits', 5);
        $this->getJson(self::API.'/orders/'.$receipt['orderId'], $brisa)->assertNotFound();
        $cotitular = $this->headers('cotitular');
        $this->getJson(self::OPERATIONS.$key, $cotitular)->assertNotFound();
        $this->postJson($draft.'/submissions', $intent, $cotitular + ['Idempotency-Key' => $key])->assertNotFound();

        $this->assertDatabaseCount('mobile_portal_draft_submit_receipts', 1);
        $this->assertDatabaseCount('merchandise_requests', 2);
        $this->assertDatabaseHas('merchandise_requests', ['id' => $manifest['draftSubmitOtherId'], 'status' => MerchandiseRequest::STATUS_DRAFT]);
        $this->assertDatabaseHas('merchandise_request_lines', ['merchandise_request_id' => $order->id, 'requested_units' => 5]);
        $this->assertDatabaseCount('goods_dispatches', 0);
        $this->assertDatabaseCount('stock_reservations', 0);
        $this->assertEquals($balance, DB::table('stock_pallets')->orderBy('id')->get()->all());
        $this->assertEquals($movements, DB::table('inventory_movements')->orderBy('id')->get()->all());
        $this->assertSame(1, DB::table('audit_logs')->where('event', 'merchandise_request_draft_submitted')->count());
        $this->assertDatabaseHas('audit_logs', [
            'event' => 'merchandise_request_draft_submitted', 'correlation_id' => $receipt['correlationId'], 'source' => 'mobile_lab',
        ]);
        $this->assertDatabaseCount('notification_deliveries', 0);
        $this->assertDatabaseCount('notifications', 0);
        Queue::assertNothingPushed();
        Notification::assertNothingSent();
        Mail::assertNothingOutgoing();
        Http::assertNothingSent();
        $this->assertSame([
            'draftSubmissions' => 1, 'draftSubmitReceipts' => 1,
            'draftSubmitReservations' => 0, 'draftSubmitShipments' => 0, 'draftSubmitNotices' => 0,
        ], $fixture->audit($manifest['draftSubmitAuditSha256']));
    }

    public function test_submission_requires_its_opt_in_and_the_latest_saved_version(): void
    {
        $manifest = (new MobilePortalDraftLabFixture('RL30DEC32FA'))->seed();
        $draft = self::DRAFTS.'/'.$manifest['draftEditId'];
        $aurora = $this->headers('aurora');
        $key = (string) Str::uuid();
        $this->getJson($draft.'/submit-state', $aurora)->assertNotFound();
        $this->getJson(self::API.'/me', $aurora)->assertOk()->assertJsonMissing(['key' => 'portal.drafts.submit']);
        $this->postJson($draft.'/submissions', ['version' => str_repeat('0', 64)], $aurora + ['Idempotency-Key' => $key])->assertNotFound();

        config(['mobile.portal_draft_submit' => true, 'mobile.portal_draft_edit' => true]);
        $earlier = $this->getJson($draft.'/submit-state', $aurora)->assertOk()->json('version');
        $state = $this->getJson($draft.'/edit-state', $aurora)->assertOk()->assertJsonPath('version', $earlier)->json();
        $state['draft']['notes'] = 'Otra versión anterior al envío';
        $this->postJson($draft.'/edits', ['version' => $earlier, 'draft' => $state['draft']], $aurora + [
            'Idempotency-Key' => (string) Str::uuid(),
        ])->assertOk();
        $this->postJson($draft.'/submissions', ['version' => $earlier], $aurora + ['Idempotency-Key' => $key])
            ->assertConflict()->assertJsonPath('code', 'draft_version_conflict');
        $this->getJson(self::OPERATIONS.$key, $aurora)->assertNotFound();
        $this->assertDatabaseCount('mobile_portal_draft_submit_receipts', 0);
    }

    public function test_canonical_submission_validation_rejects_an_empty_draft_without_a_service_level(): void
    {
        config(['mobile.portal_draft_submit' => true]);
        $aurora = $this->headers('aurora');
        $id = $this->postJson(self::DRAFTS, ['notes' => 'Pendiente de líneas'], $aurora + [
            'Idempotency-Key' => (string) Str::uuid(),
        ])->assertCreated()->json('subjectId');
        $draft = self::DRAFTS.'/'.$id;
        $version = $this->getJson($draft.'/submit-state', $aurora)->assertOk()->json('version');
        $this->postJson($draft.'/submissions', ['version' => $version], $aurora + ['Idempotency-Key' => (string) Str::uuid()])
            ->assertUnprocessable()->assertJsonPath('code', 'validation_failed')
            ->assertJsonFragment(['invalidFields' => ['service_level', 'lines']]);
        $this->assertDatabaseHas('merchandise_requests', ['id' => $id, 'status' => MerchandiseRequest::STATUS_DRAFT]);
        $this->assertDatabaseCount('mobile_portal_draft_submit_receipts', 0);
    }

    public function test_submit_cannot_silently_change_a_saved_pallet_quantity_after_catalog_revalidation(): void
    {
        config(['mobile.portal_draft_submit' => true]);
        $aurora = $this->headers('aurora');
        $client = Client::query()->where('code', 'MOB-AURORA')->sole();
        $warehouse = Warehouse::factory()->for($client)->create(['active' => true]);
        $location = Location::factory()->for($warehouse)->create(['active' => true]);
        $item = Item::factory()->for($client)->create(['active' => true, 'units_per_pallet' => 100]);
        $stock = StockPallet::query()->create([
            'client_id' => $client->id, 'item_id' => $item->id, 'location_id' => $location->id,
            'quantity_units' => 200, 'units_per_pallet' => 100, 'full_pallets' => 2, 'peaks_count' => 0,
            'lot' => 'F3-SUBMIT-DESFASE', 'active' => true,
            'stock_category' => StockPallet::CATEGORY_IN_USE, 'status' => StockPallet::STATUS_AVAILABLE,
        ]);
        $id = $this->postJson(self::DRAFTS, [
            'service_level' => 'standard_24h',
            'lines' => [['item_id' => $item->id, 'line_type' => WmsLineType::PALLET, 'stock_pallet_id' => $stock->id, 'quantity' => 1]],
        ], $aurora + ['Idempotency-Key' => (string) Str::uuid()])->assertCreated()->json('subjectId');
        $draft = self::DRAFTS.'/'.$id;
        $version = $this->getJson($draft.'/submit-state', $aurora)->assertOk()->json('version');
        $stock->update(['units_per_pallet' => 80, 'quantity_units' => 160]);

        $this->postJson($draft.'/submissions', ['version' => $version], $aurora + ['Idempotency-Key' => (string) Str::uuid()])
            ->assertConflict()->assertJsonPath('code', 'draft_contents_changed');
        $this->assertDatabaseHas('merchandise_requests', ['id' => $id, 'status' => MerchandiseRequest::STATUS_DRAFT]);
        $this->assertDatabaseHas('merchandise_request_lines', ['merchandise_request_id' => $id, 'requested_units' => 100]);
        $this->assertDatabaseCount('mobile_portal_draft_submit_receipts', 0);
    }

    private function headers(string $account): array
    {
        $session = app(MobileSessionService::class)->signIn(
            Request::create('https://localhost:18191'), $account.'@mobile-lab.test', 'password',
            ['id' => (string) Str::uuid(), 'platform' => 'web'],
        );

        return ['X-Mobile-Revision' => '1', 'Authorization' => 'Bearer '.$session['accessToken']];
    }
}
