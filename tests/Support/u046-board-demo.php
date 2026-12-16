<?php

use App\Models\Client;
use App\Models\OperationalTask;
use App\Models\OperationalTaskScope;
use App\Models\Role;
use App\Models\User;
use App\Models\Warehouse;
use Illuminate\Contracts\Console\Kernel as ConsoleKernel;
use Illuminate\Contracts\Http\Kernel as HttpKernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;

$root = dirname(__DIR__, 2);
$seeding = PHP_SAPI === 'cli' && ($argv[1] ?? null) === '--seed';
$serving = PHP_SAPI === 'cli-server'
    && ($_SERVER['SERVER_PORT'] ?? null) === '18446'
    && ($_SERVER['REMOTE_ADDR'] ?? null) === '127.0.0.1';

if (! $seeding && ! $serving) {
    http_response_code(404);
    exit(1);
}

$path = $serving ? parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH) : null;
$assignPath = $serving && preg_match('~^/gestion/panel-turno/[1-9][0-9]*/asignacion$~D', (string) $path);
if ($serving && $_SERVER['REQUEST_METHOD'] !== 'GET' && ! ($assignPath && $_SERVER['REQUEST_METHOD'] === 'POST')) {
    http_response_code(405);
    exit;
}
if (in_array($path, ['/brand/maximo-logo-horizontal.png', '/brand/maximo-icon.png', '/favicon.ico'], true)) {
    return false;
}
if ($serving && ! $assignPath && ! in_array($path, ['/', '/panel-turno', '/gestion/panel-turno'], true)) {
    http_response_code(404);
    exit;
}
if (file_exists($root.'/.env') || file_exists($root.'/.env.u046-isolated') || file_exists($root.'/.env.u046-isolated.u046-demo') || file_exists($root.'/bootstrap/cache/config.php')) {
    http_response_code(503);
    exit("Usa el worktree limpio de U04.6, sin ficheros de entorno ni configuración cacheada.\n");
}

$lab = $root.'/storage/framework/cache';
$database = $lab.'/u046-shift-board-candidate.sqlite';
$keyFile = $lab.'/u046-candidate-key';
if ($seeding && ! is_file($keyFile)) {
    file_put_contents($keyFile, 'base64:'.base64_encode(random_bytes(32)), LOCK_EX);
}
if (! is_file($keyFile) || ! is_file($database) && ! $seeding) {
    http_response_code(503);
    exit("Crea primero el laboratorio con php tests/Support/u046-board-demo.php --seed.\n");
}
if (! is_file($database) && (! $seeding || ! touch($database))) {
    http_response_code(503);
    exit("Crea primero los datos ficticios con php tests/Support/u046-board-demo.php --seed.\n");
}

foreach ([
    'APP_ENV' => 'u046-demo',
    'APP_CONFIG_CACHE' => $root.'/bootstrap/cache/u046-demo-config.php',
    'APP_ROUTES_CACHE' => $root.'/bootstrap/cache/u046-demo-routes.php',
    'DB_CONNECTION' => 'sqlite',
    'DB_URL' => '',
    'DB_DATABASE' => $database,
    'APP_KEY' => file_get_contents($keyFile),
    'SESSION_DRIVER' => 'file',
    'SESSION_COOKIE' => 'wms_u046_demo',
    'SESSION_SECURE_COOKIE' => 'false',
    'CACHE_STORE' => 'array',
] as $key => $value) {
    putenv("$key=$value");
    $_ENV[$key] = $_SERVER[$key] = $value;
}
if (file_exists($_ENV['APP_CONFIG_CACHE']) || file_exists($_ENV['APP_ROUTES_CACHE'])) {
    http_response_code(503);
    exit("La demostración requiere rutas y configuración sin cachear.\n");
}

require $root.'/vendor/autoload.php';
$app = require $root.'/bootstrap/app.php';
$app->loadEnvironmentFrom('.env.u046-isolated');

