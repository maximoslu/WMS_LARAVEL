<?php

use App\Models\DispatchManifest;
use App\Models\DispatchTransportService;
use App\Models\GuidedPickingRun;
use App\Models\OperationalTask;
use App\Models\OperationalTaskScope;
use App\Models\OperationalTaskStep;
use App\Models\Role;
use App\Models\StockInventorySession;
use App\Models\User;
use App\Services\GoodsDispatches\DispatchManifestWorkflow;
use App\Services\Stock\BlindStockCount;
use App\Services\Stock\GuidedDispatchPreparation;
use App\Services\Stock\GuidedPicking;
use App\Services\Stock\PackingStation;
use Carbon\CarbonInterface;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\BlindInventoryFixture;
use Tests\Support\GuidedPickingFixture;
use Tests\Support\PutawayFixture;

$root = dirname(__DIR__, 2);
if (PHP_SAPI !== 'cli' || getenv('APP_ENV') !== 'testing' || is_file($root.'/.env')
    || getenv('WMS_PICKING_LABORATORY') !== 'true' || getenv('WMS_PUTAWAY_LABORATORY') !== 'true'
    || getenv('DB_CONNECTION') !== 'mysql' || getenv('DB_HOST') !== '127.0.0.1' || getenv('DB_PORT') !== '33678'
    || getenv('DB_DATABASE') !== 'wms_joint_demo_h3' || getenv('DB_URL') || getenv('DB_SOCKET')) {
    throw new RuntimeException('Este ejemplo exige el laboratorio MySQL desechable del Hilo 3.');
}

require $root.'/vendor/autoload.php';
$app = require $root.'/bootstrap/app.php';
if ($app->configurationIsCached()) {
    throw new RuntimeException('Retira la configuración compilada del laboratorio antes de cargar el ejemplo.');
}
$app->make(Kernel::class)->bootstrap();

