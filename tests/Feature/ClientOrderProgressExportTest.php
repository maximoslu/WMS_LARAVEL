<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\GoodsDispatch;
use App\Models\GoodsDispatchLine;
use App\Models\Item;
use App\Models\MerchandiseRequest;
use App\Models\MerchandiseRequestLine;
use App\Models\Role;
use App\Models\StockPallet;
use App\Models\User;
use App\Services\Stock\StockReservations;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ClientOrderProgressExportTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_holder_exports_open_and_closed_remainders_with_the_order_view_and_own_documents(): void
    {
        $this->withoutVite();
        $this->seed(RoleSeeder::class);
        $role = Role::query()->where('slug', Role::CLIENTE)->sole();
        $client = Client::factory()->create(['stock_reservations_enabled_at' => now()]);
        $other = Client::factory()->create();
        $holder = User::factory()->for($client)->for($role)->create();
        $otherHolder = User::factory()->for($other)->for($role)->create();
        $delegate = User::factory()->for($client)->for($role)->create(['portal_permissions' => ['reports']]);
        $item = Item::factory()->for($client)->create(['sku' => 'G1-ENVIO']);
        $order = MerchandiseRequest::factory()->for($client)->create([
            'status' => MerchandiseRequest::STATUS_PARTIALLY_FULFILLED,
            'delivery_reference' => 'REFERENCIA G1 FICTICIA',
        ]);
        $ownDraft = MerchandiseRequest::factory()->for($client)->create([
            'status' => MerchandiseRequest::STATUS_DRAFT, 'delivery_reference' => $order->delivery_reference,
        ]);
        $foreign = MerchandiseRequest::factory()->for($other)->create([
            'status' => MerchandiseRequest::STATUS_PARTIALLY_FULFILLED, 'delivery_reference' => $order->delivery_reference,
        ]);
        $foreignDispatch = GoodsDispatch::factory()->for($other)->for($foreign)->create(['status' => GoodsDispatch::STATUS_SENT]);
        $line = $order->lines()->create([
            'item_id' => $item->id, 'line_type' => 'unit', 'lot' => 'G1-LOTE', 'units_per_pallet' => 0,
            'requested_pallets' => 0, 'requested_units' => 10,
        ]);
        $batch = StockPallet::factory()->for($item)->create([
            'lot' => 'G1-LOTE', 'quantity_units' => 3, 'units_per_pallet' => 0, 'peak_1' => 0,
        ]);
        $holds = app(StockReservations::class);
        $hold = $holds->revise($order, $line->id, $batch->id, 3, 'g1-seguimiento', $order->requestedBy);
        $first = $this->dispatch($order, $line, 'G1-SAL-1', 7, GoodsDispatch::STATUS_SENT);
        $second = $this->dispatch($order, $line, 'G1-SAL-2', 2, GoodsDispatch::STATUS_PREPARING);
        $wronglyLinked = $this->dispatch($order, $line, 'G1-SAL-AJENA', 99, GoodsDispatch::STATUS_SENT, $other);
        $manual = GoodsDispatch::factory()->for($client)->create([
            'dispatch_number' => 'G1-SAL-MANUAL', 'status' => GoodsDispatch::STATUS_SENT, 'sent_at' => now(),
        ]);
        GoodsDispatchLine::factory()->for($manual, 'dispatch')->create([
            'item_id' => $item->id, 'line_type' => 'unit', 'units_per_pallet' => 0, 'pallets' => 0,
            'loaded_pallets' => 0, 'loaded_partial_units' => 1, 'confirmed_at' => now(),
        ]);

        $filters = ['search' => $order->delivery_reference, 'status' => $order->status, 'client_id' => $other->id];
        $firstPdf = route('client-goods-receipts.dispatches.download', $first);
        $secondPdf = route('client-goods-receipts.dispatches.download', $second);
        $view = $this->actingAs($holder)->get(route('merchandise-requests.index', $filters))->assertOk()
            ->assertSee($order->delivery_reference)->assertSee('7 uds. expedidas · 3 pendientes')
            ->assertSee(route('merchandise-requests.show', $order).'#order-shipments-title')
            ->assertDontSee($foreign->referenceCode())->assertDontSee($ownDraft->referenceCode());
        $this->assertSame([$order->id], $view->viewData('requests')->pluck('id')->all());
        $csvUrl = route('merchandise-requests.index', ['export' => 'csv'] + $filters);
        $csv = $this->get($csvUrl)->assertOk()->assertDownload('pedidos-filtrados.csv')->streamedContent();
        $rows = $this->csvRows($csv);
        $this->assertCount(2, $rows);
        $this->assertSame(['Pendientes (uds.)', 'Sin servir al cierre (uds.)', 'Viajes expedidos', 'Viajes entregados'], array_slice($rows[0], -4));
        $this->assertSame($order->referenceCode(), $rows[1][0]);
        $this->assertSame(['10', '10', '3', '2', '7', '3', '0', '1', '0'], array_slice($rows[1], 4));
        $draftUrl = route('merchandise-requests.index', ['export' => 'csv', 'status' => 'draft', 'search' => $order->delivery_reference]);
        $draft = $this->csvRows($this->get($draftUrl)->assertOk()->streamedContent());
        $this->assertSame($ownDraft->referenceCode(), $draft[1][0]);
        $this->assertSame(array_fill(0, 8, ''), array_slice($draft[1], 5));

        $detail = route('merchandise-requests.show', $order);
        $this->get($detail)->assertOk()->assertSee($firstPdf)->assertDontSee($secondPdf)
            ->assertDontSee($wronglyLinked->dispatchNumber())->assertDontSee('G1-NOTA-INTERNA');
        $this->assertStringStartsWith('%PDF', $this->get($firstPdf)->assertOk()->getContent());
        $this->get($secondPdf)->assertForbidden();
        $this->get(route('client-goods-receipts.dispatches.download', $foreignDispatch))->assertForbidden();
        $manualPdf = route('client-goods-receipts.dispatches.download', $manual);
        $this->get(route('client-goods-receipts.index', ['search' => $manual->dispatchNumber()]))
            ->assertOk()->assertSee($manualPdf);
        $this->assertStringStartsWith('%PDF', $this->get($manualPdf)->assertOk()->getContent());

        $second->update(['status' => GoodsDispatch::STATUS_SENT, 'sent_at' => now()]);
        $holds->revise($order, $line->id, $batch->id, 0, 'g1-seguimiento-cierre', $order->requestedBy,
            reservationId: $hold->id, reason: 'Cierre ficticio de la reserva');
        $order->update(['status' => MerchandiseRequest::STATUS_COMPLETED, 'remainder_closed_at' => now()]);
        $this->get($detail)->assertOk()->assertSee($firstPdf)->assertSee($secondPdf)->assertSee('Sin servir al cierre');
        $this->assertStringStartsWith('%PDF', $this->get($secondPdf)->assertOk()->getContent());
        $this->assertSame(7, $first->fresh()->lines()->sole()->loadedUnitsTotal());
        $closedUrl = route('merchandise-requests.index', ['export' => 'csv', 'status' => 'completed', 'search' => $order->delivery_reference]);
        $closed = $this->csvRows($this->get($closedUrl)->assertOk()->streamedContent());
        $this->assertSame(['10', '10', '0', '', '9', '0', '1', '2', '0'], array_slice($closed[1], 4));

        $otherCsv = $this->actingAs($otherHolder)->get($csvUrl)->assertOk()->streamedContent();
        $this->assertStringContainsString($foreign->referenceCode(), $otherCsv);
        $this->assertStringNotContainsString($order->referenceCode(), $otherCsv);
        $this->get($detail)->assertForbidden();
        $this->get($firstPdf)->assertForbidden();
        $this->get($manualPdf)->assertForbidden();
        $wronglyLinkedPdf = route('client-goods-receipts.dispatches.download', $wronglyLinked);
        $this->get(route('client-goods-receipts.index', ['search' => $wronglyLinked->dispatchNumber()]))
            ->assertOk()->assertDontSee($wronglyLinkedPdf);
        $this->get($wronglyLinkedPdf)->assertForbidden();
        $this->actingAs($delegate)->get($csvUrl)->assertForbidden();
        $this->get($detail)->assertForbidden();
        $this->get($firstPdf)->assertForbidden();
    }

    private function dispatch(MerchandiseRequest $order, MerchandiseRequestLine $line, string $reference, int $units, string $status, ?Client $client = null): GoodsDispatch
    {
        $dispatch = GoodsDispatch::factory()->for($client ?? $order->client)->for($order)->create([
            'dispatch_number' => $reference, 'status' => $status, 'sent_at' => $status === GoodsDispatch::STATUS_SENT ? now() : null,
        ]);
        GoodsDispatchLine::factory()->for($dispatch, 'dispatch')->create([
            'item_id' => $line->item_id, 'source_request_line_id' => $line->id, 'lot' => 'G1-LOTE',
            'line_type' => 'unit', 'units_per_pallet' => 0, 'pallets' => 0, 'loaded_pallets' => 0,
            'loaded_partial_units' => $units, 'confirmed_at' => now(), 'loading_notes' => 'G1-NOTA-INTERNA',
        ]);

        return $dispatch;
    }

    private function csvRows(string $csv): array
    {
        return array_map(fn (string $line): array => str_getcsv($line, ';', '"', ''), preg_split('/\R/u', trim($csv)));
    }
}
