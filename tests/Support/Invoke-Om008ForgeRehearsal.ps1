[CmdletBinding()]
param(
    [Parameter(Mandatory)]
    [string] $ClassicRoot,

    [ValidatePattern('^wms_om008_maestro_[a-z0-9_]+$')]
    [string] $Schema = 'wms_om008_maestro_upgrade',

    [ValidateSet('Prepare', 'Exercise')]
    [string] $Stage = 'Exercise'
)

$ErrorActionPreference = 'Stop'
$candidate = (Resolve-Path (Join-Path $PSScriptRoot '../..')).Path
$classic = (Resolve-Path -LiteralPath $ClassicRoot).Path
$classicSha = git -C $classic rev-parse HEAD
if ($LASTEXITCODE -or $classicSha -ne '997556d11d110c66f8d6fdd7e3eaebb74eefdfe6' -or $classic -eq $candidate) {
    throw 'Se requiere el checkout clásico acreditado e independiente.'
}
foreach ($root in @($classic, $candidate)) {
    if ((Test-Path (Join-Path $root '.env')) -or (Test-Path (Join-Path $root 'bootstrap/cache/config.php'))) {
        throw 'El ensayo requiere checkouts de laboratorio sin .env ni caché compartido.'
    }
}
$binding = docker port wms-corte5-h3 3306/tcp
if ($LASTEXITCODE -or $binding -ne '127.0.0.1:33710' -or !$env:DB_USERNAME -or !$env:DB_PASSWORD) {
    throw 'Se requiere el MySQL propio de laboratorio y su acceso en la sesión.'
}
foreach ($name in 'DB_URL', 'DB_SOCKET', 'DB_READ_HOST', 'DB_WRITE_HOST', 'ASSET_URL') {
    Remove-Item "Env:$name" -ErrorAction SilentlyContinue
}
[xml] $testConfig = Get-Content -LiteralPath (Join-Path $candidate 'phpunit.xml') -Raw
$env:APP_KEY = ($testConfig.phpunit.php.env | Where-Object { $_.name -eq 'APP_KEY' }).value
$env:APP_ENV = 'testing'
$env:DB_CONNECTION = 'mysql'
$env:DB_HOST = '127.0.0.1'
$env:DB_PORT = '33710'
$env:DB_DATABASE = $Schema
$env:MAIL_MAILER = 'array'
$env:SESSION_DRIVER = 'array'
$env:QUEUE_CONNECTION = 'sync'
$env:CACHE_STORE = 'array'
foreach ($name in 'DECA_DISPATCH_ENABLED', 'WMS_CLIENT_PORTAL_SELF_SERVICE_ENABLED', 'WMS_PDA_GUIDED_RECEIPTS',
    'WMS_PICKING_LABORATORY', 'WMS_PUTAWAY_LABORATORY', 'WMS_PICKING_WAVES_LABORATORY',
    'WMS_PICKING_REPLENISHMENT_LABORATORY', 'WMS_INTEGRATIONS_LAB_ENABLED', 'WMS_CLIENT_BILLING_ENABLED',
    'WMS_PORTAL_INTEGRATIONS_ENABLED', 'WMS_BUYER_PORTAL_ENABLED', 'WMS_TRAINING_LAB_ENABLED',
    'WMS_ORDER_PROCESS_LABORATORY') {
    Set-Item "Env:$name" 'false'
}

function Set-LabPaths([string] $Root, [string] $Lane) {
    $relative = "storage/framework/testing/om008-$Schema-$Lane"
    $env:LARAVEL_STORAGE_PATH = Join-Path $Root $relative
    foreach ($directory in 'app/private', 'app/public', 'framework/cache/data', 'framework/sessions', 'framework/views', 'logs') {
        [IO.Directory]::CreateDirectory((Join-Path $env:LARAVEL_STORAGE_PATH $directory)) | Out-Null
    }
    $env:APP_PACKAGES_CACHE = "$relative/framework/cache/packages.php"
    $env:APP_SERVICES_CACHE = "$relative/framework/cache/services.php"
    $env:APP_CONFIG_CACHE = "$relative/framework/cache/config.php"
    $env:APP_ROUTES_CACHE = "$relative/framework/cache/routes.php"
    $env:APP_EVENTS_CACHE = "$relative/framework/cache/events.php"
}

function Assert-Exit([int] $Expected, [string] $Action) {
    if ($LASTEXITCODE -ne $Expected) {
        throw "$Action devuelve $LASTEXITCODE; se esperaba $Expected."
    }
}

