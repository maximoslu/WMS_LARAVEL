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
use App\Services\Mobile\MobileSessionService;
use App\Support\WmsLineType;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Tests\TestCase;

final class MobilePortalDraftTest extends TestCase
{
    use RefreshDatabase;

    private const PASSWORD = 'Fixture-only-mobile-order-930';

    private const PATH = '/api/mobile/v1/portal/order-drafts';

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        $this->withoutMiddleware([MobileAwareCors::class, MobileLabRequest::class]);
        config(['mobile.portal_drafts' => true]);
    }

    public function test_draft_replay_returns_original_receipt_without_external_effects(): void
    {
        Notification::fake();
        Queue::fake();
        $client = Client::factory()->create(['active' => true]);
        $owner = $this->owner($client);
        $this->authenticate($owner);
        $key = (string) Str::uuid();
        $headers = ['Idempotency-Key' => $key];

        $body = ['notes' => 'Borrador sintético', 'camion_propio' => false];
        $first = $this->postJson(self::PATH, $body, $headers)
            ->assertCreated()->assertJsonPath('state', 'completed')->assertJsonPath('key', $key);
        $receipt = $first->json();
        $this->postJson(self::PATH, array_reverse($body, true), $headers)->assertCreated()->assertExactJson($receipt);
        $this->getJson($this->operation($key))->assertOk()->assertExactJson($receipt);
        $this->postJson(self::PATH, ['notes' => 'Contenido diferente'], $headers)
            ->assertConflict()->assertJsonPath('code', 'idempotency_conflict');
        $this->assertDatabaseCount('mobile_portal_draft_receipts', 1);
        $this->assertDatabaseCount('merchandise_requests', 1);
        $this->assertDatabaseHas('merchandise_requests', [
            'id' => $receipt['subjectId'], 'client_id' => $client->id, 'requested_by' => $owner->id,
            'status' => MerchandiseRequest::STATUS_DRAFT,
        ]);
        $this->assertDatabaseCount('stock_reservations', 0);
        Notification::assertNothingSent();
        Queue::assertNothingPushed();
    }

    public function test_draft_receipt_scope_and_lab_flag_are_rechecked(): void
    {
        $client = Client::factory()->create(['active' => true]);
        $outside = Client::factory()->create(['active' => true]);
        $owner = $this->owner($client);
        $this->authenticate($owner);
        $this->getJson('/api/mobile/v1/me')->assertOk()
            ->assertJsonFragment(['key' => 'portal.order-drafts', 'clientIds' => [(string) $client->id]])
            ->assertJsonFragment(['key' => 'portal.drafts.create']);
        $key = (string) Str::uuid();
        $this->postJson(self::PATH, ['notes' => 'Borrador sintético guardado'], ['Idempotency-Key' => $key])->assertCreated();

        foreach ([$this->owner($client), $this->owner($outside)] as $differentOwner) {
            $this->authenticate($differentOwner);
            $this->getJson($this->operation($key))->assertNotFound();
            $this->postJson(self::PATH, ['notes' => 'Otra cuenta'], ['Idempotency-Key' => $key])->assertNotFound();
        }

        $delegate = $this->owner($client);
        $delegate->forceFill(['portal_permissions' => ['sections' => ['orders']]])->save();
        $this->authenticate($delegate);
        $this->getJson('/api/mobile/v1/me')->assertOk()->assertJsonMissing(['key' => 'portal.order-drafts']);
        $this->postJson(self::PATH, ['notes' => 'Delegación'], ['Idempotency-Key' => (string) Str::uuid()])
            ->assertForbidden();

        $this->authenticate($owner);
        config(['mobile.portal_drafts' => false]);
        $this->getJson('/api/mobile/v1/me')->assertOk()->assertJsonMissing(['key' => 'portal.order-drafts']);
        $this->getJson($this->operation($key))->assertNotFound();
        $this->postJson(self::PATH, ['notes' => 'Cohorte deshabilitada'], ['Idempotency-Key' => (string) Str::uuid()])
            ->assertNotFound();
        $this->assertDatabaseCount('merchandise_requests', 1);
    }

    public function test_foreign_catalog_and_submit_fields_do_not_produce_an_order_or_receipt(): void
    {
        $client = Client::factory()->create(['active' => true]);
        $outside = Client::factory()->create(['active' => true]);
        $item = Item::factory()->create(['client_id' => $outside->id, 'active' => true]);
        $this->authenticate($this->owner($client));

        foreach ([
            ['client_id' => $outside->id],
            ['submit_action' => 'submit'],
            ['lines' => [['item_id' => $item->id, 'line_type' => WmsLineType::PALLET, 'quantity' => 1]]],
        ] as $body) {
            $this->postJson(self::PATH, $body, ['Idempotency-Key' => (string) Str::uuid()])->assertUnprocessable();
        }
        $this->assertDatabaseCount('merchandise_requests', 0);
        $this->assertDatabaseCount('mobile_portal_draft_receipts', 0);
    }

    public function test_saved_draft_is_recoverable_without_operation_key_on_the_owners_screen(): void
    {
        $client = Client::factory()->create(['active' => true]);
        $owner = $this->owner($client);
        $other = $this->owner($client);
        $this->authenticate($owner);
        $receipt = $this->postJson(self::PATH, ['notes' => 'Borrador móvil visible tras volver a entrar'], [
            'Idempotency-Key' => (string) Str::uuid(),
        ])->assertCreated()->json();
        $draft = MerchandiseRequest::query()->findOrFail($receipt['subjectId']);
        $this->authenticate($owner);
        $this->getJson(self::PATH)->assertOk()->assertJsonCount(1, 'items')
            ->assertJsonPath('items.0.reference', $draft->referenceCode())->assertJsonMissingPath('items.0.key');
        $this->getJson(self::PATH.'/'.$draft->id)->assertOk()->assertJsonPath('id', (string) $draft->id)
            ->assertJsonPath('lineCount', 0)->assertJsonPath('notes', $draft->notes)->assertJsonMissingPath('key');
        $this->authenticate($other);
        $this->getJson(self::PATH)->assertOk()->assertJsonCount(0, 'items');
        $this->getJson(self::PATH.'/'.$draft->id)->assertNotFound();
        $this->authenticate($owner);
        $draft->update(['status' => MerchandiseRequest::STATUS_PENDING]);
        $this->getJson(self::PATH.'/'.$draft->id)->assertNotFound();
        $this->assertDatabaseCount('stock_reservations', 0);
    }

    public function test_draft_uses_canonical_stock_lines_and_replays_after_catalog_change(): void
    {
        $client = Client::factory()->create(['active' => true]);
        $outside = Client::factory()->create(['active' => true]);
        $stock = $this->stock($client, 'PORTAL-F3-OWN');
        $foreign = $this->stock($outside, 'PORTAL-F3-OTHER');
        $item = $stock->item;
        $this->authenticate($this->owner($client));
        $this->getJson('/api/mobile/v1/me')->assertOk()->assertJsonFragment(['key' => 'portal.drafts.create']);
        $this->getJson('/api/mobile/v1/portal/order-draft-options?query=PORTAL-F3')
            ->assertOk()->assertJsonPath('items.0.sku', $item->sku)
            ->assertJsonPath('items.0.selection.stock_pallet_id', $stock->id)
            ->assertJsonMissing(['sku' => $foreign->item->sku]);
        $headers = ['Idempotency-Key' => (string) Str::uuid()];
        $body = ['lines' => [[
            'item_id' => $item->id, 'stock_pallet_id' => $stock->id,
            'line_type' => WmsLineType::PALLET, 'quantity' => 1,
        ]]];

        $receipt = $this->postJson(self::PATH, $body, $headers)->assertCreated()->json();
        $this->assertDatabaseHas('merchandise_request_lines', [
            'merchandise_request_id' => $receipt['subjectId'], 'item_id' => $item->id, 'requested_units' => 100,
        ]);
        $this->getJson(self::PATH.'/'.$receipt['subjectId'])->assertOk()->assertJsonPath('lineCount', 1)
            ->assertJsonPath('lines.0.sku', $item->sku)->assertJsonStructure(['lines' => [['quantityLabel']]]);
        $this->assertSame(200, $stock->fresh()->quantity_units);
        Item::query()->whereKey($item->id)->update(['active' => false]);
        $this->postJson(self::PATH, $body, $headers)->assertCreated()->assertExactJson($receipt);
        $this->postJson(self::PATH, $body, ['Idempotency-Key' => (string) Str::uuid()])->assertUnprocessable();
        $this->assertDatabaseCount('merchandise_request_lines', 1);
        $this->assertDatabaseCount('stock_reservations', 0);
    }

    private function stock(Client $client, string $sku): StockPallet
    {
        $item = Item::factory()->create(['client_id' => $client->id, 'sku' => $sku, 'active' => true, 'units_per_pallet' => 100]);
        $warehouse = Warehouse::factory()->create(['client_id' => $client->id, 'active' => true]);
        $location = Location::factory()->create(['warehouse_id' => $warehouse->id, 'active' => true]);

        return StockPallet::query()->create([
            'item_id' => $item->id, 'client_id' => $client->id, 'quantity_units' => 200,
            'units_per_pallet' => 100, 'full_pallets' => 2, 'peaks_count' => 0, 'lot' => 'F3-DRAFT',
            'active' => true, 'status' => StockPallet::STATUS_AVAILABLE, 'stock_category' => StockPallet::CATEGORY_IN_USE,
            'location_id' => $location->id,
        ]);
    }

    private function owner(Client $client): User
    {
        return User::factory()->create([
            'client_id' => $client->id, 'role_id' => Role::query()->where('slug', Role::CLIENTE)->sole()->id,
            'active' => true, 'password' => self::PASSWORD,
        ]);
    }

    private function authenticate(User $actor): void
    {
        $session = app(MobileSessionService::class)->signIn(
            Request::create('/api/mobile/v1/auth/sessions', 'POST'), $actor->email, self::PASSWORD,
            ['id' => 'fixture-portal-draft', 'platform' => 'web'],
        );
        $this->withToken($session['accessToken']);
    }

    private function operation(string $key): string
    {
        return '/api/mobile/v1/portal/order-draft-operations/'.$key;
    }
}
