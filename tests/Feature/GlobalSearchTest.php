<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\GoodsDispatch;
use App\Models\GoodsDispatchLine;
use App\Models\GoodsReceipt;
use App\Models\Item;
use App\Models\Location;
use App\Models\LocationCodeAlias;
use App\Models\MerchandiseRequest;
use App\Models\MerchandiseRequestLine;
use App\Models\Role;
use App\Models\StockPallet;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Search\GlobalSearch;
use Database\Seeders\RoleSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class GlobalSearchTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);
        $this->withoutVite();
    }

    public function test_guests_receive_a_json_authentication_error(): void
    {
        $this->post(route('global-search.index'), ['q' => 'FICTICIO'])
            ->assertUnauthorized()
            ->assertJsonStructure(['message']);
    }

    public function test_inactive_unknown_and_unassigned_client_accounts_cannot_search(): void
    {
        $unknownRole = Role::factory()->create(['level' => 99]);

        foreach ([
            $this->user(Role::ALMACEN, active: false),
            $this->user(Role::CLIENTE),
            User::factory()->withRole($unknownRole)->create(),
            User::factory()->create(),
        ] as $user) {
            $this->actingAs($user);
            DB::enableQueryLog();
            DB::flushQueryLog();

            $this->postJson(route('global-search.index'), ['q' => 'PEDIDO'])->assertForbidden();
            $this->postJson(route('global-search.index'))->assertForbidden();
            $this->assertOrderTableWasNotQueried();
        }
    }

    public function test_each_client_only_receives_own_orders_with_shared_references(): void
    {
        [$first, $second] = Client::factory()->count(2)->create()->all();
        $orderA = $this->order($first, 'REF-COMPARTIDA');
        $orderB = $this->order($second, 'REF-COMPARTIDA');

        foreach ([[$first, $orderA, $orderB], [$second, $orderB, $orderA]] as [$client, $own, $foreign]) {
            $this->actingAs($this->user(Role::CLIENTE, $client));

            $this->postJson(route('global-search.index'), ['q' => 'REF-COMPARTIDA'])
                ->assertOk()
                ->assertExactJson(['groups' => [[
                    'key' => 'orders',
                    'label' => 'Pedidos',
                    'results' => [[
                        'label' => $own->referenceCode(),
                        'subtitle' => 'REF-COMPARTIDA',
                        'url' => $this->orderUrl($own),
                    ]],
                ]]]);

            $this->postJson(route('global-search.index'), ['q' => $foreign->referenceCode()])
                ->assertOk()->assertExactJson(['groups' => []]);
            $this->get($this->orderUrl($own))->assertOk();
            $this->get($this->orderUrl($foreign))->assertForbidden();
        }
    }

    #[DataProvider('internalRoles')]
    public function test_internal_roles_can_search_and_open_orders_from_both_companies(string $role): void
    {
        [$first, $second] = Client::factory()->count(2)->sequence(
            ['name' => 'PED LOGÍSTICA', 'code' => 'PED_LOGISTICA'],
            ['name' => 'ALMACÉN DELTA', 'code' => 'ALMACEN_DELTA'],
        )->create()->all();
        $orderA = $this->order($first, 'PED-100');
        $orderB = $this->order($second, 'PED-200');
        $this->actingAs($this->user($role));

        $response = $this->postJson(route('global-search.index'), ['q' => 'PED'])->assertOk();
        $orders = collect($response->json('groups'))->firstWhere('key', 'orders');
        $this->assertNotNull($orders);
        $this->assertSame(
            [$this->orderUrl($orderA), $this->orderUrl($orderB)],
            array_column($orders['results'], 'url'),
        );
        $this->get($this->orderUrl($orderA))->assertOk();
        $this->get($this->orderUrl($orderB))->assertOk();
    }

    public static function internalRoles(): array
    {
        return [
            'Almacén' => [Role::ALMACEN],
            'Administración' => [Role::ADMINISTRACION],
            'Superadmin' => [Role::SUPERADMIN],
        ];
    }

    public function test_exact_prefix_and_partial_results_are_ranked_before_the_sql_limit(): void
    {
        [$own, $other] = Client::factory()->count(2)->create()->all();
        $this->actingAs($this->user(Role::CLIENTE, $own));

        for ($i = 0; $i < 6; $i++) {
            $this->order($other, 'REF');
        }

        $partial = $this->order($own, 'A-REF');
        $prefix = $this->order($own, 'REF-B');
        $samePrefix = $this->order($own, 'REF-B');
        $nextPrefix = $this->order($own, 'REF-C');
        $exact = $this->order($own, 'REF');
        $this->order($own, 'Z-REF');

        $response = $this->postJson(route('global-search.index'), ['q' => ' REF '])
            ->assertOk()->assertJsonCount(5, 'groups.0.results');

        $this->assertSame(
            array_map($this->orderUrl(...), [$exact, $prefix, $samePrefix, $nextPrefix, $partial]),
            array_column($response->json('groups.0.results'), 'url'),
        );
        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
        $this->assertStringContainsString('private', $response->headers->get('Cache-Control'));
    }

    public function test_generated_order_and_draft_codes_find_the_correct_status(): void
    {
        $client = Client::factory()->create();
        $this->actingAs($this->user(Role::CLIENTE, $client));
        $order = $this->order($client, 'VENTA');
        $draft = MerchandiseRequest::factory()->for($client)->create(['status' => MerchandiseRequest::STATUS_DRAFT]);

        foreach ([$order, $draft] as $entry) {
            $this->postJson(route('global-search.index'), ['q' => $entry->referenceCode()])
                ->assertOk()
                ->assertJsonCount(1, 'groups.0.results')
                ->assertJsonPath('groups.0.results.0.url', $this->orderUrl($entry));
        }

        $this->postJson(route('global-search.index'), ['q' => str_replace('BOR-', 'SOL-', $draft->referenceCode())])
            ->assertOk()->assertExactJson(['groups' => []]);
    }

    public function test_line_search_respects_tenant_links_and_interprets_wildcards_literally(): void
    {
        [$own, $other] = Client::factory()->count(2)->create()->all();
        $this->actingAs($this->user(Role::CLIENTE, $own));
        $order = $this->order($own, 'LOCAL');
        $foreign = $this->order($other, 'REMOTO');
        $matchingItem = Item::factory()->for($own)->create(['sku' => 'A%_!100', 'description' => 'Producto ficticio']);
        $foreignItem = Item::factory()->for($other)->create(['sku' => 'SKU-AJENO', 'description' => 'Texto ajeno']);
        $lookalike = Item::factory()->for($own)->create(['sku' => 'ABC!100']);
        $this->addLine($order, $matchingItem, 'LOTE-LOCAL');
        $this->addLine($order, $matchingItem, 'LOTE-LOCAL-2');
        $this->addLine($this->order($own, 'PARECIDO'), $lookalike, 'OTRO-LOTE');
        $this->addLine($foreign, $foreignItem, 'LOTE-LOCAL');
        $this->addLine($this->order($own, 'VINCULO-INCORRECTO'), $foreignItem, 'LOTE-INCORRECTO');

        foreach (['%_!', 'LOTE-LOCAL', 'Producto ficticio'] as $term) {
            $this->postJson(route('global-search.index'), ['q' => $term])
                ->assertOk()
                ->assertJsonCount(1, 'groups.0.results')
                ->assertJsonPath('groups.0.results.0.url', $this->orderUrl($order));
        }

        foreach (['SKU-AJENO', 'Texto ajeno', 'LOTE-INCORRECTO'] as $term) {
            $this->postJson(route('global-search.index'), ['q' => $term])
                ->assertOk()->assertExactJson(['groups' => []]);
        }
    }

    public function test_short_queries_do_not_read_orders_or_record_a_visit(): void
    {
        $this->actingAs($this->user(Role::ALMACEN));
        DB::enableQueryLog();
        DB::flushQueryLog();

        foreach ([[], ['q' => '  '], ['q' => 'A']] as $query) {
            $this->post(route('global-search.index'), $query)
                ->assertOk()->assertExactJson(['groups' => []]);
        }

        $this->assertOrderTableWasNotQueried();
        $this->assertDatabaseCount('user_section_metrics', 0);
    }

    public function test_invalid_parameters_are_rejected_even_without_accept_header(): void
    {
        $this->actingAs($this->user(Role::CLIENTE, Client::factory()->create()));

        foreach ([
            ['q' => ['REF']],
            ['q' => str_repeat('á', 101)],
            ['q' => "REF\x00TEST"],
            ['q' => 'REF', 'client_id' => 2],
            ['q' => 'REF', 'role' => 'superadmin'],
            ['q' => 'REF', 'limit' => 50],
            ['q' => 'REF', 'sort' => 'id'],
        ] as $query) {
            $this->post(route('global-search.index'), $query)
                ->assertUnprocessable()->assertJsonValidationErrors('q');
        }

        $this->postJson(route('global-search.index'), ['q' => str_repeat('á', 100)])
            ->assertOk()->assertExactJson(['groups' => []]);
    }

    public function test_search_requires_post_and_rejects_terms_in_the_url(): void
    {
        $this->actingAs($this->user(Role::ALMACEN));

        $this->getJson(route('global-search.index', ['q' => 'MARCADOR-FICTICIO']))
            ->assertMethodNotAllowed();
        $this->postJson(route('global-search.index', ['q' => 'MARCADOR-FICTICIO']))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('q');
    }

    public function test_database_failures_do_not_return_or_log_search_terms(): void
    {
        $this->actingAs($this->user(Role::ALMACEN));
        $marker = 'MARCADOR-SQL-FICTICIO';
        $this->mock(GlobalSearch::class)->shouldReceive('groups')->once()->andThrow(
            new QueryException('test', 'select ?', [$marker], new \RuntimeException('Forced fixture error'))
        );
        Log::spy();

        $response = $this->postJson(route('global-search.index'), ['q' => $marker])
            ->assertServiceUnavailable()
            ->assertExactJson(['message' => 'No se pudo completar la búsqueda.'])
            ->assertDontSee($marker);

        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
        Log::shouldHaveReceived('warning')->once()->with('Global search database query failed.');
        Log::shouldNotHaveReceived('error');
    }

    public function test_rate_limit_is_per_user_and_includes_retry_after(): void
    {
        $this->actingAs($this->user(Role::ALMACEN));
        $url = route('global-search.index');

        for ($i = 0; $i < 60; $i++) {
            $this->postJson($url)->assertOk();
        }

        $this->postJson($url)->assertTooManyRequests()->assertHeader('Retry-After');
        $this->actingAs($this->user(Role::ALMACEN))->postJson($url)->assertOk();
    }

    public function test_item_results_are_ranked_and_client_variants_require_own_visible_stock(): void
    {
        [$own, $other] = Client::factory()->count(2)->create()->all();
        $exact = Item::factory()->for($own)->create(['sku' => 'NEXO', 'description' => 'Artículo propio', 'lot' => 'VAR-01', 'lot_key' => 'VAR-01']);
        $partial = Item::factory()->for($own)->create(['sku' => 'A-NEXO', 'description' => 'Coincidencia parcial']);
        $foreign = Item::factory()->for($other)->create(['sku' => 'NEXO', 'description' => 'Artículo ajeno']);
        Item::factory()->for($own)->create(['sku' => 'NEXO-OCULTO', 'description' => 'Sin stock']);
        $this->pallet($exact, 'VAR-01');
        $this->pallet($partial, 'VAR-02');
        $this->pallet($foreign, 'VAR-01');

        foreach ([[$own, ['NEXO', 'A-NEXO']], [$other, ['NEXO']]] as [$client, $labels]) {
            $this->actingAs($this->user(Role::CLIENTE, $client));
            $results = $this->resultsFor('items', 'NEXO');
            $this->assertSame($labels, array_column($results, 'label'));
            $this->get($results[0]['url'])->assertOk();
        }

        $this->actingAs($this->user(Role::CLIENTE, $own));
        $this->assertStringContainsString('VAR-01', $this->resultsFor('items', 'NEXO')[0]['subtitle']);
        $this->assertSame([], $this->resultsFor('items', 'Artículo ajeno'));
        $this->assertSame([], $this->resultsFor('items', 'NEXO-OCULTO'));
        $this->assertSame([], $this->resultsFor('items', 'INEXISTENTE'));

        foreach (array_keys(self::internalRoles()) as $area) {
            [$role] = self::internalRoles()[$area];
            $this->actingAs($this->user($role));
            $results = $this->resultsFor('items', 'NEXO');
            $this->assertSame(['NEXO', 'NEXO', 'NEXO-OCULTO', 'A-NEXO'], array_column($results, 'label'));
            $this->get($results[0]['url'])->assertOk();
        }

        for ($i = 1; $i <= 6; $i++) {
            Item::factory()->for($own)->create(['sku' => 'NEXO-Z'.$i]);
        }
        $this->assertCount(5, $this->resultsFor('items', 'NEXO'));

        $this->actingAs($this->user(Role::CLIENTE));
        $this->postJson(route('global-search.index'), ['q' => 'NEXO'])->assertForbidden();
    }

    public function test_lots_are_deduplicated_and_ranked_after_the_client_scope(): void
    {
        [$own, $other] = Client::factory()->count(2)->create()->all();
        $a = Item::factory()->for($own)->create(['sku' => 'ITEM-PROPIO']);
        $b = Item::factory()->for($other)->create(['sku' => 'ITEM-AJENO']);
        $this->pallet($a, 'X-LOTE');
        $this->pallet($a, 'LOTE-A');
        $this->pallet($a, 'LOTE');
        $this->pallet($a, 'LOTE');
        $this->pallet($a, 'SIN LOTE');
        $this->pallet($a, 'NO LOTE');
        $this->pallet($b, 'LOTE');

        $this->actingAs($this->user(Role::CLIENTE, $own));
        $results = $this->resultsFor('lots', 'LOTE');
        $this->assertSame(['LOTE', 'LOTE-A', 'NO LOTE', 'X-LOTE'], array_column($results, 'label'));
        $this->assertSame(['ITEM-PROPIO'], array_values(array_unique(array_column($results, 'subtitle'))));
        $this->get($results[0]['url'])->assertOk();
        $this->assertCount(1, $this->resultsFor('lots', 'SIN LOTE'));
        $this->assertSame([], $this->resultsFor('lots', 'NO-EXISTE'));

        $this->actingAs($this->user(Role::CLIENTE, $other));
        $this->assertSame(['ITEM-AJENO'], array_column($this->resultsFor('lots', 'LOTE'), 'subtitle'));

        foreach (self::internalRoles() as [$role]) {
            $this->actingAs($this->user($role));
            $results = $this->resultsFor('lots', 'LOTE');
            $this->assertSame(['LOTE', 'LOTE', 'LOTE-A', 'NO LOTE', 'X-LOTE'], array_column($results, 'label'));
            $this->get($results[0]['url'])->assertOk();
        }

        $this->pallet($a, 'LOTE-B');
        $this->assertCount(5, $this->resultsFor('lots', 'LOTE'));
        $this->actingAs($this->user(Role::CLIENTE));
        $this->postJson(route('global-search.index'), ['q' => 'LOTE'])->assertForbidden();
    }

    public function test_location_results_are_for_internal_roles_and_active_warehouses_only(): void
    {
        [$own, $other] = Client::factory()->count(2)->create()->all();
        $a = Warehouse::factory()->for($own)->create(['name' => 'Nave Propia']);
        $b = Warehouse::factory()->for($other)->create(['name' => 'Nave Segunda']);
        $off = Warehouse::factory()->inactive()->create();
        Location::factory()->for($a)->create(['code' => 'RACK', 'name' => 'Principal']);
        Location::factory()->for($b)->create(['code' => 'RACK', 'name' => 'Segunda']);
        Location::factory()->for($a)->create(['code' => 'A-RACK', 'name' => 'Parcial']);
        Location::factory()->for($a)->create(['code' => 'CALLE 009', 'name' => 'Calle normalizada']);
        Location::factory()->for($a)->inactive()->create(['code' => 'RACK-INACTIVA']);
        Location::factory()->for($off)->create(['code' => 'RACK-NAVE-APAGADA']);

        foreach ([$own, $other] as $client) {
            $this->actingAs($this->user(Role::CLIENTE, $client));
            $this->assertSame([], $this->resultsFor('locations', 'RACK'));
            $this->get(route('locations.index'))->assertForbidden();
        }

        foreach (self::internalRoles() as [$role]) {
            $this->actingAs($this->user($role));
            $results = $this->resultsFor('locations', 'RACK');
            $this->assertSame(['RACK', 'RACK', 'A-RACK'], array_column($results, 'subtitle'));
            $this->assertStringContainsString('Nave Propia', $results[0]['label']);
            $this->get($results[0]['url'])->assertOk();
            $this->assertSame(['9'], array_column($this->resultsFor('locations', 'CALLE 009'), 'subtitle'));
        }

        for ($i = 1; $i <= 5; $i++) {
            Location::factory()->for($a)->create(['code' => 'RACK-'.$i]);
        }
        $this->assertCount(5, $this->resultsFor('locations', 'RACK'));
        $this->assertSame([], $this->resultsFor('locations', 'NO-EXISTE'));
        $this->actingAs($this->user(Role::CLIENTE));
        $this->postJson(route('global-search.index'), ['q' => 'RACK'])->assertForbidden();
    }

    public function test_location_result_from_previous_label_points_to_current_code(): void
    {
        $location = Location::factory()->create(['code' => 'PRU-CALLE-101']);
        LocationCodeAlias::remember($location, 'N23-CALLE-1');
        $this->actingAs($this->user(Role::SUPERADMIN));

        $results = $this->resultsFor('locations', 'n23-calle-1');
        $this->assertSame(['PRU-CALLE-101'], array_column($results, 'subtitle'));
        $this->assertStringContainsString('search=PRU-CALLE-101', $results[0]['url']);
    }

    public function test_client_directory_is_available_only_to_admin_roles(): void
    {
        $first = Client::factory()->create(['code' => 'DIR-A', 'name' => 'Directorio común']);
        $second = Client::factory()->create(['code' => 'DIR-B', 'name' => 'Otro directorio común']);
        Client::factory()->create(['code' => 'DIR-C', 'name' => 'Directorio común']);

        foreach ([$this->user(Role::CLIENTE, $first), $this->user(Role::CLIENTE, $second), $this->user(Role::ALMACEN)] as $user) {
            $this->actingAs($user);
            $this->assertSame([], $this->resultsFor('clients', 'Directorio común'));
            $this->get(route('clients.index'))->assertForbidden();
        }

        foreach ([Role::ADMINISTRACION, Role::SUPERADMIN] as $role) {
            $this->actingAs($this->user($role));
            $results = $this->resultsFor('clients', 'Directorio común');
            $this->assertSame(['DIR-A', 'DIR-C', 'DIR-B'], array_column($results, 'subtitle'));
            $this->get($results[0]['url'])->assertOk();
            $this->assertSame(['DIR-B'], array_column($this->resultsFor('clients', 'DIR-B'), 'subtitle'));
            $this->assertSame([], $this->resultsFor('clients', 'SINCOINCIDENCIA'));
        }

        for ($i = 1; $i <= 5; $i++) {
            Client::factory()->create(['code' => 'DIR-Z'.$i, 'name' => 'Directorio '.$i]);
        }
        $this->assertCount(5, $this->resultsFor('clients', 'DIR-'));
        $this->actingAs($this->user(Role::CLIENTE));
        $this->postJson(route('global-search.index'), ['q' => 'Directorio común'])->assertForbidden();
    }

    public function test_documents_are_scoped_ranked_and_link_only_to_authorized_destinations(): void
    {
        Storage::fake('local');
        Storage::fake('public');
        [$own, $other] = Client::factory()->count(2)->create()->all();
        $first = $this->receiptWithDocument($own, 'DOC-COMUN');
        $second = $this->receiptWithDocument($other, 'DOC-COMUN');
        $partial = $this->receiptWithDocument($own, 'A-DOC-COMUN');
        GoodsReceipt::factory()->for($own)->create(['external_document_number' => 'DOC-SIN-ADJUNTO']);
        GoodsReceipt::factory()->for($own)->create([
            'external_document_number' => 'DOC-AUSENTE', 'document_path' => 'goods-receipts/ausente.pdf',
        ]);

        $sentA = $this->dispatchWithDocument($own, 'SAL-ALFA', 'DOC-COMUN');
        $sentB = $this->dispatchWithDocument($other, 'SAL-BETA', 'DOC-COMUN');
        $this->dispatchWithDocument($own, 'SAL-BORRADOR', 'DOC-COMUN', GoodsDispatch::STATUS_DRAFT);
        $invalid = GoodsDispatch::factory()->for($own)->create([
            'dispatch_number' => 'SAL-SIN-CARGA', 'status' => GoodsDispatch::STATUS_SENT,
        ]);
        $zero = $this->dispatchWithDocument($own, 'SAL-CERO', 'DOC-NULO');
        $zero->lines()->update(['loaded_pallets' => 0]);
        $badLink = $this->dispatchWithDocument($own, 'SAL-CRUZADA', 'DOC-CRUZADO');
        $badLink->update(['merchandise_request_id' => $this->order($other, 'DOC-CRUZADO')->id]);

        foreach ([[$own, $first, $second, $sentA], [$other, $second, $first, $sentB]] as [$client, $receipt, $foreign, $dispatch]) {
            $this->actingAs($this->user(Role::CLIENTE, $client));
            $receipts = [$receipt];
            if ($client->is($own)) {
                $receipts[] = $partial;
            }

            $results = $this->resultsFor('documents', 'DOC-COMUN');
            $expected = [
                route('client-goods-receipts.download', $receipts[0], absolute: false),
                route('client-goods-receipts.dispatches.download', $dispatch, absolute: false),
            ];
            if (isset($receipts[1])) {
                $expected[] = route('client-goods-receipts.download', $receipts[1], absolute: false);
            }
            $this->assertSame($expected, array_column($results, 'url'));
            $this->assertSame(['label', 'subtitle', 'url'], array_keys($results[0]));
            $this->get($expected[0])->assertOk()->assertHeader('content-type', 'application/pdf');
            $this->get($expected[1])->assertOk()->assertHeader('content-type', 'application/pdf');
            $this->get(route('client-goods-receipts.download', $foreign))->assertForbidden();
        }

        $this->actingAs($this->user(Role::CLIENTE, $own));
        foreach (['DOC-SIN-ADJUNTO', 'DOC-AUSENTE', 'SAL-BORRADOR', $invalid->dispatch_number, $zero->dispatch_number, $badLink->dispatch_number, 'SINCOINCIDENCIA'] as $term) {
            $this->assertSame([], $this->resultsFor('documents', $term));
        }
        $this->get(route('client-goods-receipts.dispatches.download', $sentB))->assertForbidden();

        foreach (self::internalRoles() as [$role]) {
            $this->actingAs($this->user($role));
            $results = $this->resultsFor('documents', 'DOC-COMUN');
            $this->assertCount(5, $results);
            $this->assertContains(route('dispatches.show', $sentA, absolute: false), array_column($results, 'url'));
            $this->assertContains(route('dispatches.show', $sentB, absolute: false), array_column($results, 'url'));
            $this->get(route('goods-receipts.show', $first))->assertOk();
            $this->get(route('dispatches.show', $sentA))->assertOk();
        }

        $this->receiptWithDocument($own, 'DOC-COMUN-Z');
        $this->assertCount(5, $this->resultsFor('documents', 'DOC-COMUN'));
        $this->actingAs($this->user(Role::CLIENTE));
        $this->postJson(route('global-search.index'), ['q' => 'DOC-COMUN'])->assertForbidden();
    }

    private function receiptWithDocument(Client $client, string $reference): GoodsReceipt
    {
        $path = 'goods-receipts/'.$client->id.'-'.$reference.'.pdf';
        Storage::disk('local')->put($path, '%PDF-1.4 synthetic');

        return GoodsReceipt::factory()->for($client)->create([
            'external_document_number' => $reference,
            'document_path' => $path,
            'document_original_name' => 'original-privado.pdf',
        ]);
    }

    private function dispatchWithDocument(Client $client, string $number, string $reference, string $status = GoodsDispatch::STATUS_SENT): GoodsDispatch
    {
        $dispatch = GoodsDispatch::factory()->for($client)->for($this->order($client, $reference))->create([
            'dispatch_number' => $number,
            'status' => $status,
        ]);
        $item = Item::factory()->for($client)->create();
        GoodsDispatchLine::factory()->for($dispatch, 'dispatch')->for($item)->create([
            'loaded_pallets' => 1,
            'confirmed_at' => now(),
        ]);

        return $dispatch;
    }

    private function resultsFor(string $key, string $term): array
    {
        $response = $this->postJson(route('global-search.index'), ['q' => $term])->assertOk();

        return collect($response->json('groups'))->firstWhere('key', $key)['results'] ?? [];
    }

    private function pallet(Item $item, string $lot): StockPallet
    {
        return StockPallet::factory()->for($item)->create(['client_id' => $item->client_id, 'lot' => $lot]);
    }

    private function user(string $role, ?Client $client = null, bool $active = true): User
    {
        return User::factory()
            ->withRole(Role::query()->where('slug', $role)->firstOrFail())
            ->create(['client_id' => $client?->id, 'active' => $active]);
    }

    private function order(Client $client, string $reference): MerchandiseRequest
    {
        return MerchandiseRequest::factory()->for($client)->create([
            'delivery_reference' => $reference,
            'notes' => 'Nota interna ficticia',
        ]);
    }

    private function addLine(MerchandiseRequest $order, Item $item, string $lot): void
    {
        MerchandiseRequestLine::factory()->for($order)->for($item)->create(['lot' => $lot]);
    }

    private function orderUrl(MerchandiseRequest $order): string
    {
        return route('merchandise-requests.show', $order, absolute: false);
    }

    private function assertOrderTableWasNotQueried(): void
    {
        $this->assertFalse(collect(DB::getQueryLog())->contains(
            fn (array $entry): bool => str_contains($entry['query'], 'merchandise_requests')
        ));
        DB::disableQueryLog();
    }
}
