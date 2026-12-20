<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\Item;
use App\Models\Location;
use App\Models\StockPallet;
use App\Models\Warehouse;
use App\Services\Locations\Eligibility\LocationEligibility;
use App\Services\Locations\Eligibility\LocationMeasures;
use App\Services\Locations\Eligibility\LocationProfile;
use App\Services\Locations\Eligibility\LocationUse;
use App\Services\Locations\Eligibility\RecordedLocationStock;
use Closure;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class LocationEligibilityTest extends TestCase
{
    use RefreshDatabase;

    private Warehouse $warehouse;

    protected function setUp(): void
    {
        parent::setUp();

        $this->warehouse = Warehouse::factory()->for(Client::factory())->create();
    }

    public function test_it_explains_eligible_and_legacy_locations_and_orders_by_code(): void
    {
        $later = Location::factory()->for($this->warehouse)->create(['code' => 'Z-01']);
        $first = Location::factory()->for($this->warehouse)->create(['code' => 'A-01']);
        $legacy = Location::factory()->for($this->warehouse)->create(['code' => 'M-01', 'name' => 'Estantería histórica']);

        $result = $this->propose([$later->id, $legacy->id, $first->id], fn (Location $location): ?LocationProfile => $location->is($legacy)
            ? null
            : $this->profile(limits: ['logistic_units' => 3], occupied: ['logistic_units' => 2]),
            new LocationMeasures(['logistic_units' => 1]));

        self::assertSame([$first->id, $legacy->id, $later->id], array_keys($result));
        self::assertSame('eligible', $result[$first->id]['status']);
        self::assertSame('within_limits', $result[$first->id]['reason']);
        self::assertNotEmpty($result[$first->id]['message']);
        self::assertSame('review', $result[$legacy->id]['status']);
        self::assertSame('capacity_missing', $result[$legacy->id]['reason']);
        self::assertTrue($legacy->fresh()->active);
        self::assertDatabaseCount('stock_pallets', 0);
        self::assertDatabaseCount('stock_reservations', 0);
        self::assertDatabaseCount('inventory_movements', 0);
    }

    public function test_location_and_warehouse_inactivity_and_operational_restrictions_are_explained(): void
    {
        $inactive = Location::factory()->for($this->warehouse)->create(['code' => 'X-01', 'active' => false]);
        $blocked = Location::factory()->for($this->warehouse)->create(['code' => 'X-02']);
        $quarantine = Location::factory()->for($this->warehouse)->create(['code' => 'X-03']);
        $result = $this->propose([$inactive->id, $blocked->id, $quarantine->id], fn (Location $location): LocationProfile => $this->profile(use: match ($location->id) {
            $blocked->id => LocationUse::Blocked,
            $quarantine->id => LocationUse::Quarantine,
            default => LocationUse::Available,
        }));

        self::assertSame(['inactive', 'blocked', 'quarantine'], array_column($result, 'reason'));
        self::assertSame(['rejected', 'rejected', 'rejected'], array_column($result, 'status'));

        $this->warehouse->update(['active' => false]);
        self::assertSame('inactive', $this->propose([$blocked->id], fn (): LocationProfile => $this->profile())[$blocked->id]['reason']);
    }

    public function test_wrong_tenant_or_warehouse_and_nonexistent_location_do_not_read_profiles(): void
    {
        $own = Location::factory()->for($this->warehouse)->create();
        $other = Location::factory()->create();
        $otherClient = Client::factory()->create();
        $service = new LocationEligibility;
        $never = fn () => self::fail('Se leyó un perfil fuera del ámbito solicitado.');

        $wrongWarehouse = $this->propose([$other->id, 999999], $never);
        $wrongClient = $service->proposals($otherClient->id, $this->warehouse->id, [$own->id], ['rack'], 'F1', new LocationMeasures, $never);
        self::assertSame('out_of_scope', $wrongWarehouse[$other->id]['reason']);
        self::assertSame($wrongWarehouse[$other->id], $wrongWarehouse[999999]);
        self::assertSame($wrongWarehouse[$other->id], $wrongClient[$own->id]);
    }

    public function test_shared_warehouse_requires_location_permissions_and_counts_other_clients_held_stock(): void
    {
        $client = Client::factory()->create();
        $this->warehouse->update(['client_id' => null]);
        $location = Location::factory()->for($this->warehouse)->create();
        $stockClient = Client::factory()->create();
        $item = Item::factory()->for($stockClient)->create();
        StockPallet::factory()->for($item)->for($location)->create([
            'lot' => 'HELD', 'quantity_units' => 5, 'status' => StockPallet::STATUS_BLOCKED,
        ]);
        StockPallet::factory()->for($item)->for($location)->create(['lot' => 'DEFICIT', 'quantity_units' => -9]);
        StockPallet::factory()->for($item)->for($location)->create(['lot' => 'INACTIVE', 'quantity_units' => 16, 'active' => false]);

        $reader = new RecordedLocationStock;
        self::assertSame(5, $reader->positiveProductUnits($location, false));
        $service = new LocationEligibility;
        $load = new LocationMeasures(['product_units' => 2]);
        $result = fn (Closure $profile): array => $service->proposals(
            $client->id, $this->warehouse->id, [$location->id], ['rack'], 'F1', $load, $profile,
        )[$location->id];

        self::assertSame('out_of_scope', $result(fn () => null)['reason']);
        self::assertSame('out_of_scope', $result(fn () => $this->profile(clients: [$stockClient->id]))['reason']);
        $decision = $result(fn (Location $destination, bool $currentRead) => $this->profile(
            limits: ['product_units' => 6],
            occupied: ['product_units' => $reader->positiveProductUnits($destination, $currentRead)],
            clients: [$client->id, $stockClient->id],
        ));
        self::assertSame('insufficient_capacity', $decision['reason']);
        self::assertSame('product_units', $decision['metric']);
        self::assertSame(['status', 'reason', 'message', 'metric'], array_keys($decision));
    }

    #[DataProvider('capacityCases')]
    public function test_it_requires_compatible_type_family_and_measured_capacity(
        array $limits, array $occupied, array $load, ?array $families, string $type, string $reason, ?string $metric,
    ): void {
        $location = Location::factory()->for($this->warehouse)->create();
        $decision = $this->propose([$location->id], fn () => $this->profile(
            limits: $limits, occupied: $occupied, families: $families, type: $type,
        ), new LocationMeasures($load))[$location->id];

        self::assertSame($reason, $decision['reason']);
        self::assertSame($metric, $decision['metric']);
        self::assertNotEmpty($decision['message']);
    }

    public static function capacityCases(): array
    {
        return [
            'full' => [['logistic_units' => 3], ['logistic_units' => 3], ['logistic_units' => 1], ['F1'], 'rack', 'insufficient_capacity', 'logistic_units'],
            'zero' => [['logistic_units' => 0], ['logistic_units' => 0], ['logistic_units' => 1], ['F1'], 'rack', 'insufficient_capacity', 'logistic_units'],
            'family mismatch' => [['logistic_units' => 1], [], [], ['F2'], 'rack', 'family_mismatch', null],
            'missing family policy' => [['logistic_units' => 1], [], [], null, 'rack', 'family_missing', null],
            'type mismatch' => [['logistic_units' => 1], [], [], ['F1'], 'dock', 'type_mismatch', null],
            'unknown type' => [['logistic_units' => 1], [], [], ['F1'], '', 'use_missing', null],
            'unknown required limit' => [['logistic_units' => 3, 'weight_g' => null], [], [], ['F1'], 'rack', 'capacity_missing', null],
            'missing capacity' => [[], [], ['logistic_units' => 1], ['F1'], 'rack', 'capacity_missing', null],
            'missing occupation' => [['product_units' => 3], [], ['product_units' => 1], ['F1'], 'rack', 'measure_missing', 'product_units'],
            'incompatible units' => [['logistic_units' => 3], ['logistic_units' => 0], ['product_units' => 1], ['F1'], 'rack', 'measure_missing', 'logistic_units'],
            'weight' => [['logistic_units' => 3, 'weight_g' => 2000], ['logistic_units' => 0, 'weight_g' => 1995], ['logistic_units' => 1, 'weight_g' => 10], ['F1'], 'rack', 'insufficient_capacity', 'weight_g'],
            'volume' => [['volume_cm3' => 50], ['volume_cm3' => 40], ['volume_cm3' => 11], ['F1'], 'rack', 'insufficient_capacity', 'volume_cm3'],
        ];
    }

    public function test_dimensions_compare_an_accredited_orientation_and_require_all_axes(): void
    {
        $location = Location::factory()->for($this->warehouse)->create();
        $profile = fn (): LocationProfile => new LocationProfile(
            'rack', LocationUse::Available, new LocationMeasures(['logistic_units' => 2], 15, 20, 35),
            new LocationMeasures(['logistic_units' => 0]), anyFamily: true,
        );
        $decide = fn (?int $length, int $width): array => $this->propose(
            [$location->id], $profile, new LocationMeasures(['logistic_units' => 1], $length, $width, 35),
        )[$location->id];

        self::assertSame('within_limits', $decide(15, 20)['reason']);
        self::assertSame('dimension_missing', $decide(null, 20)['reason']);
        self::assertSame('dimension_exceeded', $decide(20, 15)['reason']);
        self::assertSame('length_mm', $decide(20, 15)['metric']);
    }

    public function test_invalid_unit_is_rejected_at_the_contract_boundary(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new LocationMeasures(['pallets_or_boxes' => 1]);
    }

    public function test_revalidation_requests_current_read_and_uses_updated_occupancy(): void
    {
        $location = Location::factory()->for($this->warehouse)->create();
        $item = Item::factory()->create(['client_id' => $this->warehouse->client_id]);
        $reader = new RecordedLocationStock;
        $load = new LocationMeasures(['product_units' => 1]);
        $currentReads = [];
        $profile = function (Location $candidate, bool $currentRead) use ($reader, &$currentReads): LocationProfile {
            $currentReads[] = $currentRead;

            return $this->profile(limits: ['product_units' => 1], occupied: [
                'product_units' => $reader->positiveProductUnits($candidate, $currentRead),
            ]);
        };

        self::assertSame('eligible', $this->propose([$location->id], $profile, $load)[$location->id]['status']);
        self::assertSame('eligible', $this->propose([$location->id], $profile, $load)[$location->id]['status']);
        self::assertDatabaseCount('stock_pallets', 0);

        DB::transaction(fn () => StockPallet::factory()->for($item)->for($location)->create(['quantity_units' => 1]));
        $decision = DB::transaction(fn () => (new LocationEligibility)->revalidate(
            $this->warehouse->client_id, $this->warehouse->id, $location->id, ['rack'], 'F1', $load, $profile,
        ));

        self::assertSame('insufficient_capacity', $decision['reason']);
        self::assertSame([false, false, true], $currentReads);
        self::assertDatabaseCount('stock_pallets', 1);
    }

    public function test_revalidation_cannot_run_without_a_transaction(): void
    {
        // Use the same database with a separate connection, outside RefreshDatabase's transaction.
        $default = config('database.default');
        config(['database.connections.u054_outside' => config('database.connections.'.$default)]);
        DB::setDefaultConnection('u054_outside');

        try {
            $this->expectException(LogicException::class);
            (new LocationEligibility)->revalidate(1, 1, 1, ['rack'], 'F1', new LocationMeasures, fn () => null);
        } finally {
            DB::setDefaultConnection($default);
            DB::purge('u054_outside');
        }
    }

    private function profile(
        array $limits = ['logistic_units' => 1],
        array $occupied = ['logistic_units' => 0],
        ?array $families = ['F1'],
        ?array $clients = null,
        string $type = 'rack',
        LocationUse $use = LocationUse::Available,
    ): LocationProfile {
        return new LocationProfile($type, $use, new LocationMeasures($limits), new LocationMeasures($occupied), $clients, $families);
    }

    private function propose(array $ids, Closure $profile, ?LocationMeasures $load = null): array
    {
        return (new LocationEligibility)->proposals(
            $this->warehouse->client_id, $this->warehouse->id, $ids, ['rack'], 'F1',
            $load ?? new LocationMeasures(['logistic_units' => 1]), $profile,
        );
    }
}
