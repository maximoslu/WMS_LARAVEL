<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\Client;
use App\Models\GoodsDispatch;
use App\Models\GoodsReceipt;
use App\Models\InboundNotice;
use App\Models\InventoryMovement;
use App\Models\Item;
use App\Models\MerchandiseRequest;
use App\Models\Role;
use App\Models\StockPallet;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Inventory\InventoryMovementService;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

final class ClientPortalTest extends TestCase
{
    use RefreshDatabase;

    public function test_two_clients_see_their_own_orders_stock_arrivals_incidents_movements_and_documents(): void
    {
        $this->withoutVite();
        $this->seed(RoleSeeder::class);
        Storage::fake('local');
        $this->travelTo(Carbon::parse('2026-12-17 10:00:00', 'Europe/Madrid'));

        $first = $this->company('ATLAS', 160, true);
        $second = $this->company('LITORAL', 580, false);
        foreach ([$first, $second] as $index => $own) {
            $other = [$second, $first][$index];
            $response = $this->actingAs($own['user'])->get(route('dashboard', ['client_id' => $other['user']->client_id]))
                ->assertOk()->assertViewIs('client.portal.index')
                ->assertSee($own['name'])->assertDontSee($other['name'])
                ->assertSee($own['order']->referenceCode())->assertDontSee($other['order']->referenceCode())
                ->assertSee($own['booking']->referenceCode())->assertDontSee($other['booking']->referenceCode())
                ->assertSee('Parte comunicable '.$own['name'])->assertDontSee('Parte comunicable '.$other['name'])
                ->assertDontSee('Nota interna sin documento')
                ->assertSee($own['sku'])->assertDontSee($other['sku']);
            $portal = $response->viewData('portal');
            $this->assertSame([$index === 0 ? 8.0 : null, 1, 1, 1], [
                $portal['storedPallets'], $portal['orderCount'], $portal['arrivalCount'], $portal['incidentCount'],
            ]);
            $this->assertSame([$own['sku']], $portal['movements']->pluck('sku')->all());

            $this->get(route('stock.index', ['client_id' => $other['user']->client_id]))
                ->assertOk()->assertSee($own['sku'])->assertDontSee($other['sku']);
            $this->get(route('merchandise-requests.show', $own['order']))->assertOk();
            $this->get(route('merchandise-requests.show', $other['order']))->assertForbidden();
            $this->get(route('bookings.show', $other['booking']))->assertForbidden();
            $this->get(route('client-goods-receipts.download', $own['receipt']))->assertOk();
            $this->get(route('client-goods-receipts.download', $other['receipt']))->assertForbidden();
            $this->get(route('client-goods-receipts.index', ['search' => $other['sku']]))
                ->assertOk()->assertDontSee($other['receipt']->receipt_number);
        }
    }

