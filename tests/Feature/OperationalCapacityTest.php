<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\Item;
use App\Models\Location;
use App\Models\LocationCapacitySetting;
use App\Models\StockPallet;
use App\Models\Warehouse;
use App\Services\Locations\Eligibility\LocationCapacityLock;
use App\Services\Locations\Eligibility\OperationalCapacity;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class OperationalCapacityTest extends TestCase
{
    use RefreshDatabase;

    public function test_snapshot_reports_registered_stock_coverage_and_partial_totals_by_warehouse_zone_and_aisle(): void
    {
        $warehouse = Warehouse::factory()->create(['active' => true]);
        $empty = $this->location($warehouse, 'A-01');
        $partial = $this->location($warehouse, 'A-02');
        $full = $this->location($warehouse, 'A-03', ['aisle' => 'B']);
        $pending = $this->location($warehouse, 'A-04');
        $inactive = $this->location($warehouse, 'A-05', ['active' => false]);
        foreach ([$empty, $partial, $full] as $location) {
            $this->accredit($location, ['product_units' => $this->fact(100)]);
        }

        $item = Item::factory()->create(['units_per_pallet' => 0]);
        $this->stock($item, $partial, 80);
        $this->stock($item, $full, 100);
        $this->stock($item, $pending, 4);
        $capacity = app(OperationalCapacity::class)->snapshot($warehouse);
        $rows = $capacity['locations'];

        $this->assertSame('available', $rows[$empty->id]['status']);
        $this->assertSame(0, $rows[$empty->id]['percent']);
        $this->assertSame('attention', $rows[$partial->id]['status']);
        $this->assertSame(20, $rows[$partial->id]['metrics']['product_units']['available']);
        $this->assertSame('full', $rows[$full->id]['status']);
        $this->assertSame('pending', $rows[$pending->id]['status']);
        $this->assertSame(4, $rows[$pending->id]['metrics']['product_units']['occupied']);
        $this->assertNull($rows[$pending->id]['metrics']['product_units']['available']);
        $this->assertSame('Inactiva', $rows[$inactive->id]['label']);
        $this->assertSame(['total' => 300, 'occupied' => 180, 'available' => 120, 'configured_count' => 3, 'complete_count' => 3, 'applicable_count' => 5],
            $capacity['warehouse']['metrics']['product_units']);
        $this->assertSame(300, $capacity['zones'][0]['metrics']['product_units']['total']);
        $this->assertSame(120, $capacity['aisles'][0]['metrics']['product_units']['available']);
        $this->assertSame(0, $capacity['aisles'][1]['metrics']['product_units']['available']);
    }

    public function test_recommendation_ranks_compatible_space_and_explains_physical_and_scope_constraints(): void
    {
        $client = Client::factory()->create();
        $warehouse = Warehouse::factory()->for($client)->create(['active' => true]);
        $item = Item::factory()->for($client)->create(['units_per_pallet' => 0, 'catalog' => [
            'family' => 'F-01', 'length_mm' => 400, 'width_mm' => 300, 'height_mm' => 250, 'gross_weight_kg' => 2.5,
        ]]);
        $origin = $this->location($warehouse, 'A-00');
        $near = $this->location($warehouse, 'A-01');
        $far = $this->location($warehouse, 'A-02', ['zone' => 'Norte']);
        $low = $this->location($warehouse, 'A-03');
        $light = $this->location($warehouse, 'A-04');
        $small = $this->location($warehouse, 'A-05');
        $wrongFamily = $this->location($warehouse, 'A-06');
        $pending = $this->location($warehouse, 'A-07');
        $foreign = $this->location($warehouse, 'A-08');
        $blocked = $this->location($warehouse, 'A-09');
        $this->accredit($near, ['weight_g' => $this->fact(20000)]);
        $this->accredit($far);
        $this->accredit($low, ['dimensions' => $this->fact(['length_mm' => 800, 'width_mm' => 800, 'height_mm' => 200, 'orientation' => 'upright'])]);
        $this->accredit($light, ['weight_g' => $this->fact(4000)]);
        $this->accredit($small, ['volume_cm3' => $this->fact(1000)]);
        $this->accredit($wrongFamily, ['families' => $this->fact(['F-02'])]);
        $this->accredit($foreign, ['clients' => $this->fact([Client::factory()->create()->id])]);
        $this->accredit($blocked, ['use' => $this->fact('blocked')]);

        $service = app(OperationalCapacity::class);
        $load = $service->receiptLoad($item, 2);
        $this->assertSame(5000, $load->amounts['weight_g']);
        $this->assertSame(60000, $load->amounts['volume_cm3']);
        $candidates = collect($service->recommend($warehouse, $item, $load, $origin));
        $byId = $candidates->keyBy('id');

        $this->assertSame([$near->id, $far->id], $candidates->where('status', 'eligible')->pluck('id')->all());
        $this->assertStringContainsString('misma calle', $byId[$near->id]['message']);
        $this->assertSame('height_mm', $byId[$low->id]['metric']);
        $this->assertSame('weight_g', $byId[$light->id]['metric']);
        $this->assertSame('volume_cm3', $byId[$small->id]['metric']);
        $this->assertSame('family_mismatch', $byId[$wrongFamily->id]['reason']);
        $this->assertSame('review', $byId[$pending->id]['status']);
        $this->assertSame('blocked', $byId[$blocked->id]['reason']);
        $this->assertFalse($byId->has($foreign->id));
        $this->assertFalse($byId->has($origin->id));
        $this->assertSame(3, $byId[$near->id]['revision']);
        $this->assertSame('Medición ficticia', $byId[$near->id]['source']);

        $pallet = $service->receiptLoad($item, 2, unitHandled: false);
        $this->assertSame('measure_missing', $service->recommend($warehouse, $item, $pallet, candidateIds: [$near->id])[0]['reason']);
        $this->assertSame('insufficient_capacity', $service->recommend($warehouse, $item, $pallet, candidateIds: [$light->id])[0]['reason']);
    }

    public function test_revalidation_uses_current_occupancy_and_revision_in_the_transaction(): void
    {
        $client = Client::factory()->create();
        $warehouse = Warehouse::factory()->for($client)->create(['active' => true]);
        $item = Item::factory()->for($client)->create(['units_per_pallet' => 0]);
        $location = $this->location($warehouse, 'B-01');
        $this->accredit($location, ['product_units' => $this->fact(100)]);
        $service = app(OperationalCapacity::class);
        $load = $service->receiptLoad($item, 25);
        $this->assertSame('eligible', $service->recommend($warehouse, $item, $load)[0]['status']);
        $this->stock($item, $location, 80);

        $this->expectException(ValidationException::class);
        DB::transaction(function () use ($service, $location, $item, $load): void {
            $locked = app(LocationCapacityLock::class)->acquire([$location->id])->firstOrFail();
            $service->assertAdmission($locked, $item, $load, 'destination');
        });
    }

    private function location(Warehouse $warehouse, string $code, array $attributes = []): Location
    {
        return Location::factory()->for($warehouse)->create($attributes + ['code' => $code, 'zone' => 'Sur', 'aisle' => 'A']);
    }

    private function stock(Item $item, Location $location, int $quantity): void
    {
        StockPallet::factory()->for($item)->for($location)->create([
            'quantity_units' => $quantity,
            'units_per_pallet' => 0,
            'full_pallets' => 0,
            'peaks_count' => 0,
            'peak_1' => 0,
            'warehouse_pallets' => 0,
        ]);
    }

    private function fact(mixed $value): array
    {
        return ['status' => 'accredited', 'value' => $value, 'source' => 'Medición ficticia', 'date' => '2026-01-01'];
    }

    private function accredit(Location $location, array $facts = []): void
    {
        LocationCapacitySetting::query()->create(['location_id' => $location->id, 'version' => 3, 'facts' => $facts + [
            'type' => $this->fact('estanteria'),
            'use' => $this->fact('available'),
            'families' => $this->fact(['*']),
            'product_units' => $this->fact(500),
            ...array_fill_keys(['logistic_units', 'weight_g', 'volume_cm3', 'dimensions'], ['status' => 'not_applicable']),
        ]]);
    }
}
