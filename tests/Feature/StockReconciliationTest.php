<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\Location;
use App\Models\MerchandiseRequest;
use App\Models\StockPallet;
use App\Models\Warehouse;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Tests\Support\StockReconciliation;
use Tests\TestCase;

final class StockReconciliationTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_detects_compensated_changes_to_batches_when_the_total_stays_equal(): void
    {
        $client = Client::factory()->create();
        $warehouse = Warehouse::factory()->for($client)->create();
        [$first, $second] = Location::factory()->count(2)->for($warehouse)->create()->all();
        $client->update(['allow_unit_stock_deficit' => true, 'merchandise_management_mode' => 'units']);
        $item = $client->items()->create(['sku' => 'LAB-OM008-UNITS', 'description' => 'Unidades ficticias', 'units_per_pallet' => 0]);
        $negative = StockPallet::factory()->for($client)->for($item)->for($first)->create(['lot' => 'LAB-A', 'units_per_pallet' => 0, 'full_pallets' => 0, 'peaks_count' => 0, 'peak_1' => 0, 'quantity_units' => -5]);
        $positive = StockPallet::factory()->for($client)->for($item)->for($second)->create(['lot' => 'LAB-B', 'units_per_pallet' => 0, 'full_pallets' => 0, 'peaks_count' => 0, 'peak_1' => 0, 'quantity_units' => 80]);
        $before = $this->capture('classic');
        $this->assertSame([], StockReconciliation::compare($before, $this->capture('classic')));
        rewind($before);

        DB::table('stock_pallets')->where('id', $negative->id)->update(['quantity_units' => -8]);
        DB::table('stock_pallets')->where('id', $positive->id)->update(['quantity_units' => 83]);
        $this->assertSame(75, (int) DB::table('stock_pallets')->where('item_id', $item->id)->sum('quantity_units'));
        $details = fopen('php://temp', 'w+b');
        $this->assertSame(['stock_pallets' => ['changed' => 2, 'removed' => 0, 'added' => 0]], StockReconciliation::compare($before, $this->capture('classic'), $details));
        rewind($details);
        $delta = json_decode(fgets($details), true, flags: JSON_THROW_ON_ERROR);
        $this->assertSame((string) $negative->id, $delta['id']);
        $this->assertSame((string) $client->id, $delta['before']['client_id']);
        $this->assertSame((string) $item->id, $delta['before']['item_id']);
        $this->assertSame((string) $first->id, $delta['before']['location_id']);
        $this->assertSame('LAB-A', $delta['before']['lot']);
        $this->assertSame('-5', $delta['before']['quantity_units']);
        $this->assertSame('-8', $delta['after']['quantity_units']);
        $delta = json_decode(fgets($details), true, flags: JSON_THROW_ON_ERROR);
        $this->assertSame((string) $positive->id, $delta['id']);
        $this->assertSame((string) $second->id, $delta['after']['location_id']);
        $this->assertSame('83', $delta['after']['quantity_units']);
        $this->assertFalse(fgets($details));
    }

    public function test_expanded_detects_scope_profile_and_authorization_changes_and_a_new_article(): void
    {
        $client = Client::factory()->create();
        $item = $client->items()->create(['sku' => 'LAB-OM008-PAL', 'description' => 'Palé ficticio', 'units_per_pallet' => 5000]);
        $order = MerchandiseRequest::factory()->for($client)->create();
        $line = $order->lines()->create(['item_id' => $item->id, 'line_type' => 'pallet', 'requested_units' => 9000, 'requested_pallets' => 0, 'units_per_pallet' => 5000]);
        $classic = $this->capture('classic');
        $expanded = $this->capture('expanded');
        $client->update(['logistics_preparation' => ['rule' => 'round_up', 'allow_fractioning' => false]]);
        DB::table('merchandise_request_lines')->where('id', $line->id)->update(['logistics_authorization' => json_encode(['authorized_units' => 9700], JSON_THROW_ON_ERROR)]);
        $other = Client::factory()->create();
        $other->items()->create(['sku' => 'LAB-OM008-NEW', 'description' => 'Alta ficticia', 'units_per_pallet' => 12]);

        $this->assertSame([
            'clients' => ['changed' => 0, 'removed' => 0, 'added' => 1],
            'items' => ['changed' => 0, 'removed' => 0, 'added' => 1],
        ], StockReconciliation::compare($classic, $this->capture('classic')));
        $this->assertSame([
            'clients' => ['changed' => 1, 'removed' => 0, 'added' => 1],
            'items' => ['changed' => 0, 'removed' => 0, 'added' => 1],
            'merchandise_request_lines' => ['changed' => 1, 'removed' => 0, 'added' => 0],
        ], StockReconciliation::compare($expanded, $this->capture('expanded')));
    }

    public function test_comparison_rejects_truncated_or_altered_captures(): void
    {
        $client = Client::factory()->create();
        $original = $this->capture('classic');
        $snapshot = stream_get_contents($original);
        rewind($original);
        $altered = fopen('php://temp', 'w+b');
        fwrite($altered, str_replace($client->code, 'LAB-INVALID', $snapshot));
        rewind($altered);

        try {
            StockReconciliation::compare($original, $altered);
            $this->fail('La captura alterada no debe ser aceptada.');
        } catch (RuntimeException $exception) {
            $this->assertSame('Recuento o huella inválidos.', $exception->getMessage());
        }
        rewind($original);
        $truncated = fopen('php://temp', 'w+b');
        fwrite($truncated, substr($snapshot, 0, -1));
        rewind($truncated);
        $this->expectExceptionMessage('Flujo incompleto.');
        StockReconciliation::compare($original, $truncated);
    }

    private function capture(string $mode)
    {
        $output = fopen('php://temp', 'w+b');
        StockReconciliation::capture(DB::connection()->getPdo(), $mode, $output);
        rewind($output);

        return $output;
    }
}