$db = @'
<?php
$schema = getenv('DB_DATABASE');
$dsn = 'mysql:host=127.0.0.1;port=33710;charset=utf8mb4';
if (getenv('OM008_SQL_ACTION') !== 'create') {
    $dsn .= ';dbname='.$schema;
}
$db = new PDO($dsn, getenv('DB_USERNAME'), getenv('DB_PASSWORD'), [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
switch (getenv('OM008_SQL_ACTION')) {
    case 'create':
        if (! preg_match('/^wms_om008_maestro_[a-z0-9_]+$/D', $schema)) {
            throw new RuntimeException('Esquema de ensayo inválido');
        }
        $db->exec('CREATE DATABASE '.$schema.' CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');

        break;
    case 'count':
        echo $db->query('SELECT COUNT(*) FROM migrations')->fetchColumn(), PHP_EOL;

        break;
    case 'move':
    case 'restore':
        $direction = getenv('OM008_SQL_ACTION') === 'move' ? 1 : -1;
        $db->beginTransaction();
        $entries = $db->query("SELECT p.id, p.quantity_units FROM stock_pallets p JOIN clients c ON c.id=p.client_id WHERE c.code IN ('LAB-OM008-EDEL', 'LAB-OM008-TIAUTO') AND p.lot IN ('LAB-LOTE-EDEL', 'LAB-LOTE-TIAUTO') ORDER BY p.id FOR UPDATE")->fetchAll(PDO::FETCH_ASSOC);
        if (count($entries) !== 2 || (int) $entries[1]['quantity_units'] < 1) {
            throw new RuntimeException('Faltan dos partidas de ensayo para el fallo compensado');
        }
        $update = $db->prepare('UPDATE stock_pallets SET quantity_units = quantity_units+? WHERE id=?');
        $update->execute([$direction, $entries[0]['id']]);
        $update->execute([-$direction, $entries[1]['id']]);
        $db->commit();

        break;
    case 'total':
        echo $db->query('SELECT SUM(quantity_units) FROM stock_pallets')->fetchColumn(), PHP_EOL;

        break;
}
'@

function Invoke-LabSql([string] $Action) {
    $env:OM008_SQL_ACTION = $Action
    $db | php
    Assert-Exit 0 "SQL sintético $Action"
}

$health = @'
<?php
require getcwd().'/vendor/autoload.php';
$app = require getcwd().'/bootstrap/app.php';
$request = Illuminate\Http\Request::create(getenv('OM008_HTTP_PATH'), 'GET');
$response = $app->make(Illuminate\Contracts\Http\Kernel::class)->handle($request);
echo $response->getStatusCode(), PHP_EOL;
'@
function Test-Health([string] $Path) {
    $env:OM008_HTTP_PATH = $Path
    $health | php
    Assert-Exit 0 "HTTP sintético $Path"
}

Push-Location -LiteralPath $candidate
try {
    if ($Stage -eq 'Prepare') {
        Invoke-LabSql 'create'
        Push-Location -LiteralPath $classic
        try {
            Set-LabPaths $classic 'classic'
            php artisan migrate --no-interaction --force
            Assert-Exit 0 'Migración de la base anterior'
            php (Join-Path $PSScriptRoot 'om008-classic-upgrade-fixture.php')
            Assert-Exit 0 'Siembra clásica'
        } finally {
            Pop-Location
        }
        return
    }

    foreach ($root in @($classic, $candidate)) {
        if (!(Test-Path -LiteralPath (Join-Path $root 'public/build/manifest.json'))) {
            throw 'Falta el build local para el smoke de acceso.'
        }
    }
    if ((Invoke-LabSql 'count') -ne '90') { throw 'El ensayo debe comenzar con 90 migraciones.' }
    Set-LabPaths $candidate 'candidate'
    $manifests = Join-Path $env:LARAVEL_STORAGE_PATH 'manifests'
    [IO.Directory]::CreateDirectory($manifests) | Out-Null
    $before = Join-Path $manifests 'before.ndjson'
    $after = Join-Path $manifests 'after.ndjson'
    $different = Join-Path $manifests 'fault.ndjson'
    $recovered = Join-Path $manifests 'recovered.ndjson'
    $reconcile = Join-Path $PSScriptRoot 'reconcile-stock.php'
    php $reconcile capture $before classic
    Assert-Exit 0 'Captura antes de DDL'

    $env:APP_ENV = 'production'
    php artisan optimize --no-interaction
    Assert-Exit 0 'Optimización de la candidata'
    if ((Invoke-LabSql 'count') -ne '90') { throw 'La optimización alteró el esquema.' }
    php artisan migrate --no-interaction --force
    Assert-Exit 0 'Migración aditiva'
    if ((Invoke-LabSql 'count') -ne '128') { throw 'El esquema ampliado esperado es 128.' }

    $env:APP_ENV = 'testing'
    Set-LabPaths $candidate 'reconcile'
    php $reconcile capture $after classic
    Assert-Exit 0 'Captura después de DDL'

    $total = Invoke-LabSql 'total'
    Invoke-LabSql 'move'
    try {
        if ((Invoke-LabSql 'total') -ne $total) { throw 'El fallo simulado debe conservar el total físico.' }
        php $reconcile capture $different classic
        Assert-Exit 0 'Captura con alteración compensada'
        php $reconcile compare $before $different
        Assert-Exit 2 'La alteración compensada debe impedir la activación'
        Write-Output 'Activación bloqueada con total físico idéntico.'
    } finally {
        Invoke-LabSql 'restore'
    }

    php $reconcile compare $before $after
    Assert-Exit 0 'Conciliación tras DDL'
    Set-LabPaths $candidate 'candidate'
    if ((Test-Health '/up') -ne '200') { throw 'La candidata no da /up 200.' }
    if ((Test-Health '/__om008_failed_smoke__') -ne '404') { throw 'No se produjo el fallo HTTP controlado.' }

    Push-Location -LiteralPath $classic
    try {
        Set-LabPaths $classic 'return'
        if ((Test-Health '/up') -ne '200' -or (Test-Health '/login') -ne '200') {
            throw 'El código anterior no recuperó salud y acceso.'
        }
    } finally {
        Pop-Location
    }
    if ((Invoke-LabSql 'count') -ne '128') { throw 'El retorno no debe revertir el esquema.' }
    Set-LabPaths $candidate 'reconcile'
    php $reconcile capture $recovered classic
    Assert-Exit 0 'Captura tras retorno al código anterior'
    php $reconcile compare $before $recovered
    Assert-Exit 0 'Conciliación tras retorno'
    Write-Output "Retorno de código sobre esquema 128 conforme; saldo físico $total."
} finally {
    Pop-Location
}