$email = 'admin@conjunto-wms.test';
$admin = User::query()->where('email', $email)->first();
if ($admin === null) {
    if (User::query()->exists()) {
        throw new RuntimeException('La base ya contiene usuarios y no es una base vacía del recorrido.');
    }

    DB::transaction(function () use ($email): void {
        ['client' => $client, 'warehouse' => $warehouse, 'scope' => $scope, 'admin' => $admin,
            'operator' => $operator, 'order' => $order] = GuidedPickingFixture::make();
        $admin->update(['email' => $email]);
        User::factory()->for($client)->withRole(Role::query()->where('slug', Role::CLIENTE)->firstOrFail())->create([
            'name' => 'Cliente de ensayo', 'email' => 'cliente@conjunto-wms.test',
        ]);

        [, , $origin, , , $putaway] = PutawayFixture::make('ubicacion-conjunto.test');
        $origin->warehouse->update(['name' => 'Nave de recepción de ensayo']);
        OperationalTaskScope::query()->create([
            'client_id' => $origin->warehouse->client_id, 'warehouse_id' => $origin->warehouse_id,
            'user_id' => $admin->id, 'enabled' => true,
        ]);
        $order->update(['created_at' => now(), 'notes' => '135 unidades solicitadas para el recorrido ficticio']);
        $picking = app(GuidedPicking::class);
        $run = $picking->create($admin, $order->id, $warehouse->id, $operator->id, Str::uuid()->toString());
        $task = $run->task()->firstOrFail();
        $steps = $task->steps()->get()->keyBy('id');
        foreach ($run->lines()->orderBy('id')->get() as $line) {
            $quantity = match ($line->plan['lot'] ?? null) {
                'LOTE-NUEVO' => 5,
                null => 0,
                default => $line->planned_units,
            };
            $observation = ['quantity_units' => $quantity];
            if ($quantity < $line->planned_units) {
                $observation['shortage'] = 'Cantidad no encontrada en el ejemplo';
            }
            if ($quantity > 0) {
                $observation += [
                    'article' => $line->plan['sku'], 'location' => $line->plan['location'],
                    'lot' => $line->plan['lot'], 'logistic_unit' => $line->plan['logistic_unit'],
                ];
            }
            $step = $steps->get($line->operational_task_step_id);
            $picking->confirm($task, $step, $observation);
            $step->update(['status' => OperationalTaskStep::CONFIRMED]);
        }
        // El recorrido abre con el trabajo PDA ya comprobado. La prueba HTTP recorre las confirmaciones reales.
        $handoff = $picking->finish($task, Str::uuid()->toString());
        $task->forceFill(['status' => OperationalTask::CLOSED, 'closed_at' => now()])->save();

        DB::table('packing_profiles')->insert($scope + [
            'enabled' => true, 'instructions' => 'Verifica el bulto de ensayo y coteja la matrícula con el manifiesto.',
        ]);
        $job = app(GuidedDispatchPreparation::class)->open($run, $admin);
        $packing = app(PackingStation::class);
        $packing->add($operator, $job, [
            'packaging' => 'pallet', 'weight_g' => 1350, 'length_mm' => 300, 'width_mm' => 180, 'height_mm' => 170,
        ], $handoff['quantities'], Str::uuid()->toString(), null);
        $packing->advance($operator, $job, 'confirm');
        $packing->advance($operator, $job, 'handoff');

        $transport = DispatchTransportService::query()->create($scope + [
            'mode' => 'subcontracted', 'carrier_name' => 'Agencia de ensayo', 'carrier_tax_id' => 'LAB-ID',
            'service' => 'Regional', 'zone' => 'Muelle de ensayo', 'timezone' => 'Europe/Madrid',
            'cutoff_time' => '16:00', 'working_days' => [1, 2, 3, 4, 5], 'holidays' => [],
        ]);
        $day = today()->next(CarbonInterface::MONDAY)->toDateString();
        $manifest = DispatchManifest::query()->create($scope + [
            'transport_service_id' => $transport->id, 'departure_date' => $day, 'cutoff_at' => $transport->cutoffFor($day),
            'vehicle_type' => 'rigid', 'vehicle_plate' => 'LAB-CONJUNTO', 'created_by' => $admin->id,
        ]);
        app(DispatchManifestWorkflow::class)->assign($manifest, $run->fresh()->goods_dispatch_id, $admin);

        $inventory = BlindInventoryFixture::make();
        $inventory['client']->update(['name' => 'Inventario de ensayo']);
        $inventory['warehouse']->update(['name' => 'Nave de recuento']);
        $inventory['counter']->update(['name' => 'Primer recuento de ensayo']);
        $inventory['recounter']->update(['name' => 'Segundo recuento de ensayo']);
        $counts = app(BlindStockCount::class);
        $session = $counts->start($admin, $inventory['scope']);
        $line = $session->countLines()->sole();
        $counts->read($inventory['counter'], $session, $line, BlindInventoryFixture::reading(1));
        $counts->read($inventory['recounter'], $session, $line, BlindInventoryFixture::reading(2));

        echo 'Ubicación guiada: '.route('putaway-admin.task', $putaway['task'], false).PHP_EOL;
    });
}
$run = GuidedPickingRun::query()->sole();
$job = DB::table('packing_jobs')->sole();

echo json_encode([
    'portada' => route('lab.joint', [], false),
    'recepcion' => route('goods-receipts.index', [], false),
    'stock' => route('stock.index', [], false),
    'picking' => route('picking.index', ['scope' => $run->task->client_id.':'.$run->task->warehouse_id], false),
    'packing' => route('packing.show', $job->id, false),
    'expedicion' => route('dispatch-manifests.show', DispatchManifest::query()->sole(), false),
    'inventario' => route('stock.counts.show', StockInventorySession::query()->where('mode', 'blind')->sole(), false),
    'portal' => route('dashboard', [], false),
], JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES).PHP_EOL;
