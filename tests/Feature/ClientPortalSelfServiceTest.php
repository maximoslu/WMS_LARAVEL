<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\Client;
use App\Models\GoodsReceipt;
use App\Models\GoodsReceiptLine;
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
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Reader\XLSX\Reader;
use OpenSpout\Writer\XLSX\Writer;
use Tests\TestCase;
use ZipArchive;

final class ClientPortalSelfServiceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['wms.client_portal_self_service_enabled' => true]);
    }

    public function test_excel_preview_confirms_atomically_and_repeated_upload_is_detected_per_client(): void
    {
        $this->withoutVite();
        $this->seed(RoleSeeder::class);
        $atlas = $this->client();
        $litoral = $this->client();
        $this->stock($atlas, 'CAJA-A');
        $this->stock($litoral, 'CAJA-A');

        $rows = [['REF-007', 'CAJA-A', 'PALÉ', 2], ['REF-008', 'CAJA-A', 'PALÉ', 1]];
        $this->actingAs($atlas)->get(route('client-portal.orders.template'))->assertOk()->assertDownload('plantilla-pedidos-maximo.xlsx');
        $preview = $this->upload($rows)->assertOk()->assertSee('Previsualización')->assertSee('2 borrador(es)');
        $this->assertDatabaseCount('merchandise_requests', 0);
        $token = $preview->viewData('token');

        $this->actingAs($litoral)->post(route('client-portal.orders.confirm'), ['token' => $token])->assertConflict();
        $this->actingAs($atlas)->post(route('client-portal.orders.confirm'), ['token' => $token])->assertOk()->assertSee('Borradores creados');
        $this->post(route('client-portal.orders.confirm'), ['token' => $token])->assertConflict();
        $this->assertDatabaseCount('merchandise_requests', 2);
        $order = MerchandiseRequest::where('portal_reference', 'REF-007')->sole();
        $this->assertSame(MerchandiseRequest::STATUS_DRAFT, $order->status);
        $this->assertSame(2, (int) $order->lines()->sole()->requested_pallets);
        $this->upload($rows)->assertOk()->assertSee('Ya existe una importación')->assertDontSee('Confirmar 2 borrador(es)');

        $preview = $this->actingAs($litoral)->upload($rows)->assertOk()->assertSee('Confirmar 2 borrador(es)');
        $this->post(route('client-portal.orders.confirm'), ['token' => $preview->viewData('token')])->assertOk();
        $this->assertDatabaseCount('merchandise_requests', 4);
    }

    public function test_excel_shows_physical_row_numbers_rejects_foreign_stock_and_rechecks_after_preview(): void
    {
        $this->withoutVite();
        $this->seed(RoleSeeder::class);
        $atlas = $this->client();
        $litoral = $this->client();
        $stock = $this->stock($atlas, 'PROPIO');
        $this->stock($litoral, 'AJENO');

        $result = $this->actingAs($atlas)->upload([
            ['X1', 'PROPIO', 'PALÉ', 1], [], ['X1', 'PROPIO', 'PALÉ', 1], ['X2', 'AJENO', 'PALÉ', 0],
        ])->assertOk()->assertSee('Fila duplicada')->assertSee('SKU no disponible');
        $this->assertSame([4, 5], array_keys($result->viewData('preview')['errors']));
        $this->assertDatabaseCount('merchandise_requests', 0);

        $preview = $this->upload([['X1', 'PROPIO', 'PALÉ', 1]])->assertOk();
        $stock->update(['active' => false]);
        $this->post(route('client-portal.orders.confirm'), ['token' => $preview->viewData('token')])
            ->assertOk()->assertSee('no tiene stock disponible')->assertDontSee('Borradores creados');
        $this->assertDatabaseCount('merchandise_requests', 0);
    }

    public function test_inbound_lines_follow_the_own_approved_booking_and_replay_without_receiving_stock(): void
    {
        $this->withoutVite();
        $this->seed(RoleSeeder::class);
        $atlas = $this->client();
        $litoral = $this->client();
        $sku = $this->stock($atlas, 'TRANSPORTE')->item;
        $foreign = $this->stock($litoral, 'OCULTO')->item;
        $warehouse = Warehouse::factory()->for($atlas->client)->create();
        $booking = Booking::factory()->for($atlas->client)->for($warehouse)->create([
            'status' => Booking::STATUS_APPROVED, 'type' => Booking::TYPE_ENTRY, 'scheduled_date' => now()->addDay()->toDateString(),
        ]);
        $request = ['booking_id' => $booking->id, 'lines' => [['item_id' => $sku->id, 'expected_units' => 72]]];

        $this->actingAs($litoral)->get(route('client-portal.inbound.create'))->assertOk()->assertDontSee($booking->referenceCode());
        $this->post(route('client-portal.inbound.store'), [
            'booking_id' => $booking->id, 'lines' => [['item_id' => $foreign->id, 'expected_units' => 7]],
        ])->assertNotFound();
        $this->actingAs($atlas)->get(route('client-portal.inbound.create'))->assertOk()
            ->assertSee($booking->referenceCode())->assertSee($sku->sku)->assertDontSee($foreign->sku);
        $this->post(route('client-portal.inbound.store'), [
            'booking_id' => $booking->id, 'lines' => [['item_id' => $foreign->id, 'expected_units' => 7]],
        ])->assertSessionHasErrors('lines.0.item_id');
        $this->post(route('client-portal.inbound.store'), $request)->assertRedirect();
        $this->post(route('client-portal.inbound.store'), $request)->assertRedirect();
        $notice = InboundNotice::query()->sole();
        $this->assertSame($atlas->client_id, $notice->client_id);
        $this->assertSame(72, $notice->lines()->sole()->expected_units);
        $this->post(route('client-portal.inbound.store'), [
            'booking_id' => $booking->id, 'lines' => [['item_id' => $sku->id, 'expected_units' => 73]],
        ])->assertConflict();
        $this->get(route('client-portal.inbound.index'))->assertOk()->assertSee($notice->referenceCode())->assertSee('72 ud.');
        $this->actingAs($litoral)->get(route('client-portal.inbound.index'))->assertOk()->assertDontSee($notice->referenceCode());
        $this->assertDatabaseCount('goods_receipts', 0);
        $this->assertDatabaseCount('inventory_movements', 0);

        Storage::fake('local');
        Storage::disk('local')->put('goods-receipts/aviso-propio.pdf', "%PDF-1.4\nAlbarán ficticio");
        $own = GoodsReceipt::factory()->for($atlas->client)->create([
            'receipt_number' => 'ALB-TITULAR',
            'inbound_notice_id' => $notice->id, 'status' => GoodsReceipt::STATUS_CONFIRMED,
            'document_path' => 'goods-receipts/aviso-propio.pdf', 'document_original_name' => 'aviso-propio.pdf',
        ]);
        $foreign = GoodsReceipt::factory()->for($litoral->client)->create([
            'receipt_number' => 'ALB-AJENO',
            'inbound_notice_id' => $notice->id, 'status' => GoodsReceipt::STATUS_CONFIRMED,
            'document_path' => 'goods-receipts/aviso-propio.pdf',
        ]);
        $draft = GoodsReceipt::factory()->for($atlas->client)->create([
            'receipt_number' => 'ALB-BORRADOR',
            'inbound_notice_id' => $notice->id, 'status' => GoodsReceipt::STATUS_DRAFT,
            'document_path' => 'goods-receipts/aviso-propio.pdf',
        ]);
        $download = route('client-goods-receipts.download', $own);
        $this->actingAs($atlas)->get(route('client-portal.inbound.index'))->assertOk()
            ->assertSee('1 llegada registrada')->assertSee($download)->assertSee('ALB-TITULAR')
            ->assertDontSee(route('client-goods-receipts.download', $foreign))->assertDontSee('ALB-AJENO')
            ->assertDontSee(route('client-goods-receipts.download', $draft))->assertDontSee('ALB-BORRADOR');
        $this->get($download)->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->actingAs($litoral)->get($download)->assertForbidden();
        $this->assertDatabaseCount('inventory_movements', 0);
    }

    public function test_inbound_tracking_shows_only_own_recorded_arrivals_without_writing_operations(): void
    {
        $this->withoutVite();
        $this->seed(RoleSeeder::class);
        config(['wms.client_portal_self_service_pilot_only' => true]);
        [$atlas, $litoral] = [$this->client(), $this->client()];
        foreach ([$atlas, $litoral] as $owner) {
            $owner->client->forceFill(['portal_self_service_pilot_enabled' => true])->save();
        }
        $delegate = User::factory()->withRole($atlas->role)->for($atlas->client)->create(['portal_permissions' => ['reports']]);
        $atlasSku = Item::factory()->for($atlas->client)->create(['sku' => 'ENVASE-QA']);
        $litoralSku = Item::factory()->for($litoral->client)->create(['sku' => 'ENVASE-QA']);
        $atlasWarehouse = Warehouse::factory()->for($atlas->client)->create();
        $litoralWarehouse = Warehouse::factory()->for($litoral->client)->create();
        $own = InboundNotice::query()->create([
            'client_id' => $atlas->client_id, 'warehouse_id' => $atlasWarehouse->id,
            'expected_on' => '2026-12-27', 'notes' => 'INTERNA-DEL-AVISO',
        ]);
        $empty = InboundNotice::query()->create(['client_id' => $atlas->client_id, 'warehouse_id' => $atlasWarehouse->id]);
        $other = InboundNotice::query()->create(['client_id' => $litoral->client_id, 'warehouse_id' => $litoralWarehouse->id]);
        $own->lines()->create(['item_id' => $atlasSku->id, 'expected_units' => 120]);
        $own->lines()->create(['item_id' => $litoralSku->id, 'expected_units' => 432]);

        $makeReceipt = static function (InboundNotice $notice, User $owner, string $status, ?string $date, array $extras = []): GoodsReceipt {
            return GoodsReceipt::factory()->for($owner->client)->create($extras + [
                'inbound_notice_id' => $notice->id, 'status' => $status, 'received_at' => $date,
                'notes' => 'INTERNA-DE-RECEPCION', 'incident_notes' => 'INCIDENCIA-NO-PUBLICADA',
            ]);
        };
        $makeLine = static function (GoodsReceipt $receipt, Item $item, int $units): void {
            GoodsReceiptLine::factory()->for($receipt)->for($item)->create([
                'quantity_units' => $units, 'location_id' => null, 'notes' => 'INTERNA-DE-LINEA',
            ]);
        };
        $pending = $makeReceipt($own, $atlas, GoodsReceipt::STATUS_PENDING_REVIEW, '2026-12-27');
        $makeLine($pending, $atlasSku, 18);
        $makeLine($pending, $atlasSku, 3);
        $makeLine($pending, $litoralSku, 500);
        $confirmed = $makeReceipt($own, $atlas, GoodsReceipt::STATUS_CONFIRMED, '2026-12-28', [
            'receipt_number' => 'ALB-TITULAR-NUEVO', 'document_path' => 'receipts/RUTA-INTERNA.pdf',
        ]);
        $makeLine($confirmed, $atlasSku, 63);
        $makeLine($makeReceipt($empty, $atlas, GoodsReceipt::STATUS_DRAFT, '2026-12-29'), $atlasSku, 117);
        $makeLine($makeReceipt($empty, $atlas, GoodsReceipt::STATUS_CANCELLED, '2026-12-30'), $atlasSku, 143);
        $makeLine($makeReceipt($other, $litoral, GoodsReceipt::STATUS_PENDING_REVIEW, '2026-12-26'), $litoralSku, 39);
        $makeLine($makeReceipt($empty, $litoral, GoodsReceipt::STATUS_PENDING_REVIEW, '2026-12-25'), $litoralSku, 109);
        $makeReceipt($own, $atlas, GoodsReceipt::STATUS_PENDING_REVIEW, null);

        $url = route('client-portal.inbound.index');
        $this->actingAs($atlas)->get($url.'?client_id='.$litoral->client_id)->assertOk()
            ->assertSee($own->referenceCode())->assertSee($empty->referenceCode())->assertDontSee($other->referenceCode())
            ->assertSee('120 unidades previstas')->assertSee('3 llegadas registradas')
            ->assertSee('En revisión')->assertSee('27/12/2026 · 21 unidades registradas')
            ->assertSee('Confirmada')->assertSee('28/12/2026 · 63 unidades registradas')
            ->assertSee('Sin fecha de recepción · Sin cantidades registradas')
            ->assertSee(route('client-goods-receipts.download', $confirmed))->assertSee('ALB-TITULAR-NUEVO')
            ->assertDontSee(route('client-goods-receipts.download', $pending))
            ->assertDontSee('INTERNA-DEL-AVISO')->assertDontSee('INTERNA-DE-RECEPCION')->assertDontSee('INTERNA-DE-LINEA')
            ->assertDontSee('INCIDENCIA-NO-PUBLICADA')->assertDontSee('RUTA-INTERNA')
            ->assertDontSee('117 unidades registradas')->assertDontSee('143 unidades registradas')
            ->assertDontSee('109 unidades registradas')->assertDontSee('39 unidades registradas');
        foreach (['confirmed', 'pending_review'] as $state) {
            $this->get($url.'?arrival='.$state)->assertOk()
                ->assertSee($own->referenceCode())->assertDontSee($empty->referenceCode())->assertSee('63 unidades registradas');
        }
        $this->get($url.'?arrival=none')->assertOk()->assertSee($empty->referenceCode())->assertDontSee($own->referenceCode());
        $this->get($url.'?arrival[]=draft')->assertOk()->assertSee($own->referenceCode())->assertSee($empty->referenceCode());
        $this->actingAs($litoral)->get($url.'?arrival=pending_review')->assertOk()
            ->assertSee($other->referenceCode())->assertSee('39 unidades registradas')
            ->assertDontSee($own->referenceCode())->assertDontSee('63 unidades registradas')->assertDontSee('ALB-TITULAR-NUEVO');
        $this->get($url.'?arrival=confirmed')->assertOk()->assertSee('Ningún aviso coincide con el filtro.');
        $this->actingAs($delegate)->get($url.'?arrival=pending_review')->assertForbidden();
        $this->assertDatabaseCount('inbound_notices', 3);
        $this->assertDatabaseCount('goods_receipts', 7);
        $this->assertDatabaseCount('inventory_movements', 0);
        $this->assertDatabaseCount('notifications', 0);
    }

    public function test_inbound_arrival_filter_is_kept_on_pagination_links(): void
    {
        $this->withoutVite();
        $this->seed(RoleSeeder::class);
        $owner = $this->client();
        $warehouse = Warehouse::factory()->for($owner->client)->create();
        foreach (range(1, 16) as $index) {
            InboundNotice::query()->create(['client_id' => $owner->client_id, 'warehouse_id' => $warehouse->id]);
        }

        $url = route('client-portal.inbound.index');
        $this->actingAs($owner)->get($url.'?arrival=none&client_id=999')->assertOk()
            ->assertSee($url.'?arrival=none&page=2')->assertDontSee('client_id=999');
        $this->get($url.'?arrival=none&page=2')->assertOk()->assertViewHas('notices', fn ($notices) => $notices->count() === 1);
    }

    public function test_service_measures_and_exports_are_scoped_and_exclude_internal_notes(): void
    {
        $this->withoutVite();
        $this->seed(RoleSeeder::class);
        $atlas = $this->client();
        $litoral = $this->client();
        $ledger = app(InventoryMovementService::class);
        foreach ([$atlas, $litoral] as $index => $actor) {
            $sku = $index === 0 ? '=ARTICULO' : 'SKU-AJENO';
            $stock = $this->stock($actor, $sku);
            $ledger->record([], $ledger->snapshot($stock), InventoryMovement::RECEIPT, 'u082-export-'.$index, (string) Str::uuid());
            GoodsReceipt::factory()->for($actor->client)->create([
                'receipt_number' => 'ALB-PORTAL-'.$index, 'has_incident' => true, 'incident_notes' => 'Nota comunicada '.$index,
                'status' => GoodsReceipt::STATUS_CONFIRMED, 'confirmed_at' => now(), 'received_at' => today(),
                'document_path' => 'portal/alb-'.$index.'.pdf',
            ]);
            MerchandiseRequest::factory()->for($actor->client)->create(['shipped_at' => now()]);
        }
        MerchandiseRequest::factory()->for($atlas->client)->create(['shipped_at' => now()->subDays(40)]);

        $this->actingAs($atlas)->get(route('client-portal.activity.index', ['client_id' => $litoral->client_id]))
            ->assertOk()->assertViewHas('shipments', 1)->assertViewHas('receipts', 1)->assertViewHas('incidents', 1);
        $this->get(route('client-portal.communications'))->assertOk()
            ->assertSee('Nota comunicada 0')->assertDontSee('Nota comunicada 1');
        $response = $this->get(route('client-portal.activity.movements', ['client_id' => $litoral->client_id]))->assertOk();
        $path = $response->baseResponse->getFile()->getPathname();
        $reader = new Reader;
        try {
            $reader->open($path);
            $rows = [];
            foreach ($reader->getSheetIterator() as $sheet) {
                foreach ($sheet->getRowIterator() as $row) {
                    $rows[] = $row;
                }
            }
            $this->assertCount(2, $rows);
            $zip = new ZipArchive;
            $this->assertTrue($zip->open($path) === true);
            $xml = $zip->getFromName('xl/worksheets/sheet1.xml');
            $zip->close();
            $this->assertStringContainsString('=ARTICULO', $xml);
            $this->assertDoesNotMatchRegularExpression('/<f(?:\s|>)/', $xml);
            $this->assertSame('=ARTICULO', $rows[1]->toArray()[2]);
        } finally {
            $reader->close();
            unlink($path);
        }
        $this->get(route('client-portal.returns.index'))->assertOk()->assertSee('Devoluciones');
    }

    private function upload(array $rows)
    {
        $path = tempnam(sys_get_temp_dir(), 'u08_excel_');
        $writer = new Writer;
        $writer->openToFile($path);
        $writer->getCurrentSheet()->setName('Pedidos');
        $writer->addRow(Row::fromValues(['PEDIDO', 'SKU', 'TIPO', 'CANTIDAD']));
        foreach ($rows as $row) {
            $writer->addRow(Row::fromValues($row ?: [null]));
        }
        $writer->close();
        try {
            return $this->post(route('client-portal.orders.preview'), [
                'workbook' => new UploadedFile($path, 'pedidos.xlsx', null, null, true),
            ]);
        } finally {
            unlink($path);
        }
    }

    private function client(): User
    {
        return User::factory()->withRole(Role::whereSlug(Role::CLIENTE)->firstOrFail())->for(Client::factory())->create();
    }

    private function stock(User $user, string $sku): StockPallet
    {
        $item = Item::factory()->for($user->client)->create(['sku' => $sku, 'units_per_pallet' => 20]);

        return StockPallet::factory()->for($user->client)->for($item)->create([
            'quantity_units' => 120, 'units_per_pallet' => 20, 'full_pallets' => 6, 'peak_1' => 0, 'peaks_count' => 0,
        ]);
    }
}