    public function test_recent_dispatches_follow_sent_orders_and_preserve_holder_only_access(): void
    {
        $this->withoutVite();
        $this->seed(RoleSeeder::class);
        $client = Client::factory()->create();
        $other = Client::factory()->create();
        $holder = $this->clientUser($client);
        $order = MerchandiseRequest::factory()->for($client)->create(['status' => MerchandiseRequest::STATUS_SENT]);
        $foreignOrder = MerchandiseRequest::factory()->for($other)->create(['status' => MerchandiseRequest::STATUS_SENT]);

        $dispatches = GoodsDispatch::factory()->count(4)->for($client)->for($order)
            ->state(['status' => GoodsDispatch::STATUS_SENT])->sequence(
                ['sent_at' => '2026-12-10 10:00:00'],
                ['sent_at' => '2026-12-11 10:00:00'],
                ['sent_at' => '2026-12-12 10:00:00'],
                ['sent_at' => '2026-12-13 10:00:00', 'status' => GoodsDispatch::STATUS_COMPLETED],
            )->create();
        $draft = GoodsDispatch::factory()->for($client)->for($order)->create();
        $foreign = GoodsDispatch::factory()->for($other)->for($foreignOrder)->create([
            'status' => GoodsDispatch::STATUS_SENT, 'sent_at' => '2026-12-14 10:00:00',
        ]);
        $mislinked = GoodsDispatch::factory()->for($client)->for($foreignOrder)->create([
            'status' => GoodsDispatch::STATUS_SENT, 'sent_at' => '2026-12-15 10:00:00',
        ]);

        $ownDocumentList = route('client-goods-receipts.index', ['search' => $dispatches->last()->dispatchNumber()]);
        $foreignDocumentList = route('client-goods-receipts.index', ['search' => $foreign->dispatchNumber()]);
        $this->actingAs($holder)->get(route('dashboard', ['client_id' => $other->id]))
            ->assertOk()
            ->assertSee('Seguimiento de pedidos')
            ->assertSeeInOrder($dispatches->slice(1)->reverse()->map->dispatchNumber()->values()->all())
            ->assertSee(route('merchandise-requests.show', $order))
            ->assertSee($ownDocumentList)
            ->assertDontSee($foreignDocumentList)
            ->assertDontSee($dispatches->first()->dispatchNumber())
            ->assertDontSee($draft->dispatchNumber())
            ->assertDontSee($foreign->dispatchNumber())
            ->assertDontSee($mislinked->dispatchNumber());

        $this->get($ownDocumentList)->assertOk()
            ->assertSee(route('client-goods-receipts.dispatches.download', $dispatches->last()))
            ->assertDontSee(route('client-goods-receipts.dispatches.download', $dispatches->first()));
        $this->actingAs($this->clientUser($other))->get(route('dashboard'))
            ->assertOk()->assertSee($foreign->dispatchNumber())->assertDontSee($dispatches->last()->dispatchNumber())
            ->assertSee($foreignDocumentList)->assertDontSee($ownDocumentList);
        $this->get(route('merchandise-requests.show', $order))->assertForbidden();
        $this->get($ownDocumentList)->assertOk()
            ->assertDontSee(route('client-goods-receipts.dispatches.download', $dispatches->last()));

        $delegate = $this->clientUser($client);
        $delegate->update(['portal_permissions' => ['returns']]);
        $this->actingAs($delegate)->get(route('dashboard'))->assertRedirect(route('client-portal.delegate'));
        $this->get(route('client-portal.delegate'))->assertOk()
            ->assertDontSee('Seguimiento de pedidos')->assertDontSee($dispatches->last()->dispatchNumber())
            ->assertDontSee($ownDocumentList);
        $this->get($ownDocumentList)->assertForbidden();
        $this->get(route('merchandise-requests.show', $order))->assertForbidden();
        $this->get(route('client-goods-receipts.dispatches.download', $dispatches->last()))->assertForbidden();
    }

    public function test_recipient_operations_and_order_prefill_are_scoped_and_preserve_saved_addresses(): void
    {
        config(['wms.client_portal_self_service_enabled' => true]);
        $this->withoutVite();
        $this->seed(RoleSeeder::class);
        $client = Client::factory()->create();
        $other = Client::factory()->create();
        $user = $this->clientUser($client);
        Item::factory()->for($client)->create();
        $foreign = $other->deliveryRecipients()->create(['name' => 'Destino ajeno', 'address' => 'Calle del otro cliente']);

        $this->actingAs($user)->post(route('client-portal.recipients.store'), [
            'client_id' => $other->id,
            'name' => 'Almacén este',
            'address' => "Calle de la Luna 7\n28080 Madrid",
        ])->assertRedirect(route('client-portal.recipients.index'));
        $recipient = $client->deliveryRecipients()->sole();

        $this->get(route('client-portal.recipients.index', ['client_id' => $other->id]))
            ->assertOk()->assertSee($recipient->name)->assertDontSee($foreign->name);
        $this->get(route('client-portal.recipients.edit', $foreign))->assertNotFound();
        $this->put(route('client-portal.recipients.update', $foreign), ['name' => 'Cambio', 'address' => 'Otra'])
            ->assertNotFound();
        $this->delete(route('client-portal.recipients.destroy', $foreign))->assertNotFound();
        $this->get(route('merchandise-requests.create', ['recipient' => $foreign->id]))->assertNotFound();

        $this->get(route('client-portal.recipients.edit', $recipient))->assertOk()->assertSee($recipient->name);
        $this->put(route('client-portal.recipients.update', $recipient), [
            'name' => 'Almacén oeste',
            'address' => $recipient->address,
        ])->assertRedirect(route('client-portal.recipients.index'));
        $address = $recipient->refresh()->deliveryAddress();
        $this->get(route('merchandise-requests.create', ['recipient' => $recipient->id]))
            ->assertOk()->assertSee($address);
        $this->post(route('merchandise-requests.store'), [
            'submit_action' => 'draft',
            'delivery_address_override' => '1',
            'delivery_address_text' => $address,
        ])->assertRedirect();
        $this->delete(route('client-portal.recipients.destroy', $recipient))
            ->assertRedirect(route('client-portal.recipients.index'));
        $this->assertModelMissing($recipient);
        $this->assertModelExists($foreign);
        $this->assertDatabaseHas('merchandise_requests', [
            'client_id' => $client->id,
            'status' => MerchandiseRequest::STATUS_DRAFT,
            'delivery_address_text' => $address,
        ]);
    }

