<?php

namespace Tests\Support;

use App\Models\Client;
use App\Models\Item;
use App\Models\Location;
use App\Models\LocationCapacitySetting;
use App\Models\OperationalTask;
use App\Models\OperationalTaskScope;
use App\Models\Role;
use App\Models\StockPallet;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Locations\Pilot\GuidedPilotTransfer;
use Database\Seeders\RoleSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class PilotScenario
{
    /** @return array{client: Client, warehouse: Warehouse, item: Item, actor: User, origin: Location, destination: Location, batch: StockPallet, orders: list<array<string, int|string>>} */
    public static function create(int $orders = 1, bool $separateActors = false): array
    {
        app(RoleSeeder::class)->run();
        $client = Client::factory()->create();
        $warehouse = Warehouse::factory()->for($client)->create();
        $item = Item::factory()->for($client)->create();
        $actor = self::actor($client, $warehouse);
        $origin = Location::factory()->for($warehouse)->create(['code' => 'LAB-ORIGEN']);
        $destination = Location::factory()->for($warehouse)->create(['code' => 'LAB-DESTINO']);
        $accredited = fn (mixed $value): array => ['status' => 'accredited', 'value' => $value];
        $notApplicable = ['status' => 'not_applicable'];
        LocationCapacitySetting::query()->create([
            'location_id' => $destination->id,
            'version' => 1,
            'facts' => [
                'type' => $accredited('estanteria'), 'use' => $accredited('available'),
                'families' => $accredited(['*']), 'clients' => $accredited([$client->id]),
                'product_units' => $accredited(100), 'logistic_units' => $notApplicable,
                'weight_g' => $notApplicable, 'volume_cm3' => $notApplicable, 'dimensions' => $notApplicable,
            ],
        ]);

        $batches = collect(range(1, $orders))->map(fn (int $number) => self::batch($item, $origin, 'LAB-LOTE-'.$number));
        foreach ([$origin, $destination] as $location) {
            DB::table('pilot_protected_locations')->insert([
                'location_id' => $location->id, 'warehouse_id' => $warehouse->id,
                'client_id' => $client->id, 'product_units_reconciled' => true,
            ]);
        }

        return [
            'client' => $client, 'warehouse' => $warehouse, 'item' => $item, 'actor' => $actor, 'origin' => $origin, 'destination' => $destination,
            'batch' => $batches->first(),
            'orders' => $batches->map(fn (StockPallet $batch, int $index) => self::order(
                $batch, $destination, $separateActors && $index > 0 ? self::actor($client, $warehouse) : $actor, $warehouse,
            ))->all(),
        ];
    }

    public static function batch(Item $item, Location $location, string $lot = 'LAB-HISTORICO'): StockPallet
    {
        return StockPallet::factory()->for($item)->for($location)->create([
            'lot' => $lot, 'quantity_units' => 100, 'units_per_pallet' => 100,
            'full_pallets' => 1, 'peak_1' => 0, 'peaks_count' => 0,
        ]);
    }

    private static function actor(Client $client, Warehouse $warehouse): User
    {
        $actor = User::factory()->create(['role_id' => Role::query()->where('slug', Role::ALMACEN)->valueOrFail('id')]);
        OperationalTaskScope::query()->create([
            'client_id' => $client->id, 'warehouse_id' => $warehouse->id, 'user_id' => $actor->id, 'enabled' => true,
        ]);

        return $actor;
    }

    private static function order(StockPallet $batch, Location $destination, User $actor, Warehouse $warehouse): array
    {
        $assignment = (string) Str::uuid();
        $session = hash('sha256', $assignment);
        $operation = (string) Str::uuid();
        $task = OperationalTask::query()->create([
            'client_id' => $batch->client_id, 'warehouse_id' => $warehouse->id,
            'assignee_id' => $actor->id, 'created_by' => $actor->id,
            'kind' => 'putaway', 'source_type' => GuidedPilotTransfer::SOURCE_TYPE, 'source_id' => $batch->id, 'occurrence' => 'laboratorio',
            'creation_key' => (string) Str::uuid(), 'priority' => 2, 'status' => OperationalTask::IN_PROGRESS, 'version' => 1,
            'assignment_id' => $assignment, 'assignment_session_hash' => $session, 'assignment_expires_at' => now()->addMinutes(30),
        ]);
        $step = $task->steps()->create([
            'position' => 1, 'kind' => 'physical', 'instruction' => 'Traslado de prueba', 'source_ref' => $batch->id,
            'required' => true, 'status' => OperationalTask::IN_PROGRESS,
        ]);
        DB::table('pilot_guided_moves')->insert([
            'operational_task_step_id' => $step->id, 'stock_pallet_id' => $batch->id,
            'origin_location_id' => $batch->location_id, 'destination_location_id' => $destination->id,
            'expected_units' => 100, 'destination_type' => 'estanteria',
        ]);

        return [
            'task' => $task->id, 'step' => $step->id, 'batch' => $batch->id, 'actor' => $actor->id,
            'assignment' => $assignment, 'session' => $session, 'operation' => $operation,
        ];
    }
}
