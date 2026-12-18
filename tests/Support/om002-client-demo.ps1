param(
    [ValidateSet('Seed', 'Serve')]
    [string]$Mode = 'Seed'
)
$ErrorActionPreference = 'Stop'
Push-Location (Join-Path $PSScriptRoot '../..')
try {
    if ((Test-Path .env) -or (Test-Path bootstrap/cache/config.php) -or (Test-Path public/hot)) {
        throw 'Usa un worktree de laboratorio sin .env, configuración compilada ni un servidor Vite ajeno.'
    }
    if ($env:WMS_OM002_DEMO_APP_KEY -notmatch '^base64:[A-Za-z0-9+/]{43}=$') {
        throw 'Define WMS_OM002_DEMO_APP_KEY como una clave efímera local de Laravel.'
    }
    if ($Mode -eq 'Seed' -and (!$env:WMS_OM002_DEMO_PASSWORD -or $env:WMS_OM002_DEMO_PASSWORD.Length -lt 16)) {
        throw 'Define WMS_OM002_DEMO_PASSWORD con una contraseña ficticia de al menos 16 caracteres.'
    }

    $name = 'maximo-om002-hilo6'
    $container = (docker inspect $name | ConvertFrom-Json)[0]
    $binding = $container.HostConfig.PortBindings.'3306/tcp'[0]
    if ($container.Name -ne "/$name" -or $container.State.Status -ne 'running' -or
        $binding.HostIp -ne '127.0.0.1' -or $binding.HostPort -ne '33756' -or
        $container.Config.Env -notcontains 'MYSQL_DATABASE=wms_om002_hilo6') {
        throw 'Se requiere el contenedor aislado maximo-om002-hilo6 en 127.0.0.1:33756.'
    }

    $env:APP_ENV = 'local'
    $env:APP_URL = 'http://127.0.0.1:19456'
    $env:APP_DEBUG = 'false'
    $env:APP_KEY = $env:WMS_OM002_DEMO_APP_KEY
    $env:LARAVEL_STORAGE_PATH = (Resolve-Path storage).Path
    $env:DB_CONNECTION = 'mysql'
    $env:DB_HOST = '127.0.0.1'
    $env:DB_PORT = '33756'
    $env:DB_DATABASE = 'wms_om002_hilo6_demo'
    $env:DB_URL = ''
    $env:DB_SOCKET = ''
    $env:DB_USERNAME = 'root'
    $env:DB_PASSWORD = ($container.Config.Env | Where-Object { $_ -clike 'MYSQL_ROOT_PASSWORD=*' }).Substring('MYSQL_ROOT_PASSWORD='.Length)
    $env:MAIL_MAILER = 'array'
    $env:QUEUE_CONNECTION = 'sync'
    $env:CACHE_STORE = 'array'
    $env:SESSION_DRIVER = 'file'
    $env:SESSION_COOKIE = 'wms_om002_hilo6_demo'
    $env:WMS_CLIENT_BILLING_ENABLED = 'true'
    $env:WMS_BUYER_PORTAL_ENABLED = 'true'
    $env:WMS_INTEGRATIONS_LAB_ENABLED = 'true'
    $env:WMS_PUTAWAY_LABORATORY = 'false'
    $env:WMS_PICKING_LABORATORY = 'false'
    $env:WMS_PICKING_WAVES_LABORATORY = 'false'
    $env:WMS_PICKING_REPLENISHMENT_LABORATORY = 'false'
    $env:WMS_ORDER_PROCESS_LABORATORY = 'false'

    if ($Mode -eq 'Seed') {
        php -r '$connection = new PDO("mysql:host=127.0.0.1;port=33756", getenv("DB_USERNAME"), getenv("DB_PASSWORD")); $connection->exec("CREATE DATABASE IF NOT EXISTS wms_om002_hilo6_demo CHARACTER SET utf8mb4");'
        if ($LASTEXITCODE) { exit $LASTEXITCODE }
        php artisan migrate --no-interaction
        if ($LASTEXITCODE) { exit $LASTEXITCODE }
        php tests/Support/seed-om002-client-demo.php
        exit $LASTEXITCODE
    }

    if (!(Test-Path -LiteralPath storage/app/private/om002-demo/operaciones.json) -or !(Test-Path -LiteralPath public/build/manifest.json)) {
        throw 'Prepara primero los datos ficticios y los activos Vite del corte.'
    }
    php artisan serve --host=127.0.0.1 --port=19456 --no-reload
    exit $LASTEXITCODE
} finally {
    Pop-Location
}