    public function test_inbound_list_does_not_expose_notes_or_other_clients_and_requires_an_assigned_client_role(): void
    {
        config(['wms.client_portal_self_service_enabled' => true]);
        $this->withoutVite();
        $this->seed(RoleSeeder::class);
        $client = Client::factory()->create();
        $other = Client::factory()->create();
        $user = $this->clientUser($client);
        $warehouse = Warehouse::factory()->create();
        $own = InboundNotice::query()->create([
            'client_id' => $client->id, 'warehouse_id' => $warehouse->id, 'created_by' => $user->id,
            'expected_on' => '2026-12-18', 'notes' => 'Nota interna no visible',
        ]);
        $foreign = InboundNotice::query()->create([
            'client_id' => $other->id, 'warehouse_id' => $warehouse->id, 'created_by' => $user->id,
        ]);
        $own->lines()->create(['item_id' => Item::factory()->for($client)->create()->id, 'expected_units' => 741]);
        GoodsReceipt::factory()->for($client)->create(['inbound_notice_id' => $own->id, 'status' => GoodsReceipt::STATUS_PENDING_REVIEW]);

        $url = route('client-portal.inbound.index', ['client_id' => $other->id]);
        $this->get($url)->assertRedirect(route('login'));
        $this->actingAs($user)->get($url)->assertOk()
            ->assertSee($own->referenceCode())->assertSee('741 unidades previstas')->assertSee('1 llegada registrada')
            ->assertDontSee($foreign->referenceCode())->assertDontSee('Nota interna no visible')
            ->assertSee(route('bookings.create'));
        $this->get(route('bookings.create'))->assertOk();
        $this->get(route('inbound-notices.index'))->assertForbidden();
        $this->actingAs($this->clientUser($other))->get($url)->assertOk()
            ->assertSee($foreign->referenceCode())->assertDontSee($own->referenceCode());

        $staff = User::factory()->withRole(Role::whereSlug(Role::ADMINISTRACION)->firstOrFail())->create();
        $this->actingAs($staff)->get($url)->assertForbidden();
        $this->actingAs($this->clientUser(null))->get($url)->assertForbidden();
        $this->actingAs($this->clientUser(Client::factory()->inactive()->create()))
            ->get(route('client-portal.recipients.index'))->assertForbidden();
        $user->update(['active' => false]);
        $this->actingAs($user)->get($url)->assertForbidden();
        $this->get(route('dashboard'))->assertOk()->assertViewHas('portal', []);
    }

    private function company(string $name, int $units, bool $showStock): array
    {
        $client = Client::factory()->create(['name' => $name.' LAB', 'show_stock_total_to_client' => $showStock]);
        $user = $this->clientUser($client);
        $sku = 'SKU-'.$name;
        $item = Item::factory()->for($client)->create(['sku' => $sku, 'units_per_pallet' => 20]);
        $pallet = StockPallet::factory()->for($client)->for($item)->create([
            'quantity_units' => $units, 'units_per_pallet' => 20, 'full_pallets' => intdiv($units, 20),
            'warehouse_pallets' => intdiv($units, 20), 'peaks_count' => 0, 'peak_1' => 0,
        ]);
        $ledger = app(InventoryMovementService::class);
        $ledger->record([], $ledger->snapshot($pallet), InventoryMovement::RECEIPT, 'u08-'.$name, (string) Str::uuid());
        $order = MerchandiseRequest::factory()->for($client)->create(['requested_by' => $user->id]);
        MerchandiseRequest::factory()->for($client)->create(['status' => MerchandiseRequest::STATUS_COMPLETED]);
        $booking = Booking::factory()->for($client)->create([
            'status' => Booking::STATUS_APPROVED, 'type' => Booking::TYPE_ENTRY, 'scheduled_date' => '2026-12-18',
        ]);
        Booking::factory()->for($client)->create([
            'status' => Booking::STATUS_REQUESTED, 'type' => Booking::TYPE_ENTRY, 'scheduled_date' => '2026-12-18',
        ]);
        $path = 'u08/'.$name.'.pdf';
        Storage::disk('local')->put($path, '%PDF-1.4 fixture');
        $receipt = GoodsReceipt::factory()->for($client)->create([
            'receipt_number' => 'ALB-'.$name,
            'has_incident' => true, 'incident_notes' => 'Parte comunicable '.$name,
            'document_path' => $path, 'document_original_name' => $name.'.pdf',
        ]);
        GoodsReceipt::factory()->for($client)->create(['has_incident' => true, 'incident_notes' => 'Nota interna sin documento']);

        return compact('name', 'user', 'sku', 'order', 'booking', 'receipt');
    }

    private function clientUser(?Client $client): User
    {
        return User::factory()->withRole(Role::whereSlug(Role::CLIENTE)->firstOrFail())
            ->create(['client_id' => $client?->id]);
    }
}
