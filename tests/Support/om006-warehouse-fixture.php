<?php

use App\Models\GoodsReceipt;
use App\Models\OperationalTask;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\OperationalTasks\TaskCommands;
use App\Services\Pda\PdaIdentity;
use Database\Seeders\U15OperationalLabSeeder;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

$root = dirname(__DIR__, 2);
if (file_exists($root.'/.env') || file_exists($root.'/bootstrap/cache/config.php')
    || getenv('APP_ENV') !== 'testing' || getenv('DB_CONNECTION') !== 'mysql'
    || getenv('DB_HOST') !== '127.0.0.1' || getenv('DB_PORT') !== '33795'
    || getenv('DB_DATABASE') !== 'wms_u15_demo' || getenv('DB_URL') || getenv('DB_SOCKET')) {
    throw new RuntimeException('Este ensayo exige el MySQL desechable de OM-006 en loopback.');
}

require $root.'/vendor/autoload.php';
$app = require $root.'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
U15OperationalLabSeeder::requireLaboratory();

if (($argv[1] ?? null) === '--snapshot') {
    foreach (['stock_pallets', 'stock_reservations', 'logistic_units', 'inventory_movements'] as $table) {
        $rows = DB::table($table)->orderBy('id')->get();
        echo $table.' '.$rows->count().' '.hash('sha256', $rows->toJson()).PHP_EOL;
    }

    return;
}

$pin = getenv('WMS_OM006_PDA_PIN');
if (! $pin || ! preg_match('/\A[0-9]{6,12}\z/', $pin)
    || OperationalTask::query()->where('occurrence', 'like', 'om006-%')->exists()) {
    throw new RuntimeException('Define el PIN sintético y carga esta fixture una sola vez.');
}

DB::transaction(function () use ($pin): void {
    $admin = User::query()->where('email', 'admin-u15@example.test')->sole();
    $operator = User::query()->where('email', 'manana-u15@example.test')->sole();
    $commands = app(TaskCommands::class);
    $key = fn () => Str::uuid()->toString();

    foreach (['NORTE' => 'NIMBO', 'SUR' => 'DELTA'] as $site => $client) {
        $warehouse = Warehouse::query()->where('code', 'U15-'.$site)->sole();
        $origin = GoodsReceipt::query()->where('receipt_number', 'LAB-U15-ENT-'.$client)->sole();
        $scope = ['client_id' => $origin->client_id, 'warehouse_id' => $warehouse->id];
        $create = fn (string $suffix, string $priority, string $instruction): int => $commands->create($admin, $scope + [
            'operation_key' => $key(), 'kind' => 'recepcion', 'source_type' => 'receipt', 'source_id' => $origin->id,
            'occurrence' => 'om006-'.strtolower($site).'-'.$suffix, 'priority' => $priority,
            'steps' => [['kind' => 'check', 'required' => true, 'instruction' => $instruction]],
        ])['task_id'];
        $pending = $create('pendiente', 'normal', 'Coteja la documentación ficticia de la entrada.');
        $commands->execute($admin, $pending, ['operation_key' => $key(), 'action' => 'assign', 'version' => 1, 'assignee_id' => $operator->id]);
        if ($site !== 'NORTE') {
            continue;
        }

        app(PdaIdentity::class)->savePin($admin, $scope + ['user_id' => $operator->id, 'pin' => $pin]);
        $incident = $create('incidencia', 'urgent', 'Coteja el acceso al pasillo ficticio.');
        $session = hash('sha256', 'OM006 sesión sintética inicial');
        $assignment = $commands->acquire($operator, $incident, ['operation_key' => $key(), 'version' => 1], $session);
        $started = $commands->execute($operator, $incident, ['operation_key' => $key(), 'action' => 'start',
            'assignment_id' => $assignment['assignment']['id'], 'version' => $assignment['version']], $session);
        $commands->execute($admin, $incident, ['operation_key' => $key(), 'action' => 'incident',
            'version' => $started['version'], 'reason' => 'Ensayo OM-006: pasillo ficticio sin acceso.']);
    }
});
