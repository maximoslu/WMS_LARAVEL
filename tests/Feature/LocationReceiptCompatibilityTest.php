<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\GoodsReceipt;
use App\Models\GoodsReceiptLine;
use App\Models\InventoryMovement;
use App\Models\Item;
use App\Models\Location;
use App\Models\LocationCapacitySetting;
use App\Models\OperationalTaskScope;
use App\Models\ReceiptQuarantineCase;
use App\Models\Role;
use App\Models\StockPallet;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\GoodsReceipts\GoodsReceiptConfirmationService;
use App\Services\GoodsReceipts\ReceiptQuarantine;
use App\Services\Locations\Eligibility\LocationAccreditation;
use App\Services\Locations\Eligibility\LocationEligibility;
use App\Services\Locations\Eligibility\LocationMeasures;
use App\Services\Locations\Eligibility\RecordedLocationStock;
use App\Services\Stock\StockAvailability;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

final class LocationReceiptCompatibilityTest extends TestCase
{
    use RefreshDatabase;

    public function test_receipt_confirmation_rolls_back_if_two_lines_together_exceed_the_capacity(): void
    {
        $client = Client::factory()->create();
        $warehouse = Warehouse::factory()->for($client)->create();
        $location = Location::factory()->for($warehouse)->create();
        $item = Item::factory()->for($client)->create(['units_per_pallet' => 100]);
        $actor = User::factory()->create();
        $receipt = GoodsReceipt::factory()->for($client)->create(['notify_on_confirmation' => false]);
        $lines = collect(['C1-A', 'C1-B'])->map(fn (string $lot) => GoodsReceiptLine::factory()
            ->for($receipt)->for($item)->for($location)->create([
                'sku' => $item->sku, 'description' => $item->description, 'lot' => $lot,
                'quantity_units' => 60, 'units_per_pallet' => 100, 'pallet_count' => 0, 'pico_units' => 60,
            ]));
        LocationCapacitySetting::query()->create([
            'location_id' => $location->id, 'version' => 1,
            'facts' => ['product_units' => ['status' => 'accredited', 'value' => 100]],
        ]);

        try {
            app(GoodsReceiptConfirmationService::class)->confirm($receipt, $actor);
            $this->fail('La segunda línea superaba la capacidad residual.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('goods_receipt', $exception->errors());
        }

        $this->assertNull($receipt->fresh()->stock_applied_at);
        $this->assertDatabaseCount('stock_pallets', 0);
        $this->assertDatabaseCount('inventory_movements', 0);

        $lines->last()->update(['quantity_units' => 40, 'pico_units' => 40]);
        app(GoodsReceiptConfirmationService::class)->confirm($receipt->fresh(), $actor);
        $this->assertNotNull($receipt->fresh()->stock_applied_at);
        $this->assertSame(100, (int) $location->stockPallets()->sum('quantity_units'));
        $this->assertDatabaseCount('inventory_movements', 2);
    }

    public function test_a_calculated_pallet_count_cannot_replace_the_measurement_of_logistic_places(): void
    {
        $client = Client::factory()->create();
        $location = Location::factory()->for(Warehouse::factory()->for($client))->create();
        $item = Item::factory()->for($client)->create(['units_per_pallet' => 100]);
        $actor = User::factory()->create();
        $receipt = GoodsReceipt::factory()->for($client)->create(['notify_on_confirmation' => false]);
        GoodsReceiptLine::factory()->for($receipt)->for($item)->for($location)->create([
            'sku' => $item->sku, 'description' => $item->description, 'lot' => 'C1-SIN-MATRICULA',
            'quantity_units' => 100, 'units_per_pallet' => 100, 'pallet_count' => 1, 'pico_units' => null,
        ]);
        LocationCapacitySetting::query()->create([
            'location_id' => $location->id, 'version' => 1,
            'facts' => ['logistic_units' => ['status' => 'accredited', 'value' => 1]],
        ]);

        try {
            app(GoodsReceiptConfirmationService::class)->confirm($receipt, $actor);
            $this->fail('El cálculo de palés no acredita las plazas de la carga.');
        } catch (ValidationException $exception) {
            $this->assertStringContainsString('plazas logísticas', $exception->errors()['goods_receipt'][0]);
        }

        $this->assertNull($receipt->fresh()->stock_applied_at);
        $this->assertDatabaseCount('stock_pallets', 0);
        $this->assertDatabaseCount('inventory_movements', 0);
    }

    public function test_a_held_receipt_occupies_capacity_even_when_unavailable_and_release_does_not_free_it(): void
    {
        $this->seed(RoleSeeder::class);
        Storage::fake('local');

        $client = Client::factory()->create();
        $warehouse = Warehouse::factory()->for($client)->create(['code' => 'NAVE-U054', 'name' => 'Nave de prueba']);
        $location = Location::factory()->for($warehouse)->create(['code' => '7', 'name' => 'Calle 7']);
        $item = Item::factory()->for($client)->create(['units_per_pallet' => 100, 'catalog' => ['family' => 'F01']]);
        $actor = User::factory()->create(['role_id' => Role::query()->where('slug', Role::ADMINISTRACION)->valueOrFail('id')]);
        OperationalTaskScope::query()->create([
            'client_id' => $client->id, 'warehouse_id' => $warehouse->id, 'user_id' => $actor->id, 'enabled' => true,
        ]);
        $receipt = GoodsReceipt::factory()->for($client)->create();
        $line = GoodsReceiptLine::factory()->for($receipt)->for($item)->for($location)->create([
            'sku' => $item->sku, 'description' => $item->description, 'quantity_units' => 5,
            'units_per_pallet' => 100, 'pallet_count' => 0, 'pico_units' => 5, 'lot' => 'RECEPCION-U054',
        ]);

        $accredited = fn (mixed $value): array => [
            'status' => 'accredited', 'value' => $value, 'source' => 'Ensayo sintético',
            'date' => now()->toDateString(), 'accredited_by' => $actor->id,
        ];
        $notApplicable = ['status' => 'not_applicable', 'source' => 'Ensayo sintético', 'date' => now()->toDateString(), 'accredited_by' => $actor->id];
        LocationCapacitySetting::query()->create([
            'location_id' => $location->id,
            'version' => 1,
            'facts' => [
                'type' => $accredited('estanteria'), 'use' => $accredited('available'),
                'families' => $accredited(['F01']), 'clients' => $accredited([$client->id]),
                'product_units' => $accredited(5), 'logistic_units' => $notApplicable,
                'weight_g' => $notApplicable, 'volume_cm3' => $notApplicable, 'dimensions' => $notApplicable,
            ],
        ]);

        $quarantine = app(ReceiptQuarantine::class);
        $case = $quarantine->record(
            $actor, $receipt, $line, 5, 'Daño de ensayo',
            UploadedFile::fake()->createWithContent('ensayo.pdf', "%PDF-1.4\n% Evidencia ficticia\n"), (string) Str::uuid(),
        );
        $eligibility = app(LocationEligibility::class);
        $accreditation = app(LocationAccreditation::class);
        $stock = app(RecordedLocationStock::class);
        $decide = fn (bool $reconciled): array => $eligibility->proposals(
            $client->id, $warehouse->id, [$location->id], ['estanteria'], 'F01', new LocationMeasures(['product_units' => 1]),
            $accreditation->reader(fn (Location $destination, bool $currentRead): LocationMeasures => $reconciled
                ? new LocationMeasures(['product_units' => $stock->positiveProductUnits($destination, $currentRead)])
                : new LocationMeasures),
        )[$location->id];

        self::assertSame(ReceiptQuarantineCase::PENDING, $case->status);
        self::assertSame(0, $stock->positiveProductUnits($location, false));
        self::assertSame('review', $decide(false)['status']);

        app(GoodsReceiptConfirmationService::class)->confirm($receipt, $actor);
        $case->refresh();
        self::assertSame(ReceiptQuarantineCase::HELD, $case->status);
        $batch = StockPallet::query()->with('location.warehouse')->findOrFail($case->stock_pallet_id);
        self::assertSame('Nave de prueba - Calle 7', $batch->fullLocationLabel());
        self::assertSame(0, app(StockAvailability::class)->forBatches(collect([$batch]))->sum('available'));
        self::assertSame(5, $stock->positiveProductUnits($location, false));
        self::assertSame('insufficient_capacity', $decide(true)['reason']);

        $quarantine->release($actor, $receipt, $case, 'Conforme tras inspección ficticia', (string) Str::uuid());
        self::assertSame(ReceiptQuarantineCase::RELEASED, $case->fresh()->status);
        self::assertSame(5, app(StockAvailability::class)->forBatches(collect([$batch->fresh()]))->sum('available'));
        self::assertSame(5, $stock->positiveProductUnits($location, false));
        self::assertSame('insufficient_capacity', $decide(true)['reason']);
        $this->assertDatabaseHas('inventory_movements', [
            'stock_pallet_id' => $batch->id, 'movement_type' => InventoryMovement::UNBLOCK, 'units_delta' => 0,
        ]);
    }
}
