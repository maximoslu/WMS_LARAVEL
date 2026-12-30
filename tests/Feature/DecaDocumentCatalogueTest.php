<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\DecaDocument;
use App\Models\GoodsDispatch;
use App\Models\InventoryMovement;
use App\Models\OperationalTaskScope;
use App\Models\Role;
use App\Models\User;
use App\Models\Warehouse;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class DecaDocumentCatalogueTest extends TestCase
{
    use RefreshDatabase;

    private const PDF = '%PDF-1.4 fixture INC-006';

    private const ADDRESS = 'Avenida Ficticia del Transporte número 15 y parada de control número 29, '
        .'Bloque interior y puerta que deben permanecer en el documento oficial, 50290 Épila, Zaragoza';

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        $this->seed(RoleSeeder::class);
        Storage::fake('local');
    }

    public function test_list_filters_linked_and_manual_documents_without_altering_addresses_or_downloads(): void
    {
        $root = $this->operator(Role::SUPERADMIN);
        $client = Client::factory()->create(['name' => 'Cliente DECA ficticio']);
        $warehouse = Warehouse::factory()->for($client)->create(['name' => 'Origen DECA ficticio']);
        $unused = Warehouse::factory()->create(['name' => 'Nave sin evidencia DECA']);
        $linked = $this->document($root, 'DECA-2026-01KEXTRA0ABCDEFGHIJ123456789', '2030-01-21',
            ['dispatch_number' => 'SAL-CAMPAÑA-FICTICIA-2026-00000123', 'tractor_plate' => '1111 ABC']);
        $dispatch = $this->dispatch($client, $linked, $warehouse);
        $manual = $this->document($root, 'DECA-FICTICIO-MANUAL', '2030-01-22');
        $this->document($root, 'DECA-FICTICIO-DICIEMBRE', '2029-12-28');

        $this->actingAs($root)->get(route('deca.documents'))
            ->assertOk()->assertSeeInOrder([$manual->number, $linked->number])
            ->assertSee($linked->snapshot['dispatch_number'])->assertSee('Épila')
            ->assertDontSee('Bloque interior y puerta')
            ->assertSee($warehouse->name)->assertDontSee($unused->name)
            ->assertSee(route('dispatches.show', $dispatch))->assertSee(route('deca.download', $linked));

        $this->get(route('deca.documents', [
            'from' => '2030-01-21', 'to' => '2030-01-21', 'client_id' => $client->id, 'warehouse_id' => $warehouse->id,
            'reference' => $linked->snapshot['dispatch_number'], 'plate' => 'abc', 'carrier' => 'Transporte ficticio',
        ]))->assertOk()->assertSee($linked->number)->assertDontSee($manual->number);
        $this->get(route('deca.documents', ['reference' => $dispatch->dispatchNumber()]))
            ->assertOk()->assertSee($linked->number);
        $this->get(route('deca.documents', ['from' => '2030-01-22', 'to' => '2030-01-22']))
            ->assertOk()->assertSee($manual->number)->assertDontSee($linked->number);
        $this->get(route('deca.documents', ['warehouse_id' => $unused->id]))
            ->assertOk()->assertDontSee($manual->number)->assertDontSee($linked->number);
        $this->get(route('deca.show', $linked))->assertOk()->assertSee(self::ADDRESS);
        $this->get(route('deca.download', $linked))->assertOk()->assertContent(self::PDF);
        $this->assertSame(self::ADDRESS, $linked->fresh()->snapshot['origin']);
        $this->assertSame(hash('sha256', self::PDF), $linked->fresh()->pdf_sha256);
    }

    public function test_private_documents_and_filter_options_respect_client_and_explicit_warehouse_grants(): void
    {
        $root = $this->operator(Role::SUPERADMIN);
        $client = Client::factory()->create(['name' => 'Cliente DECA autorizado']);
        $otherClient = Client::factory()->create(['name' => 'Cliente DECA ajeno']);
        $warehouse = Warehouse::factory()->for($client)->create(['name' => 'Nave DECA concedida', 'code' => 'INC006-A']);
        $otherWarehouse = Warehouse::factory()->for($client)->create(['name' => 'Nave DECA revocada', 'code' => 'INC006-B']);
        $foreignWarehouse = Warehouse::factory()->for($otherClient)->create(['name' => 'Nave DECA ajena']);
        $own = $this->document($root, 'DECA-DOC-AUTORIZADO', '2030-01-21');
        $outsideScope = $this->document($root, 'DECA-DOC-FUERA-NAVE', '2030-01-21');
        $foreign = $this->document($root, 'DECA-DOC-AJENO', '2030-01-21');
        $this->dispatch($client, $own, $warehouse);
        $this->dispatch($client, $outsideScope, $otherWarehouse);
        $this->dispatch($otherClient, $foreign, $foreignWarehouse);

        $limited = $this->operator(Role::ALMACEN, $client);
        $ownManual = $this->document($limited, 'DECA-MANUAL-PROPIO', '2030-01-21');
        $foreignManual = $this->document($root, 'DECA-MANUAL-AJENO', '2030-01-21');

        $this->actingAs($limited)->get(route('deca.documents'))
            ->assertOk()->assertSee($own->number)->assertSee($outsideScope->number)
            ->assertSee($ownManual->number)->assertDontSee($foreignManual->number)
            ->assertDontSee($foreign->number)->assertDontSee($otherClient->name)->assertDontSee($foreignWarehouse->name);
        $this->get(route('deca.show', $foreign))->assertNotFound();
        $this->get(route('deca.download', $foreign))->assertNotFound();
        $this->get(route('deca.download', $own))->assertOk();

        OperationalTaskScope::query()->create([
            'user_id' => $limited->id, 'client_id' => $client->id, 'warehouse_id' => $warehouse->id, 'enabled' => true,
        ]);
        OperationalTaskScope::query()->create([
            'user_id' => $limited->id, 'client_id' => $client->id, 'warehouse_id' => $otherWarehouse->id, 'enabled' => false,
        ]);

        $this->get(route('deca.documents'))
            ->assertOk()->assertSee($own->number)->assertSee($ownManual->number)->assertSee($warehouse->name)
            ->assertDontSee($outsideScope->number)->assertDontSee($otherWarehouse->name);
        $this->get(route('deca.documents', ['client_id' => $otherClient->id, 'warehouse_id' => $foreignWarehouse->id]))
            ->assertOk()->assertSee('No hay documentos para estos filtros.')->assertDontSee($foreign->number);
        $this->get(route('deca.show', $outsideScope))->assertNotFound();
        $this->get(route('deca.download', $outsideScope))->assertNotFound();
        $this->get(route('deca.public-download', ['token' => $outsideScope->public_token]))
            ->assertOk()->assertContent(self::PDF);
    }

    public function test_document_search_preserves_filters_across_pages(): void
    {
        $root = $this->operator(Role::SUPERADMIN);
        foreach (range(1, 21) as $index) {
            $this->document($root, 'DECA-PAGINA-'.str_pad((string) $index, 2, '0', STR_PAD_LEFT), '2030-01-22');
        }
        $this->document($root, 'DECA-OTRO', '2030-01-22');

        $first = $this->actingAs($root)->get(route('deca.documents', ['reference' => 'DECA-PAGINA-']));
        $first->assertOk()->assertSee('DECA-PAGINA-21')->assertDontSee('DECA-PAGINA-01')->assertDontSee('DECA-OTRO');
        $this->assertStringContainsString('reference=DECA-PAGINA-', $first->viewData('documents')->nextPageUrl());
        $this->get(route('deca.documents', ['reference' => 'DECA-PAGINA-', 'page' => 2]))
            ->assertOk()->assertSee('DECA-PAGINA-01')->assertDontSee('DECA-PAGINA-21');
    }

    private function operator(string $role, ?Client $client = null): User
    {
        return User::factory()->withRole(Role::whereSlug($role)->firstOrFail())->create(['client_id' => $client?->id]);
    }

    private function document(User $owner, string $number, string $date, array $extra = []): DecaDocument
    {
        $path = "deca/inc006/{$number}.pdf";
        Storage::disk('local')->put($path, self::PDF);
        $token = bin2hex(random_bytes(32));

        return DecaDocument::query()->create([
            'number' => $number,
            'created_by' => $owner->id,
            'submission_key' => (string) Str::uuid(),
            'carrier_key' => 'external',
            'transport_date' => $date,
            'snapshot' => $extra + [
                'carrier' => ['name' => 'Transporte ficticio'],
                'tractor_plate' => '2222 LAB',
                'shipper_name' => 'Cargador ficticio',
                'origin' => self::ADDRESS,
                'destination' => 'Destino ficticio, 28001 Madrid',
                'goods' => 'Mercancía ficticia',
                'weight_kg' => 50,
            ],
            'public_token' => $token,
            'public_url' => 'https://example.test/documentos/deca/'.$token.'.pdf',
            'pdf_path' => $path,
            'pdf_sha256' => hash('sha256', self::PDF),
            'pdf_size' => strlen(self::PDF),
            'issued_at' => now(),
            'retain_until' => now()->addYear(),
        ]);
    }

    private function dispatch(Client $client, DecaDocument $document, Warehouse $warehouse): GoodsDispatch
    {
        $dispatch = GoodsDispatch::factory()->for($client)->create([
            'status' => GoodsDispatch::STATUS_SENT, 'sent_at' => now(),
            'deca_document_id' => $document->id,
        ]);
        InventoryMovement::query()->create([
            'uuid' => (string) Str::uuid(), 'correlation_id' => (string) Str::uuid(),
            'idempotency_key' => 'inc006-deca-'.$dispatch->id,
            'client_id' => $client->id, 'source_type' => $dispatch->getMorphClass(), 'source_id' => $dispatch->id,
            'movement_type' => InventoryMovement::DISPATCH, 'units_delta' => -5,
            'from_warehouse_id' => $warehouse->id, 'effective_at' => now(), 'recorded_at' => now(),
        ]);

        return $dispatch;
    }
}
