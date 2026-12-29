<?php

namespace Tests\Feature;

use App\Enums\MerchandiseManagementMode;
use App\Enums\MerchandiseRequestServiceLevel;
use App\Models\AuditLog;
use App\Models\Client;
use App\Models\Item;
use App\Models\Location;
use App\Models\MerchandiseRequest;
use App\Models\Role;
use App\Models\StockPallet;
use App\Models\User;
use App\Services\MerchandiseRequests\OfficeOrderImport;
use App\Services\Stock\GuidedPicking;
use App\Support\WmsLineType;
use Carbon\CarbonImmutable;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use OpenSpout\Common\Entity\Cell\FormulaCell;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\XLSX\Writer;
use Tests\TestCase;

final class OfficeOrderImportTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->seed(RoleSeeder::class);
    }

    public function test_csv_preview_correction_confirmation_and_transactional_replay(): void
    {
        Mail::fake();
        $client = Client::factory()->create(['active' => true]);
        $item = $this->item($client);
        $item->codes()->create(['client_id' => $client->id, 'value' => 'EXTERNO-A', 'kind' => 'reference']);
        $client->deliveryRecipients()->create(['name' => 'Tienda A', 'address' => 'Calle ficticia 1']);
        $this->actingAs($this->user(Role::ADMINISTRACION));
        $csv = "\xEF\xBB\xBFCantidad;SKU;Pedido;Fecha solicitada;Tipo;Destinatario\n"
            ."3;EXTERNO-A;D1-UNO;2027-01-05;unidad;Tienda A\n-1;NO-EXISTE;D1-DOS;;unidad;\n";
        $this->upload($client, UploadedFile::fake()->createWithContent('pedidos.csv', $csv))
            ->assertRedirect($this->route('index'));
        $this->assertDatabaseCount('merchandise_requests', 0);
        $view = $this->get($this->route('index'))->assertOk()
            ->assertSee('1 con advertencias')->assertSee('1 incorrectas')->assertSee('SKU no disponible');
        $state = $view->viewData('state');
        $this->get($this->route('report', $state['token']))->assertDownload('incidencias-importacion-pedidos.csv');
        $this->post($this->route('confirm'), ['token' => $state['token']])->assertSessionHasErrors('confirm');
        $this->assertDatabaseCount('merchandise_requests', 0);

        $this->patch($this->route('correct', 3), [
            'token' => $state['token'],
            'values' => ['reference' => 'd1-dos', 'sku' => $item->sku, 'type' => 'unidad', 'quantity' => '2', 'recipient' => '', 'date' => ''],
        ])->assertRedirect($this->route('index').'#fila-3');
        $this->post($this->route('confirm'), ['token' => $state['token']])->assertConflict();
        $ready = $this->get($this->route('index'))->assertOk()->assertSee('Crear 2 borradores')->viewData('state');
        $this->post($this->route('confirm'), ['token' => $ready['token']])->assertRedirect($this->route('index'));
        $this->get($this->route('index'))->assertOk()->assertSee('Borradores creados')->assertSee('D1-UNO');
        $this->post($this->route('confirm'), ['token' => $ready['token']])->assertRedirect($this->route('index'));

        // Model a retry when the transaction committed and the session write was interrupted.
        $this->withSession(['office_order_import' => $ready])
            ->post($this->route('confirm'), ['token' => $ready['token']])->assertRedirect($this->route('index'));
        $this->assertDatabaseCount('merchandise_requests', 2);
        $this->assertDatabaseCount('merchandise_request_lines', 2);
        $this->assertDatabaseCount('stock_reservations', 0);
        $this->assertDatabaseCount('inventory_movements', 0);
        $this->assertDatabaseHas('stock_pallets', ['item_id' => $item->id, 'quantity_units' => 20]);
        $this->assertSame(2, AuditLog::query()->where('correlation_id', $ready['batch'])->count());
        $first = MerchandiseRequest::query()->where('portal_reference', 'D1-UNO')->sole();
        $this->assertSame(MerchandiseRequest::STATUS_DRAFT, $first->status);
        $this->assertSame(3, $first->lines()->sole()->requested_units);
        $this->assertSame("Tienda A\nCalle ficticia 1", $first->delivery_address_text);
        $this->assertSame('2027-01-05', $first->requested_delivery_date->toDateString());
        Mail::assertNothingSent();

        $this->upload($client, UploadedFile::fake()->createWithContent('repetido.csv', $csv));
        $this->get($this->route('index'))->assertOk()->assertSee('Ya existe una importación para este código de pedido.');
    }

    public function test_requested_delivery_date_survives_submission_without_changing_operational_date_or_service(): void
    {
        Queue::fake();
        $this->travelTo(CarbonImmutable::parse('2026-12-29 12:00'));
        $client = Client::factory()->create(['active' => true]);
        $actor = $this->user(Role::ADMINISTRACION);
        $item = $this->item($client);
        $this->actingAs($actor);
        $csv = "Pedido;SKU;Tipo;Cantidad;Fecha solicitada\nD1-FECHA;{$item->sku};unidad;3;2027-01-05\n";
        $this->upload($client, UploadedFile::fake()->createWithContent('pedidos.csv', $csv))
            ->assertRedirect($this->route('index'));
        $state = $this->get($this->route('index'))
            ->assertSee('La fecha solicitada queda registrada para revisión del pedido.')->viewData('state');
        $this->post($this->route('confirm'), ['token' => $state['token']])->assertRedirect($this->route('index'));

        $draft = MerchandiseRequest::query()->sole();
        $this->assertSame('2026-12-29', $draft->requested_date->toDateString());
        $this->assertSame('2027-01-05', $draft->requested_delivery_date->toDateString());
        $this->assertNull($draft->service_level);
        $this->assertNull($draft->notes);
        $this->get(route('merchandise-requests.draft.edit', $draft))->assertOk()
            ->assertSee('Entrega solicitada')->assertSee('05/01/2027');

        $this->travelTo(CarbonImmutable::parse('2026-12-30 12:00'));
        $this->patch(route('merchandise-requests.draft.update', $draft), [
            'client_id' => $client->id,
            'submit_action' => 'submit',
            'service_level' => MerchandiseRequestServiceLevel::STANDARD_24H->value,
            'lines' => [['item_id' => $item->id, 'line_type' => WmsLineType::UNIT, 'quantity' => 3]],
        ])->assertRedirect(route('merchandise-requests.show', $draft));

        $order = $draft->fresh();
        $this->assertSame('2026-12-30', $order->requested_date->toDateString());
        $this->assertSame('2027-01-05', $order->requested_delivery_date->toDateString());
        $this->assertSame(MerchandiseRequestServiceLevel::STANDARD_24H, $order->service_level);
        $this->assertSame('urgent', GuidedPicking::priority($order));
        $this->get(route('merchandise-requests.show', $order))->assertOk()
            ->assertSee('Entrega solicitada')->assertSee('05/01/2027');
        $this->get(route('merchandise-requests.index', ['status' => MerchandiseRequest::STATUS_PENDING]))->assertOk()
            ->assertViewHas('requests', fn ($orders): bool => $orders->contains('id', $order->id));

        $legacy = MerchandiseRequest::factory()->for($client)->create(['requested_by' => $actor->id]);
        $this->assertNull($legacy->fresh()->requested_delivery_date);
        $this->get(route('merchandise-requests.show', $legacy))->assertOk()->assertDontSee('Entrega solicitada');

        $migration = require database_path('migrations/2026_12_29_140100_add_requested_delivery_date_to_merchandise_requests.php');
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('Hay fechas solicitadas registradas.');
        $migration->down();
    }

    public function test_box_import_requires_a_unique_client_lot_and_the_reviewed_conversion(): void
    {
        Mail::fake();
        $client = Client::factory()->create(['active' => true]);
        $item = Item::factory()->for($client)->create([
            'merchandise_management_mode' => MerchandiseManagementMode::UnitsAndPallets,
            'catalog' => ['packages' => [['name' => 'Caja A', 'units_per_box' => 6]]],
        ]);
        $first = Location::factory()->create(['code' => 'A01']);
        $second = Location::factory()->create(['code' => 'A02']);
        $batch = StockPallet::factory()->for($client)->for($item)->for($first)->create(['lot' => 'L-2027', 'quantity_units' => 20]);
        StockPallet::factory()->for($client)->for($item)->for($second)->create(['lot' => 'L-2027', 'quantity_units' => 20]);
        $foreign = Client::factory()->create();
        $foreignItem = Item::factory()->for($foreign)->create(['sku' => $item->sku]);
        StockPallet::factory()->for($foreign)->for($foreignItem)->for($first)->create(['lot' => 'L-2027', 'quantity_units' => 20]);
        $this->actingAs($this->user(Role::ADMINISTRACION));

        $csv = "Pedido;SKU;Tipo;Cantidad;Presentación de caja;Lote de caja;Ubicación de caja\n"
            ."D1-CAJA;{$item->sku};caja;2;Caja A;L-2027;\n";
        $this->upload($client, UploadedFile::fake()->createWithContent('cajas.csv', $csv))
            ->assertRedirect($this->route('index'));
        $state = $this->get($this->route('index'))->assertOk()
            ->assertSee('Hay varias partidas para este lote')->viewData('state');
        $this->patch($this->route('correct', 2), [
            'token' => $state['token'],
            'values' => ['reference' => 'D1-CAJA', 'sku' => $item->sku, 'type' => 'caja', 'quantity' => '2',
                'recipient' => '', 'date' => '', 'box' => 'Caja A', 'lot' => 'L-2027', 'location' => 'A01'],
        ])->assertRedirect($this->route('index').'#fila-2');
        $ready = $this->get($this->route('index'))->assertOk()->assertSee('2 cajas × 6 uds = 12 uds.');
        $token = $ready->viewData('state')['token'];
        $oldReview = $ready->viewData('preview')['box_review'];

        $item->update(['catalog' => ['packages' => [['name' => 'Caja A', 'units_per_box' => 8]]]]);
        $this->post($this->route('confirm'), ['token' => $token, 'box_review' => $oldReview])
            ->assertSessionHasErrors('confirm');
        $this->assertDatabaseCount('merchandise_requests', 0);

        $newReview = $this->get($this->route('index'))->assertSee('2 cajas × 8 uds = 16 uds.')
            ->viewData('preview')['box_review'];
        $confirmation = ['token' => $token, 'box_review' => $newReview];
        $this->post($this->route('confirm'), $confirmation)->assertRedirect($this->route('index'));
        $this->post($this->route('confirm'), $confirmation)->assertRedirect($this->route('index'));
        $line = MerchandiseRequest::query()->sole()->lines()->sole();
        $this->assertSame($batch->id, $line->stock_pallet_id);
        $this->assertSame(16, $line->requested_units);
        $this->assertSame(['name' => 'Caja A', 'units_per_box' => 8], $line->box_package);
        $this->assertDatabaseCount('stock_reservations', 0);
        $this->assertDatabaseCount('inventory_movements', 0);
        Mail::assertNothingSent();
    }

    public function test_box_import_accepts_an_existing_lotless_stock_batch(): void
    {
        $client = Client::factory()->create(['active' => true]);
        $item = Item::factory()->for($client)->create([
            'merchandise_management_mode' => MerchandiseManagementMode::UnitsAndPallets,
            'catalog' => ['packages' => [['name' => 'Caja A', 'units_per_box' => 6]]],
        ]);
        $stock = StockPallet::factory()->for($item)->create(['lot' => null, 'quantity_units' => 20]);
        $this->actingAs($this->user(Role::ADMINISTRACION));

        $csv = "Pedido;SKU;Tipo;Cantidad;Presentación de caja;Lote de caja\n"
            ."D1-SINLOTE;{$item->sku};caja;2;Caja A;NO LOTE\n";
        $this->upload($client, UploadedFile::fake()->createWithContent('cajas.csv', $csv))
            ->assertRedirect($this->route('index'));
        $ready = $this->get($this->route('index'))->assertSee('2 cajas × 6 uds = 12 uds.');
        $this->post($this->route('confirm'), [
            'token' => $ready->viewData('state')['token'],
            'box_review' => $ready->viewData('preview')['box_review'],
        ])->assertRedirect($this->route('index'));
        $line = MerchandiseRequest::query()->sole()->lines()->sole();
        $this->assertSame($stock->id, $line->stock_pallet_id);
        $this->assertSame(12, $line->requested_units);
    }

    public function test_generic_lot_column_keeps_explicit_mapping_for_unit_orders(): void
    {
        $client = Client::factory()->create(['active' => true]);
        $item = $this->item($client);
        $this->actingAs($this->user(Role::ADMINISTRACION));

        $csv = "Pedido;SKU;Tipo;Cantidad;Lote\nD1-UDS;{$item->sku};unidad;3;REFERENCIA-DE-ORIGEN\n";
        $this->upload($client, UploadedFile::fake()->createWithContent('pedidos.csv', $csv))
            ->assertRedirect($this->route('index'));
        $mapping = $this->get($this->route('index'))->assertSee('Asignar columnas');
        $this->assertNull($mapping->viewData('mappingColumns')[4]['suggested']);
        $this->assertNull($mapping->viewData('preview'));
        $this->post($this->route('map'), [
            'token' => $mapping->viewData('state')['token'],
            'mapping' => ['reference', 'sku', 'type', 'quantity', 'exclude'],
        ])->assertRedirect($this->route('index'));
        $this->get($this->route('index'))->assertSee('Columna 5 · Lote')->assertSee('Crear 1 borrador');
    }

    public function test_failure_on_second_order_rolls_back_orders_lines_and_audit_before_retry(): void
    {
        $client = Client::factory()->create(['active' => true]);
        $item = $this->item($client);
        $actor = $this->user(Role::ADMINISTRACION);
        $rows = [
            2 => ['reference' => 'D1-ROLLBACK-A', 'sku' => $item->sku, 'type' => 'UNIDAD', 'quantity' => '3', 'recipient' => '', 'date' => ''],
            3 => ['reference' => 'D1-ROLLBACK-B', 'sku' => $item->sku, 'type' => 'UNIDAD', 'quantity' => '2', 'recipient' => '', 'date' => ''],
        ];
        $batch = (string) Str::uuid();
        $import = app(OfficeOrderImport::class);
        $failSecond = true;
        MerchandiseRequest::creating(function (MerchandiseRequest $order) use (&$failSecond): void {
            if ($failSecond && $order->portal_reference === 'D1-ROLLBACK-B') {
                throw new \RuntimeException('Fallo sintético antes del segundo pedido.');
            }
        });

        try {
            $import->confirm($client, $actor, $rows, $batch);
            $this->fail('Se esperaba el fallo en el segundo pedido.');
        } catch (\RuntimeException $exception) {
            $this->assertSame('Fallo sintético antes del segundo pedido.', $exception->getMessage());
        }

        $this->assertDatabaseCount('merchandise_requests', 0);
        $this->assertDatabaseCount('merchandise_request_lines', 0);
        $this->assertSame(0, AuditLog::query()->where('correlation_id', $batch)->count());

        $failSecond = false;
        $first = $import->confirm($client, $actor, $rows, $batch);
        $second = $import->confirm($client, $actor, $rows, $batch);
        $this->assertCount(2, $first['created']);
        $this->assertSame($first, $second);
        $this->assertDatabaseCount('merchandise_requests', 2);
        $this->assertDatabaseCount('merchandise_request_lines', 2);
        $this->assertDatabaseCount('stock_reservations', 0);
        $this->assertDatabaseCount('inventory_movements', 0);
        $this->assertSame(2, AuditLog::query()->where('correlation_id', $batch)->count());
    }

    public function test_office_scope_hides_foreign_references_and_restricts_routes(): void
    {
        $client = Client::factory()->create(['active' => true]);
        $other = Client::factory()->create(['active' => true]);
        $foreignItem = $this->item($other);
        $other->deliveryRecipients()->create(['name' => 'Destino ajeno', 'address' => 'Dirección ajena']);
        $csv = "Pedido,SKU,Tipo,Cantidad,Destinatario\nD1-A,{$foreignItem->sku},UNIDAD,2,Destino ajeno\n";

        $this->get($this->route('index'))->assertRedirect(route('login'));
        foreach ([Role::CLIENTE, Role::ALMACEN] as $role) {
            $this->actingAs($this->user($role, $client));
            $this->get($this->route('index'))->assertForbidden();
            $this->get($this->route('template', 'xlsx'))->assertForbidden();
            $this->upload($client, UploadedFile::fake()->createWithContent('pedidos.csv', $csv))->assertForbidden();
        }

        $this->actingAs($this->user(Role::ADMINISTRACION));
        $this->upload($client, UploadedFile::fake()->createWithContent('pedidos.csv', $csv))->assertRedirect($this->route('index'));
        $view = $this->get($this->route('index'))->assertOk()->assertSee('SKU no disponible')
            ->assertSee('destinatario único de este cliente')->assertDontSee('Dirección ajena');
        $state = $view->viewData('state');
        $this->actingAs($this->user(Role::ADMINISTRACION));
        $this->get($this->route('index'))->assertOk()->assertDontSee('D1-A');
        $this->post($this->route('confirm'), ['token' => $state['token']])->assertConflict();
        $this->get($this->route('report', $state['token']))->assertConflict();
        $this->assertDatabaseCount('merchandise_requests', 0);
    }

    public function test_xlsx_formulas_and_duplicate_alias_lines_are_detected(): void
    {
        $client = Client::factory()->create(['active' => true]);
        $item = $this->item($client);
        $item->codes()->create(['client_id' => $client->id, 'value' => 'D1-ALIAS', 'kind' => 'reference']);
        $this->actingAs($this->user(Role::ADMINISTRACION));
        $this->get($this->route('template', 'csv'))->assertDownload('plantilla-pedidos-maximo.csv');
        $this->get($this->route('template', 'xlsx'))->assertDownload('plantilla-pedidos-maximo.xlsx');

        $path = tempnam(sys_get_temp_dir(), 'pedidos_xlsx_');
        $writer = new Writer;
        $writer->openToFile($path);
        $writer->getCurrentSheet()->setName('Pedidos');
        $writer->addRow(Row::fromValues(['PEDIDO', 'SKU', 'TIPO', 'CANTIDAD']));
        $writer->addRow(Row::fromValues(['D1-UNO', $item->sku, 'unidad', 2]));
        $writer->addRow(Row::fromValues(['D1-UNO', 'D1-ALIAS', 'unidad', 1]));
        $row = Row::fromValues(['D1-DOS', $item->sku, 'unidad', 3]);
        $row->setCellAtIndex(new FormulaCell('SUM(1,2)', null, 3), 3);
        $writer->addRow($row);
        $writer->close();
        try {
            $this->upload($client, new UploadedFile($path, 'pedidos.xlsx', null, null, true))
                ->assertRedirect($this->route('index'));
            $view = $this->get($this->route('index'))->assertOk()->assertSee('Fila duplicada')
                ->assertSee('Sustituye la fórmula');
            $this->assertArrayHasKey(3, $view->viewData('preview')['errors']);
            $this->assertArrayHasKey(4, $view->viewData('preview')['errors']);
        } finally {
            unlink($path);
        }

        $this->assertDatabaseCount('merchandise_requests', 0);
    }

    public function test_maps_arbitrary_csv_columns_and_preserves_every_source_row(): void
    {
        $client = Client::factory()->create(['active' => true]);
        $item = $this->item($client);
        $actor = $this->user(Role::ADMINISTRACION);
        $this->actingAs($actor);
        $csv = "\xEF\xBB\xBF\"Piezas\";\"Clave interna\";Formato;Código del comprador;Datos auxiliares\n"
            ."3;{$item->sku};UNIDAD;D1-MAPEADO;Validado por el cliente\n"
            .";;;;Fila con datos auxiliares únicamente\n";
        $this->upload($client, UploadedFile::fake()->createWithContent('personalizado.csv', $csv))
            ->assertRedirect($this->route('index'));
        $unmapped = $this->get($this->route('index'))->assertOk()
            ->assertSee('Asignar columnas')->assertSee('Piezas')->assertSee('Validado por el cliente')
            ->assertViewHas('preview', null)->viewData('state');
        $this->post($this->route('confirm'), ['token' => $unmapped['token']])->assertConflict();

        $correctMapping = ['quantity', 'sku', 'type', 'reference', 'exclude'];
        $this->post($this->route('map'), ['token' => $unmapped['token'], 'mapping' => ['quantity', 'sku', 'type', 'reference']])
            ->assertSessionHasErrors('mapping');
        $this->post($this->route('map'), [
            'token' => $unmapped['token'], 'mapping' => ['quantity', 'quantity', 'type', 'reference', 'exclude'],
        ])->assertSessionHasErrors('mapping');

        $this->actingAs($this->user(Role::ADMINISTRACION))
            ->post($this->route('map'), ['token' => $unmapped['token'], 'mapping' => $correctMapping])->assertConflict();
        $this->actingAs($actor)
            ->post($this->route('map'), ['token' => $unmapped['token'], 'mapping' => $correctMapping])
            ->assertRedirect($this->route('index'));

        $mapped = $this->get($this->route('index'))->assertOk()
            ->assertSee('Columnas excluidas')->assertSee('1 incorrectas')->assertSee('Corregir fila 3')
            ->viewData('state');
        $this->assertSame('3', $mapped['rows'][2]['quantity']);
        $this->assertSame('Fila con datos auxiliares únicamente', $mapped['source']['records'][3][4]);
        $this->assertSame('', $mapped['rows'][3]['reference']);
        $this->post($this->route('confirm'), ['token' => $unmapped['token']])->assertConflict();
        $this->post($this->route('confirm'), ['token' => $mapped['token']])->assertSessionHasErrors('confirm');
        $this->assertDatabaseCount('merchandise_requests', 0);

        $this->patch($this->route('correct', 3), [
            'token' => $mapped['token'],
            'values' => ['reference' => 'D1-RECUPERADO', 'sku' => $item->sku, 'type' => 'unidad', 'quantity' => '2', 'recipient' => '', 'date' => ''],
        ])->assertRedirect($this->route('index').'#fila-3');
        $corrected = $this->get($this->route('index'))->assertSee('Crear 2 borradores')->viewData('state');

        $this->post($this->route('map'), ['token' => $corrected['token'], 'mapping' => $correctMapping])
            ->assertSessionHasErrors('mapping');
        $this->get($this->route('index'))->assertSee('D1-RECUPERADO');
        $this->post($this->route('map'), [
            'token' => $corrected['token'], 'mapping' => $correctMapping, 'reset_corrections' => '1',
        ])->assertRedirect($this->route('index'));
        $this->get($this->route('index'))->assertSee('1 incorrectas')->assertDontSee('D1-RECUPERADO');
        $this->post($this->route('confirm'), ['token' => $corrected['token']])->assertConflict();
    }

    public function test_maps_ambiguous_xlsx_headers_by_position_and_revalidates_formulas(): void
    {
        $client = Client::factory()->create(['active' => true]);
        $item = $this->item($client);
        $this->actingAs($this->user(Role::ADMINISTRACION));
        $path = tempnam(sys_get_temp_dir(), 'pedidos_xlsx_');
        $writer = new Writer;
        $writer->openToFile($path);
        $writer->addRow(Row::fromValues(['PEDIDO', 'SKU', 'SKU', 'TIPO', 'UNIDADES PEDIDAS']));
        $row = Row::fromValues(['D1-MAP-XLSX', 'CONTROL', $item->sku, 'UNIDAD', 3]);
        $row->setCellAtIndex(new FormulaCell('SUM(1,2)', null, 3), 4);
        $writer->addRow($row);
        $writer->close();
        try {
            $this->upload($client, new UploadedFile($path, 'pedidos.xlsx', null, null, true))
                ->assertRedirect($this->route('index'));
        } finally {
            unlink($path);
        }

        $state = $this->get($this->route('index'))->assertOk()->assertViewHas('preview', null)->viewData('state');
        $this->assertNull($state['mappingColumns'][1]['suggested']);
        $this->assertNull($state['mappingColumns'][2]['suggested']);
        $mapping = ['reference', 'exclude', 'sku', 'type', 'quantity'];
        $this->post($this->route('map'), ['token' => $state['token'], 'mapping' => $mapping])->assertRedirect($this->route('index'));
        $view = $this->get($this->route('index'))->assertOk()->assertSee('Sustituye la fórmula');
        $this->assertSame($item->sku, $view->viewData('preview')['rows'][2]['sku']);
        $this->assertSame('=FÓRMULA', $view->viewData('preview')['rows'][2]['quantity']);
        $this->assertDatabaseCount('merchandise_requests', 0);

        $mapped = $view->viewData('state');
        $this->patch($this->route('correct', 2), [
            'token' => $mapped['token'],
            'values' => ['reference' => 'D1-MAP-XLSX', 'sku' => $item->sku, 'type' => 'unidad', 'quantity' => '3', 'recipient' => '', 'date' => ''],
        ])->assertRedirect($this->route('index').'#fila-2');
        $ready = $this->get($this->route('index'))->assertSee('Crear 1 borrador')->viewData('state');
        $this->post($this->route('confirm'), ['token' => $ready['token']])->assertRedirect($this->route('index'));
        $this->assertSame(3, MerchandiseRequest::query()->sole()->lines()->sole()->requested_units);
        $this->assertArrayNotHasKey('source', $this->get($this->route('index'))->viewData('state'));
    }

    public function test_csv_rejects_data_outside_the_header_and_row_overflow(): void
    {
        $client = Client::factory()->create(['active' => true]);
        $this->actingAs($this->user(Role::ADMINISTRACION));

        $this->upload($client, UploadedFile::fake()->createWithContent('fuera-de-cabecera.csv', "Pedido;SKU;Cantidad\nD1;A;1;FUERA\n"))
            ->assertSessionHasErrors('workbook');
        $this->upload($client, UploadedFile::fake()->createWithContent(
            'mas-de-500.csv', "Pedido;SKU;Tipo;Cantidad\n".str_repeat("D1;A;unidad;1\n", 501),
        ))->assertSessionHasErrors('workbook');
        $this->assertDatabaseCount('merchandise_requests', 0);
    }

    private function route(string $action, mixed $parameters = []): string
    {
        return route("merchandise-requests.import.$action", $parameters);
    }

    private function upload(Client $client, UploadedFile $file)
    {
        return $this->from($this->route('index'))->post($this->route('preview'), [
            'client_id' => $client->id,
            'workbook' => $file,
        ]);
    }

    private function user(string $role, ?Client $client = null): User
    {
        return User::factory()->withRole(Role::query()->where('slug', $role)->sole())
            ->create(['active' => true, 'client_id' => $client?->id]);
    }

    private function item(Client $client): Item
    {
        $item = Item::factory()->for($client)->create(['merchandise_management_mode' => MerchandiseManagementMode::Units]);
        StockPallet::factory()->for($client)->for($item)->create(['quantity_units' => 20, 'units_per_pallet' => 0, 'full_pallets' => 0]);

        return $item;
    }
}
