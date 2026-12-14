<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\Item;
use App\Models\Role;
use App\Models\StockPallet;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ItemCatalogTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->seed(RoleSeeder::class);
    }

    public function test_optional_catalog_fields_and_codes_are_saved_and_searchable(): void
    {
        $client = Client::factory()->create();
        $legacy = Item::factory()->for($client)->create(['sku' => 'LEGACY']);
        $this->assertNull($legacy->catalog);
        $this->assertTrue($legacy->codes->isEmpty());

        $this->actingAs($this->user(Role::ALMACEN))->post(route('items.store'), $this->payload($client) + [
            'item_catalog_form' => '1',
            'catalog' => [
                'family' => 'Familia ficticia',
                'requirements' => 'Mantener en posición vertical',
                'net_weight_kg' => '0.625',
                'gross_weight_kg' => '0.750',
                'length_mm' => '120',
                'width_mm' => '100',
                'height_mm' => '80',
                'packages' => [
                    ['name' => 'Caja distribución', 'units_per_box' => '12', 'boxes_per_pallet' => '20'],
                    ['name' => 'Caja muestras', 'units_per_box' => '4'],
                ],
            ],
            'codes' => [
                ['value' => 'ALIAS-UNO', 'kind' => 'reference'],
                ['value' => 'ALIAS-DOS', 'kind' => 'reference'],
                ['value' => '00012345600012', 'kind' => 'barcode', 'packaging' => 'Caja muestras'],
                ['value' => '00123457', 'kind' => 'ean', 'variant' => 'Azul', 'packaging' => 'Caja distribución'],
            ],
        ])->assertRedirect(route('items.index'))->assertSessionHasNoErrors();

        $item = Item::query()->where('sku', 'U032')->sole();
        $this->assertSame(240, $item->catalog['packages'][0]['units_per_pallet']);
        $this->assertArrayNotHasKey('units_per_pallet', $item->catalog['packages'][1]);
        $this->assertSame('Familia ficticia', $item->catalog['family']);
        $this->assertSame('0.625', $item->catalog['net_weight_kg']);
        $this->assertSame(['ALIAS-UNO', 'ALIAS-DOS', '00012345600012', '00123457'], $item->codes->pluck('value')->all());
        $this->get(route('items.edit', $item))->assertOk()
            ->assertSeeText('Pesos y dimensiones')
            ->assertSeeText('Familia y requisitos')
            ->assertSee('00123457')
            ->assertSee('Caja distribución');
        foreach (['ALIAS-DOS', '00012345600012', '00123457'] as $term) {
            $this->get(route('items.index', ['search' => $term, 'client_id' => $client->id]))
                ->assertOk()->assertSee('U032')->assertDontSee('LEGACY');
        }

        $results = $this->itemResults('00123457');
        $this->assertSame(['U032'], array_column($results, 'label'));
        $this->assertStringContainsString('00123457 · Azul · Caja distribución', $results[0]['subtitle']);

        $this->put(route('items.update', $item), $this->payload($client))->assertSessionHasNoErrors();
        $this->assertCount(4, $item->fresh()->codes);
        $this->assertSame(240, $item->fresh()->catalog['packages'][0]['units_per_pallet']);

        $this->put(route('items.update', $item), $this->payload($client) + ['item_catalog_form' => '1'])
            ->assertSessionHasNoErrors();
        $this->assertTrue($item->fresh()->codes->isEmpty());
        $this->assertArrayNotHasKey('packages', $item->fresh()->catalog);
    }

    public function test_bad_conversions_codes_and_packaging_links_are_rejected_atomically(): void
    {
        $client = Client::factory()->create();
        $this->actingAs($this->user(Role::ADMINISTRACION));
        $this->postJson(route('items.store'), $this->payload($client) + [
            'catalog' => ['packages' => [['name' => 'Caja', 'units_per_box' => 12, 'boxes_per_pallet' => 30, 'units_per_pallet' => 350]]],
            'codes' => [['value' => '00123458', 'kind' => 'ean']],
        ])->assertUnprocessable()->assertJsonValidationErrors(['catalog.packages.0.units_per_pallet', 'codes.0.value']);

        $this->postJson(route('items.store'), $this->payload($client) + [
            'codes' => [['value' => 'REPETIDO', 'kind' => 'reference'], ['value' => 'repetido', 'kind' => 'barcode']],
        ])->assertUnprocessable()->assertJsonValidationErrors('codes.1.value');

        $this->postJson(route('items.store'), $this->payload($client) + [
            'codes' => [['value' => '007-X', 'kind' => 'barcode', 'packaging' => 'Caja sin definir']],
        ])->assertUnprocessable()->assertJsonValidationErrors('codes.0.packaging');

        $this->postJson(route('items.store'), $this->payload($client) + [
            'catalog' => ['net_weight_kg' => 3, 'gross_weight_kg' => 2],
        ])->assertUnprocessable()->assertJsonValidationErrors('catalog.gross_weight_kg');

        $this->assertDatabaseCount('items', 0);
        $this->assertDatabaseCount('item_codes', 0);
    }

    public function test_catalog_codes_are_unique_per_client_and_client_search_remains_scoped(): void
    {
        $own = Client::factory()->create();
        $other = Client::factory()->create();
        $this->actingAs($this->user(Role::ADMINISTRACION));
        $code = ['codes' => [['value' => '00123457', 'kind' => 'ean']]];
        $this->post(route('items.store'), $this->payload($own, 'SKU-PROPIO') + $code)->assertSessionHasNoErrors();
        $this->post(route('items.store'), $this->payload($other, 'SKU-AJENO') + $code)->assertSessionHasNoErrors();
        $this->postJson(route('items.store'), $this->payload($own) + $code)
            ->assertUnprocessable()->assertJsonValidationErrors('codes.0.value');
        $this->postJson(route('items.store'), $this->payload($own, '00123457'))
            ->assertUnprocessable()->assertJsonValidationErrors('sku');
        $this->postJson(route('items.store'), $this->payload($own) + ['codes' => [['value' => 'sku-propio', 'kind' => 'reference']]])
            ->assertUnprocessable()->assertJsonValidationErrors('codes.0.value');

        foreach (Item::all() as $item) {
            StockPallet::factory()->for($item)->create(['client_id' => $item->client_id]);
        }

        $ownItem = Item::query()->where('sku', 'SKU-PROPIO')->sole();
        $this->actingAs($this->user(Role::CLIENTE, $own));
        $this->get(route('items.edit', $ownItem))->assertForbidden();
        $this->putJson(route('items.update', $ownItem), $this->payload($own))->assertForbidden();
        $this->assertSame(['SKU-PROPIO'], array_column($this->itemResults('00123457'), 'label'));
        $this->getJson(route('ajax.items', ['q' => '00123457', 'client_id' => $other->id]))
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.sku', 'SKU-PROPIO');
        $this->getJson(route('ajax.stock-variants', ['q' => '00123457', 'client_id' => $other->id]))
            ->assertOk()->assertJsonPath('data.0.sku', 'SKU-PROPIO')->assertJsonMissing(['sku' => 'SKU-AJENO']);
    }

    private function user(string $role, ?Client $client = null): User
    {
        return User::factory()->create([
            'role_id' => Role::query()->where('slug', $role)->valueOrFail('id'),
            'client_id' => $client?->id,
        ]);
    }

    private function payload(Client $client, string $sku = 'U032'): array
    {
        return [
            'client_id' => $client->id,
            'sku' => $sku,
            'description' => 'Artículo ficticio',
            'units_per_pallet' => 100,
            'status' => Item::STATUS_ACTIVE,
        ];
    }

    private function itemResults(string $query): array
    {
        $response = $this->postJson(route('global-search.index'), ['q' => $query])->assertOk();

        return collect($response->json('groups'))->firstWhere('key', 'items')['results'] ?? [];
    }
}
