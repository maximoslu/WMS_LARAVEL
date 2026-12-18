<?php

use App\Models\Client;
use App\Models\DispatchManifest;
use App\Models\DispatchTransportService;
use App\Models\GoodsDispatch;
use App\Models\GuidedPickingRun;
use App\Models\InventoryMovement;
use App\Models\OperationalTask;
use App\Models\OperationalTaskScope;
use App\Models\OperationalTaskStep;
use App\Models\PdaDevice;
use App\Models\ReturnCase;
use App\Models\Role;
use App\Models\StockInventorySession;
use App\Models\User;
use App\Models\Warehouse;
use App\Models\WarehousePlanRevision;
use App\Services\GoodsDispatches\DispatchManifestWorkflow;
use App\Services\GoodsDispatches\GoodsDispatchWorkflowService;
use App\Services\Returns\ReturnWorkflow;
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
use Tests\Support\JointCutDemo;
use Tests\Support\PutawayFixture;

function closeDemoPicking(GuidedPicking $picking, GuidedPickingRun $run, User $operator, bool $short): array
{
    $task = $run->task()->firstOrFail();
    $steps = $task->steps()->get()->keyBy('id');
    foreach ($run->lines()->orderBy('id')->get() as $line) {
        $quantity = match (true) {
            $short && ($line->plan['lot'] ?? null) === 'LOTE-NUEVO' => 5,
            $short && ($line->plan['lot'] ?? null) === null => 0,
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
        $picking->confirm($task, $step, $observation, $operator);
        $step->update(['status' => OperationalTaskStep::CONFIRMED]);
    }
    // El recorrido abre con el trabajo PDA ya comprobado. La prueba HTTP recorre las confirmaciones reales.
    $handoff = $picking->finish($task, Str::uuid()->toString());
    $task->forceFill(['status' => OperationalTask::CLOSED, 'closed_at' => now()])->save();
    app(PackingStation::class)->acceptPicking($handoff);

    return $handoff;
}

function packDemoPicking(GuidedPickingRun $run, User $operator, User $admin, array $handoff, string $type): int
{
    $job = app(GuidedDispatchPreparation::class)->open($run, $admin);
    $packing = app(PackingStation::class);
    $packing->add($operator, $job, [
        'packaging' => $type, 'weight_g' => 1350, 'length_mm' => 300, 'width_mm' => 180, 'height_mm' => 170,
    ], $handoff['quantities'], Str::uuid()->toString(), null);
    $packing->advance($operator, $job, 'confirm');
    $packing->advance($operator, $job, 'handoff');

    return $job;
}

$root = dirname(__DIR__, 2);
if (PHP_SAPI !== 'cli' || getenv('APP_ENV') !== 'testing' || is_file($root.'/.env')
    || getenv('WMS_PICKING_LABORATORY') !== 'true' || getenv('WMS_PUTAWAY_LABORATORY') !== 'true'
    || getenv('WMS_INTEGRATIONS_LAB_ENABLED') !== 'true' || getenv('DB_CONNECTION') !== 'mysql' || getenv('DB_HOST') !== '127.0.0.1' || ! in_array(getenv('DB_PORT').'/'.getenv('DB_DATABASE'), ['33708/wms_joint3_demo', '33709/wms_joint4_demo'], true)
    || getenv('DB_URL') || getenv('DB_SOCKET')) {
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
            'operator' => $operator, 'order' => $order, 'records' => $records] = GuidedPickingFixture::make();
        $admin->update(['email' => $email]);
        $operator->update(['email' => 'transportista@conjunto-wms.test']);
        $connection = JointCutDemo::connect($admin, $client);
        $customer = User::factory()->for($client)->withRole(Role::query()->where('slug', Role::CLIENTE)->firstOrFail())->create([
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
        DB::table('packing_profiles')->insert($scope + [
            'enabled' => true, 'instructions' => 'Verifica el bulto de ensayo y coteja la matrícula con el manifiesto.',
        ]);
        $handoff = closeDemoPicking($picking, $run, $operator, true);
        packDemoPicking($run, $operator, $admin, $handoff, 'pallet');

        GuidedPickingFixture::alternatives($records['LOTE-NUEVO']['stock']);
        $next = $picking->create($admin, $order->id, $warehouse->id, $operator->id, Str::uuid()->toString(), $run);
        $secondHandoff = closeDemoPicking($picking, $next, $operator, false);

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
        $firstDispatch = GoodsDispatch::query()->findOrFail($run->fresh()->goods_dispatch_id);
        $manifests = app(DispatchManifestWorkflow::class);
        $manifests->assign($manifest, $firstDispatch->id, $admin);
        $manifests->assignCarrier($manifest, $firstDispatch->id, $operator->id, $admin);
        $device = PdaDevice::query()->create($scope + [
            'label' => 'PDA de ensayo', 'registered_by' => $admin->id,
            'device_hash' => hash('sha256', Str::random(48)),
        ]);
        foreach ($manifest->units()->get() as $package) {
            $manifests->scan($manifest, $package->code, $operator, $device);
        }
        $manifests->sign($manifest, 'Firma de ensayo', $operator, 'pda');
        app(GoodsDispatchWorkflowService::class)->changeStatus(
            $firstDispatch, GoodsDispatch::STATUS_SENT, $admin, 'leave_pending', manifestId: $manifest->id,
        );

        packDemoPicking($next, $operator, $admin, $secondHandoff, 'box');
        $secondManifest = DispatchManifest::query()->create($scope + [
            'transport_service_id' => $transport->id, 'departure_date' => $day, 'cutoff_at' => $transport->cutoffFor($day),
            'vehicle_type' => 'rigid', 'vehicle_plate' => 'LAB-CONJUNTO-B', 'created_by' => $admin->id,
        ]);
        $manifests->assign($secondManifest, $next->fresh()->goods_dispatch_id, $admin);

        $return = app(ReturnWorkflow::class);
        $key = fn (): array => ['operation_key' => Str::uuid()->toString()];
        $reason = ['reason' => 'Comprobación de devolución ficticia'];
        $case = $return->create($admin, $scope + $key() + $reason + [
            'kind' => 'announced', 'dispatch_id' => $firstDispatch->id, 'external_reference' => 'RET-CONJUNTO-01',
        ]);
        $movement = InventoryMovement::query()->where('movement_type', InventoryMovement::DISPATCH)
            ->where('stock_pallet_id', $records['LOTE-NUEVO']['stock']->id)->sole();
        $return->execute($admin, $case, 'authorize', $key() + $reason);
        $return->execute($operator, $case, 'arrive', $key() + $reason);
        $return->execute($operator, $case, 'add_line', $key() + ['movement_id' => $movement->id, 'expected' => 1]);
        $returnLine = ['line_id' => $case->lines()->sole()->id];
        $return->execute($operator, $case, 'receive', $key() + $returnLine + $reason + ['received' => 1]);
        $return->execute($operator, $case, 'inspect', $key() + $returnLine + $reason + [
            'classification' => 'conforming', 'lot' => 'LOTE-NUEVO',
        ]);

        JointCutDemo::exerciseIntegration($connection, $firstDispatch, $records['LOTE-NUEVO']['stock']->item);
        JointCutDemo::createPortalExample($customer, $admin, $case);
        JointCutDemo::createBillingExample($admin);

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
$customer = User::query()->where('email', 'cliente@conjunto-wms.test')->sole();
$run = GuidedPickingRun::query()->whereNull('continued_from_id')
    ->whereHas('order', fn ($query) => $query->where('client_id', $customer->client_id))->sole();
$jobs = DB::table('packing_jobs')->where('client_id', $customer->client_id)->orderBy('id')->get();
if (getenv('DB_PORT') === '33709' && ! WarehousePlanRevision::query()->exists()) {
    $actor = User::query()->where('email', 'admin@conjunto-wms.test')->sole();
    JointCutDemo::createWarehousePlan($actor, Warehouse::query()->findOrFail($run->task->warehouse_id));
}
$atlas = Client::query()->where('name', 'Atlas 3PL · Laboratorio')->sole();
$manifests = DispatchManifest::query()->orderBy('id')->get();

echo json_encode([
    'portada' => route('lab.joint', [], false),
    'recepcion' => route('goods-receipts.index', [], false),
    'stock' => route('stock.index', [], false),
    'picking' => route('picking.index', ['scope' => $run->task->client_id.':'.$run->task->warehouse_id], false),
    'packing_126' => route('packing.show', $jobs[0]->id, false),
    'packing_9' => route('packing.show', $jobs[1]->id, false),
    'expedicion_126' => route('dispatch-manifests.show', $manifests[0], false),
    'expedicion_9' => route('dispatch-manifests.show', $manifests[1], false),
    'transporte' => route('carrier-deliveries.index', [], false),
    'devolucion' => route('returns.show', ReturnCase::query()->sole(), false),
    'inventario' => route('stock.counts.show', StockInventorySession::query()->where('mode', 'blind')->sole(), false),
    'portal' => route('dashboard', [], false),
    'equipo' => route('client-portal.team.index', [], false),
    'comunicaciones' => route('client-portal.communications', [], false),
    'informes' => route('client-portal.reports.index', [], false),
    'facturacion' => route('logistics-billing.index', ['client_id' => $atlas->id, 'month' => '2026-11'], false),
    'integraciones' => route('integration-admin.index', [], false),
], JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES).PHP_EOL;
