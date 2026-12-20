<?php

namespace Tests\Feature;

use App\Enums\MerchandiseManagementMode;
use App\Models\Client;
use App\Models\GoodsDispatch;
use App\Models\InventoryMovement;
use App\Models\Item;
use App\Models\Location;
use App\Models\MerchandiseRequest;
use App\Models\Role;
use App\Models\StockPallet;
use App\Models\StockReservation;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Stock\StockReservations;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class JointReleaseCompatibilityTest extends TestCase
{
    use RefreshDatabase;

    public static function profiles(): array
    {
        return [
            'units only' => [MerchandiseManagementMode::Units, null, null, ['unit']],
            'units and lots' => [MerchandiseManagementMode::Units, 'LOTE-LAB', null, ['unit']],
            'locations' => [MerchandiseManagementMode::Pallets, 'LOTE-LAB', 'Calle 7', ['pallet']],
            'slots' => [MerchandiseManagementMode::Pallets, 'LOTE-LAB', 'A-03-01', ['pallet']],
            'full pallets' => [MerchandiseManagementMode::Pallets, 'LOTE-LAB', null, ['pallet']],
            'pallets peaks and units' => [MerchandiseManagementMode::UnitsAndPallets, 'LOTE-LAB', null, ['pallet', 'peak', 'unit']],
            'delivery' => [MerchandiseManagementMode::Pallets, 'LOTE-LAB', 'MUELLE-01', ['pallet'], true],
        ];
    }

    #[DataProvider('profiles')]
    public function test_standard_order_to_delivery_keeps_stock_and_permissions(
        MerchandiseManagementMode $mode,
        ?string $lot,
        ?string $locationCode,
        array $lineTypes,
        bool $delivery = false,
    ): void {
        Bus::fake();
        $this->seed(RoleSeeder::class);
        $client = Client::factory()->create([
            'merchandise_management_mode' => $mode,
            'delivery_address' => $delivery ? 'Destino ficticio del reparto' : null,
        ]);
        $client->forceFill(['stock_reservations_enabled_at' => now()])->save();
        $customer = $this->actor(Role::CLIENTE, $client);
        $operator = $this->actor(Role::ALMACEN);
        $other = $this->actor(Role::CLIENTE, Client::factory()->create());
        $warehouse = Warehouse::factory()->for($client)->create(['name' => 'Nave de regresión']);
        $location = $locationCode === null ? null : Location::factory()->for($warehouse)->create(['code' => $locationCode]);
        $customerBefore = $customer->fresh()->getRawOriginal();
        $clientBefore = $client->fresh()->getRawOriginal();

        $lines = [];
        $stock = [];
        foreach ($lineTypes as $type) {
            // In the mixed profile, the article retains its explicit operational mode.
            $itemMode = $type === 'unit' ? MerchandiseManagementMode::Units : MerchandiseManagementMode::Pallets;
            $perPallet = $type === 'unit' ? 0 : 20;
            $peak = $type === 'peak' ? 7 : 0;
            $initial = 40 + $peak;
            $quantity = $type === 'unit' ? 5 : 1;
            $units = match ($type) {
                'unit' => $quantity,
                'peak' => $peak,
                default => $perPallet,
            };
            $item = Item::factory()->for($client)->create([
                'merchandise_management_mode' => $itemMode, 'units_per_pallet' => $perPallet,
            ]);
            $batch = StockPallet::factory()->for($item)->create([
                'lot' => $lot, 'quantity_units' => $initial, 'units_per_pallet' => $perPallet,
                'full_pallets' => $perPallet === 0 ? 0 : 2, 'peak_1' => $peak,
                'warehouse_pallets' => $perPallet === 0 ? 0 : 2 + (int) ($peak > 0),
                'location_id' => $location?->id, 'location_text' => $location?->code,
            ]);
            $lines[] = [
                'item_id' => $item->id, 'stock_pallet_id' => $batch->id, 'line_type' => $type,
                'stock_peak_index' => $type === 'peak' ? 1 : null, 'quantity' => $quantity,
            ];
            $stock[$item->id] = [$batch, $initial, $units, $quantity];
        }

        $this->actingAs($customer)->post(route('merchandise-requests.store'), [
            'service_level' => 'standard_24h', 'lines' => $lines,
        ])->assertRedirect()->assertSessionHasNoErrors();
        $order = MerchandiseRequest::query()->sole();
        $this->actingAs($other)->get(route('merchandise-requests.show', $order))->assertForbidden();
        $this->actingAs($operator);
        foreach ($order->lines as $line) {
            [$batch, $initial, $units] = $stock[$line->item_id];
            $reservation = app(StockReservations::class)->revise($order, $line->id, $batch->id, $units, (string) Str::uuid(), $operator);
            $this->assertSame($units, $reservation->remaining_units);
            $this->assertSame($initial, $batch->fresh()->quantity_units);
        }

        $this->post(route('dispatches.requests.generate', $order))->assertRedirect()->assertSessionHasNoErrors();
        $dispatch = GoodsDispatch::query()->sole();
        $loading = $dispatch->lines()->get()->mapWithKeys(function ($line) use ($stock): array {
            [$batch, , , $quantity] = $stock[$line->item_id];

            return [$line->id => ['line_id' => $line->id, 'stock_pallet_id' => $batch->id, 'loaded_quantity' => $quantity]];
        })->all();
        $this->patch(route('dispatches.confirm-loading', $dispatch), ['lines' => $loading])
            ->assertRedirect()->assertSessionHasNoErrors();
        $this->assertDatabaseCount('inventory_movements', 0);
        $this->patch(route('dispatches.update-status', $dispatch), ['status' => GoodsDispatch::STATUS_SENT])
            ->assertRedirect()->assertSessionHasNoErrors();
        $this->patch(route('dispatches.update-status', $dispatch), ['status' => GoodsDispatch::STATUS_SENT])
            ->assertRedirect()->assertSessionHasNoErrors();
        $this->get(route('dispatches.delivery-note', $dispatch))->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->get(route('stock.index', ['client_id' => $client->id]))->assertOk();

        foreach ($stock as $itemId => [$batch, $initial, $units]) {
            $this->assertSame($initial - $units, $batch->fresh()->quantity_units);
            $this->assertSame($location?->id, $batch->fresh()->location_id);
            $this->assertDatabaseHas('inventory_movements', [
                'item_id' => $itemId, 'source_id' => $dispatch->id,
                'movement_type' => InventoryMovement::DISPATCH, 'units_delta' => -$units,
            ]);
        }
        $this->assertDatabaseCount('inventory_movements', count($stock));
        $this->assertSame(0, (int) StockReservation::query()->where('merchandise_request_id', $order->id)->sum('remaining_units'));
        $this->assertSame($clientBefore, $client->fresh()->getRawOriginal());
        $this->assertSame($customerBefore, $customer->fresh()->getRawOriginal());
        if ($delivery) {
            $this->assertStringContainsString('Destino ficticio del reparto', view('dispatches.delivery-note-pdf', ['dispatch' => $dispatch->fresh()])->render());
        }
    }

    public function test_advanced_entry_points_are_closed_for_an_unconfigured_client(): void
    {
        $this->seed(RoleSeeder::class);
        $customer = $this->actor(Role::CLIENTE, Client::factory()->create());
        $this->get('/mi-compra')->assertNotFound();
        $this->get('/api/v1/items')->assertNotFound();
        $this->actingAs($customer)->get(route('client-portal.billing.index'))->assertForbidden();
        $this->get(route('client-portal.integrations.index'))->assertNotFound();
    }

    private function actor(string $role, ?Client $client = null): User
    {
        return User::factory()->create([
            'role_id' => Role::query()->where('slug', $role)->sole()->id,
            'client_id' => $client?->id,
        ]);
    }
}