if ($seeding) {
    $kernel = $app->make(ConsoleKernel::class);
    $code = $kernel->call('migrate', ['--force' => true]);
    if ($code !== 0) {
        echo $kernel->output();
        exit($code);
    }

    DB::transaction(function (): void {
        if (OperationalTask::query()->exists()) {
            return;
        }

        foreach (Role::defaults() as $role) {
            Role::query()->firstOrCreate(['slug' => $role['slug']], $role);
        }

        $administrator = demoUser('Mesa de operaciones', 'mesa', Role::ADMINISTRACION);
        $operators = [
            demoUser('Alicia Vega', 'alicia', Role::ALMACEN),
            demoUser('Diego Mora', 'diego', Role::ALMACEN),
            demoUser('Lucía Vidal', 'lucia', Role::ALMACEN),
            demoUser('Nicolás Ríos', 'nicolas', Role::ALMACEN),
        ];

        $clients = [
            Client::factory()->create(['name' => 'Atlas Demo', 'code' => 'ATLAS-DEMO']),
            Client::factory()->create(['name' => 'Litoral Demo', 'code' => 'LITORAL-DEMO']),
            Client::factory()->create(['name' => 'Norte Demo', 'code' => 'NORTE-DEMO']),
        ];
        $warehouses = [
            Warehouse::factory()->create(['name' => 'Nave 01 · Central', 'code' => 'DEMO-01', 'client_id' => null]),
            Warehouse::factory()->for($clients[1])->create(['name' => 'Nave 02 · Expedición', 'code' => 'DEMO-02']),
        ];
        $pairs = [[$clients[0], $warehouses[0]], [$clients[1], $warehouses[0]], [$clients[1], $warehouses[1]], [$clients[2], $warehouses[0]]];
        foreach ($pairs as [$client, $warehouse]) {
            foreach ([$administrator, ...$operators] as $user) {
                OperationalTaskScope::query()->create([
                    'user_id' => $user->id, 'client_id' => $client->id, 'warehouse_id' => $warehouse->id, 'enabled' => true,
                ]);
            }
        }

        $states = ['blocked', 'active', 'pending', 'assigned', 'paused', 'active', 'closed', 'pending', 'active', 'closed', 'assigned', 'pending'];
        $kinds = ['preparación de pedido', 'reposición', 'recuento', 'recepción', 'expedición', 'ubicación'];
        $reasons = ['Palé en revisión por embalaje dañado', 'Ubicación ocupada durante la comprobación', 'Diferencia entre etiqueta y lote'];
        $at = now()->toImmutable();

        for ($i = 0; $i < 44; $i++) {
            $state = $states[$i % count($states)];
            [$client, $warehouse] = $pairs[($i + intdiv($i, 7)) % count($pairs)];
            $operator = $operators[($i + intdiv($i, 5)) % count($operators)];
            $started = in_array($state, ['pending', 'assigned'], true) ? null : $at->subMinutes(6 + $i);
            $expires = match ($state) {
                'active' => $at->addHours(2)->addMinutes($i),
                'assigned' => $i === 3 ? null : $at->addHours(2)->addMinutes($i),
                'paused' => $at->subMinutes(1 + $i),
                'blocked' => $i % 3 === 0 ? $at->subMinutes(2 + $i) : $at->addHour(),
                default => null,
            };
            $task = OperationalTask::query()->create([
                'client_id' => $client->id, 'warehouse_id' => $warehouse->id, 'created_by' => $administrator->id,
                'assignee_id' => $state === 'pending' ? null : $operator->id,
                'kind' => $kinds[$i % count($kinds)], 'source_type' => 'dispatch', 'source_id' => $i + 1,
                'occurrence' => 'demo', 'creation_key' => (string) Str::uuid(), 'version' => 1,
                'priority' => [1, 1, 2, 2, 3, 3, 4][$i % 7],
                'status' => match ($state) {
                    'pending', 'assigned' => OperationalTask::PENDING,
                    'active' => OperationalTask::IN_PROGRESS,
                    'paused' => OperationalTask::PAUSED,
                    'blocked' => OperationalTask::INCIDENT,
                    'closed' => OperationalTask::CLOSED,
                },
                'started_at' => $started, 'created_at' => $at->subMinutes(120 - $i),
                'closed_at' => $state === 'closed' ? $at->subMinutes(3 + $i) : null,
                'closed_by' => $state === 'closed' ? $operator->id : null,
                'assignment_id' => $expires ? (string) Str::uuid() : null,
                'assignment_session_hash' => $expires ? hash('sha256', 'demo-'.$i) : null,
                'assignment_expires_at' => $expires,
            ]);

            if ($state === 'blocked') {
                $key = (string) Str::uuid();
                $task->events()->create([
                    'actor_id' => $operator->id, 'action' => 'incident',
                    'previous_status' => OperationalTask::IN_PROGRESS, 'new_status' => OperationalTask::INCIDENT,
                    'operation_key' => $key, 'correlation_id' => $key, 'fingerprint' => hash('sha256', $key),
                    'reason' => $reasons[intdiv($i, count($states)) % count($reasons)], 'result' => [],
                ]);
            }
        }
    });

    echo "Demostración U04.6: SQLite aislado preparado.\n";
    exit;
}

$kernel = $app->make(HttpKernel::class);
$request = Request::capture();
$app->instance('request', $request);
$kernel->bootstrap();
Auth::setUser(User::query()->where('email', 'mesa@u046.example.test')->firstOrFail());
$request->attributes->set('shift_board_demo', true);
Route::get('/', fn () => redirect()->route('shift-board.index'));
Route::get('/panel-turno', fn () => redirect()->route('shift-board.index'));
$response = $kernel->handle($request);
$response->send();
$kernel->terminate($request, $response);

function demoUser(string $name, string $address, string $role): User
{
    return User::factory()->create([
        'name' => $name, 'email' => $address.'@u046.example.test',
        'role_id' => Role::query()->where('slug', $role)->valueOrFail('id'),
    ]);
}
