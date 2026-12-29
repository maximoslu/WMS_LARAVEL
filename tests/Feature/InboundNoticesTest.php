<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Booking;
use App\Models\Client;
use App\Models\GoodsReceipt;
use App\Models\GoodsReceiptLine;
use App\Models\InboundNotice;
use App\Models\Item;
use App\Models\Location;
use App\Models\OperationalTaskScope;
use App\Models\Role;
use App\Models\StockPallet;
use App\Models\Supplier;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\GoodsReceipts\InboundNotices;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class InboundNoticesTest extends TestCase
{
    use RefreshDatabase;

    public function test_invalid_external_source_keeps_the_notice_form_and_expected_lines(): void
    {
        [$client, $warehouse, $item, $admin] = $this->scope();
        $form = route('inbound-notices.create', ['client_id' => $client->id]);
        $payload = array_replace($this->payload($client, $warehouse, $item), ['external_source' => 'ORIGEN CON ESPACIOS']);

        $this->actingAs($admin)->from($form)->post(route('inbound-notices.store'), $payload)
            ->assertRedirect($form)
            ->assertSessionHasErrors('external_source');

        $this->get($form)->assertOk()
            ->assertSeeText('El origen externo admite letras, números, puntos, guiones y guiones bajos, sin espacios.')
            ->assertSee('value="ORIGEN CON ESPACIOS"', false)
            ->assertSee('value="'.$item->id.'" selected', false)
            ->assertSee('name="lines[0][expected_units]" value="100"', false);
        $this->assertDatabaseCount('inbound_notices', 0);
    }

    public function test_recorded_partials_do_not_admit_excess_without_scoped_authorization(): void
    {
        [$client, $warehouse, $item, $admin] = $this->scope();
        $operator = $this->actor(Role::ALMACEN, $client, $warehouse);
        $supplier = Supplier::factory()->for($client)->create(['active' => true]);
        $booking = Booking::factory()->for($client)->for($warehouse)->create(['type' => Booking::TYPE_ENTRY]);
        $payload = $this->payload($client, $warehouse, $item) + ['booking_id' => $booking->id, 'supplier_id' => $supplier->id];
        $this->actingAs($admin)->get(route('inbound-notices.create', ['client_id' => $client->id]))->assertOk()->assertSee($item->sku);
        $this->post(route('inbound-notices.store'), $payload)->assertRedirect();
        $notice = InboundNotice::query()->sole();
        $this->post(route('inbound-notices.store'), $payload)->assertRedirect(route('inbound-notices.show', $notice));
        $this->assertDatabaseCount('inbound_notices', 1);
        $this->post(route('inbound-notices.store'), array_replace($payload, ['notes' => 'Contenido distinto']))->assertConflict();

        Storage::fake('local');
        Storage::disk('local')->put('goods-receipts/aviso-albaran.pdf', '%PDF ficticio');
        $first = $this->receipt($client, $warehouse, $item, 60, $supplier, 'PARCIAL-60');
        $first->update(['document_path' => 'goods-receipts/aviso-albaran.pdf', 'document_original_name' => 'albaran.pdf']);
        $second = $this->receipt($client, $warehouse, $item, 45, $supplier, 'PARCIAL-45');
        $link = route('inbound-notices.link', $notice);
        $this->post($link, ['goods_receipt_id' => $first->id])->assertRedirect(route('inbound-notices.show', $notice));
        $this->post($link, ['goods_receipt_id' => $first->id])->assertRedirect(route('inbound-notices.show', $notice));
        $this->get(route('inbound-notices.show', $notice))->assertOk()->assertSee($booking->referenceCode())
            ->assertSee('PARCIAL-60')->assertSee(route('goods-receipts.document', $first));
        $this->get(route('goods-receipts.document', $first))->assertOk()->assertDownload('albaran.pdf');
        $this->assertSame(GoodsReceipt::STATUS_PENDING_REVIEW, $first->fresh()->status);
        $this->assertTotals($notice, 60, 40, 0, 0);
        $this->assertDatabaseCount('inventory_movements', 0);

        $this->actingAs($operator)->patch(route('goods-receipts.confirm', $first))->assertRedirect()->assertSessionHasNoErrors();
        $this->assertTotals($notice, 60, 40, 0, 60);
        $this->actingAs($admin)->post($link, ['goods_receipt_id' => $second->id])->assertRedirect();
        $this->assertTotals($notice, 105, 0, 5, 60);
        $this->get(route('inbound-notices.show', $notice))->assertOk()->assertSee('PARCIAL-45')->assertSee('105')->assertSee('Admitido');

        $confirm = route('goods-receipts.confirm', $second);
        $this->patch($confirm)->assertRedirect()->assertSessionHasErrors('excess_reason');
        $this->actingAs($operator)->patch($confirm, ['excess_reason' => 'Intento del operario'])->assertRedirect()->assertSessionHasErrors('excess_reason');
        $this->assertSame(GoodsReceipt::STATUS_PENDING_REVIEW, $second->fresh()->status);
        $this->assertSame(60, (int) StockPallet::query()->sum('quantity_units'));
        $this->assertDatabaseCount('inventory_movements', 1);

        $this->actingAs($admin)->patch($confirm, ['excess_reason' => 'Proveedor y Administración confirman el exceso.'])
            ->assertRedirect()->assertSessionHasNoErrors();
        $this->patch($confirm, ['excess_reason' => 'Reintento del mismo albarán'])->assertRedirect()->assertSessionHasErrors('goods_receipt');
        $this->assertTotals($notice, 105, 0, 5, 105);
        $this->assertSame(105, (int) StockPallet::query()->sum('quantity_units'));
        $this->assertDatabaseCount('inventory_movements', 2);
        $this->assertSame(2, $notice->history()->where('event', 'inbound_notice_receipt_linked')->count());
        $this->assertSame(1, $notice->history()->where('event', 'inbound_notice_excess_authorized')->count());

        $booking->update(['status' => Booking::STATUS_CANCELLED]);
        $this->post(route('inbound-notices.store'), $payload)->assertRedirect(route('inbound-notices.show', $notice));
        $this->assertDatabaseCount('inbound_notices', 1);
    }

    public function test_notice_and_receipt_permissions_keep_clients_and_warehouses_separate(): void
    {
        [$client, $warehouse, $item, $admin] = $this->scope();
        [$foreign, $foreignWarehouse, $foreignItem, $foreignAdmin] = $this->scope();
        $outside = Warehouse::factory()->for($client)->create(['code' => 'AVISO-OTRA']);
        $otherAdmin = $this->actor(Role::ADMINISTRACION, $client, $outside);
        $operator = $this->actor(Role::ALMACEN, $client, $warehouse);
        $portal = User::factory()->for($client)->create(['role_id' => Role::query()->where('slug', Role::CLIENTE)->valueOrFail('id')]);

        $service = app(InboundNotices::class);
        $notice = $service->create($admin, $this->payload($client, $warehouse, $item));
        $another = $service->create($admin, array_replace($this->payload($client, $warehouse, $item), ['external_id' => 'OTRO-AVISO']));
        $foreignNotice = $service->create($foreignAdmin, $this->payload($foreign, $foreignWarehouse, $foreignItem));
        $sameClientOtherWarehouse = $service->create($otherAdmin, array_replace($this->payload($client, $outside, $item), ['external_id' => 'OTRA-NAVE']));
        $this->actingAs($admin)->get(route('inbound-notices.index'))->assertOk()
            ->assertSee($notice->referenceCode())->assertSee($another->referenceCode())
            ->assertDontSee($foreignNotice->referenceCode())->assertDontSee($sameClientOtherWarehouse->referenceCode());
        $this->get(route('inbound-notices.show', $foreignNotice))->assertNotFound();
        $this->get(route('inbound-notices.show', $sameClientOtherWarehouse))->assertNotFound();
        $this->put(route('inbound-notices.update', $sameClientOtherWarehouse), [])->assertNotFound();

        $otherCompanyReceipt = $this->receipt($foreign, $foreignWarehouse, $foreignItem, 40);
        $wrongWarehouse = $this->receipt($client, $outside, $item, 40);
        $receipt = $this->receipt($client, $warehouse, $item, 40, number: 'SOLO-AMBITO');
        $this->post(route('inbound-notices.link', $notice), ['goods_receipt_id' => $otherCompanyReceipt->id])->assertNotFound();
        $this->post(route('inbound-notices.link', $notice), ['goods_receipt_id' => $wrongWarehouse->id])->assertSessionHasErrors('goods_receipt');
        $this->post(route('inbound-notices.link', $notice), ['goods_receipt_id' => $receipt->id])->assertRedirect()->assertSessionHasNoErrors();
        $this->post(route('inbound-notices.link', $another), ['goods_receipt_id' => $receipt->id])->assertConflict();
        $this->actingAs($otherAdmin)->get(route('goods-receipts.show', $receipt))->assertNotFound();
        $this->get(route('labels.goods-receipt', $receipt))->assertNotFound();
        $this->patch(route('goods-receipts.confirm', $receipt))->assertNotFound();
        $this->get(route('goods-receipts.index'))->assertOk()->assertDontSee('SOLO-AMBITO');
        $this->actingAs($operator)->get(route('inbound-notices.show', $notice))->assertForbidden();
        $this->actingAs($portal)->get(route('inbound-notices.index'))->assertForbidden();
        $this->assertSame($notice->id, $service->findFor($operator, $client->id, $warehouse->id, $notice->id)->id);
        $this->assertTotals($notice, 40, 60, 0, 0);
        $this->assertTotals($another, 0, 100, 0, 0);
        $this->assertDatabaseCount('inventory_movements', 0);
    }

    public function test_amendment_audit_and_legacy_receipt_flow_remain_available(): void
    {
        [$client, $warehouse, $item, $admin] = $this->scope();
        $service = app(InboundNotices::class);
        $notice = $service->create($admin, $this->payload($client, $warehouse, $item));
        $modify = ['lines' => [['item_id' => $item->id, 'expected_units' => 130]], 'notes' => 'Aviso actualizado'];
        $this->actingAs($admin)->put(route('inbound-notices.update', $notice), $modify)->assertRedirect();
        $this->assertTotals($notice, 0, 130, 0, 0);
        $event = AuditLog::query()->where('event', 'inbound_notice_updated')->sole();
        $this->assertSame(100, $event->old_values['lines'][0]['expected_units']);
        $this->assertSame(130, $event->new_values['lines'][0]['expected_units']);

        $historical = $this->receipt($client, $warehouse, $item, 15, number: 'HISTORICA-SIN-AVISO');
        $this->patch(route('goods-receipts.confirm', $historical))->assertRedirect()->assertSessionHasNoErrors();
        $this->assertNull($historical->fresh()->inbound_notice_id);
        $this->get(route('goods-receipts.show', $historical))->assertOk()->assertSee('HISTORICA-SIN-AVISO');
        $this->assertSame(15, (int) StockPallet::query()->sum('quantity_units'));
        $this->assertTotals($notice, 0, 130, 0, 0);
    }

    private function scope(): array
    {
        $this->seed(RoleSeeder::class);
        $this->withoutVite();
        $client = Client::factory()->create(['active' => true]);
        $warehouse = Warehouse::factory()->for($client)->create(['active' => true]);
        $item = Item::factory()->for($client)->create(['units_per_pallet' => 100]);

        return [$client, $warehouse, $item, $this->actor(Role::ADMINISTRACION, $client, $warehouse)];
    }

    private function actor(string $role, Client $client, Warehouse $warehouse): User
    {
        $actor = User::factory()->create(['role_id' => Role::query()->where('slug', $role)->valueOrFail('id')]);
        OperationalTaskScope::query()->create([
            'client_id' => $client->id, 'warehouse_id' => $warehouse->id, 'user_id' => $actor->id, 'enabled' => true,
        ]);

        return $actor;
    }

    private function payload(Client $client, Warehouse $warehouse, Item $item): array
    {
        return [
            'client_id' => $client->id, 'warehouse_id' => $warehouse->id, 'external_source' => 'asns',
            'external_id' => '00-AVISO', 'lines' => [['item_id' => $item->id, 'expected_units' => 100]],
        ];
    }

    private function receipt(Client $client, Warehouse $warehouse, Item $item, int $quantity, ?Supplier $supplier = null, ?string $number = null): GoodsReceipt
    {
        $receipt = GoodsReceipt::factory()->for($client)->create(['supplier_id' => $supplier?->id, 'receipt_number' => $number]);
        $location = Location::factory()->for($warehouse)->create();
        GoodsReceiptLine::factory()->for($receipt)->for($item)->for($location)->create([
            'sku' => $item->sku, 'description' => $item->description, 'quantity_units' => $quantity,
            'units_per_pallet' => 100, 'pallet_count' => 0, 'pico_units' => $quantity, 'lot' => 'LOTE-LAB',
        ]);

        return $receipt;
    }

    private function assertTotals(InboundNotice $notice, int $received, int $pending, int $excess, int $admitted): void
    {
        $line = app(InboundNotices::class)->summary($notice)->sole();
        $this->assertSame([$received, $pending, $excess, $admitted], [
            $line['received_units'], $line['pending_units'], $line['excess_units'], $line['admitted_units'],
        ]);
    }
}
