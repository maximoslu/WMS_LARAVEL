param(
    [ValidateSet('sqlite', 'load', 'restored', 'focus', 'race')]
    [string] $Mode = 'sqlite'
)

$u15Root = (Resolve-Path (Join-Path $PSScriptRoot '../..')).Path
if ((Get-Location).Path -ne $u15Root -or (Test-Path .env) -or (Test-Path bootstrap/cache/config.php) -or -not (Test-Path vendor/autoload.php)) {
    throw 'Ejecuta el arnés desde un worktree con dependencias, sin .env ni caché de configuración'
}

if (Test-Path .env.testing) {
    git ls-files --error-unmatch -- .env.testing | Out-Null
    if ($LASTEXITCODE -ne 0) { throw 'El perfil de pruebas debe ser el versionado' }
    git diff --quiet HEAD -- .env.testing
    if ($LASTEXITCODE -ne 0) { throw 'El perfil .env.testing difiere de HEAD' }
}

$env:APP_KEY = ([xml](Get-Content phpunit.xml -Raw)).phpunit.php.env.Where({ $_.name -eq 'APP_KEY' }).value
$env:APP_ENV = 'testing'
$env:APP_DEBUG = 'false'
$env:APP_URL = 'http://127.0.0.1:18775'
$env:WMS_INTEGRATIONS_LAB_ENABLED = if ($Mode -in @('load', 'restored')) { 'true' } else { 'false' }
$env:DECA_DISPATCH_ENABLED = 'false'
$env:MAIL_MAILER = 'array'
$env:QUEUE_CONNECTION = 'sync'
$env:CACHE_STORE = 'array'
$env:SESSION_DRIVER = 'array'
$env:DB_URL = ''
$env:DB_SOCKET = ''
$env:DB_CONNECTION = 'sqlite'
$env:DB_DATABASE = ':memory:'
if ($Mode -eq 'sqlite') { return }

$labU15 = docker inspect --format '{{index .Config.Labels "maximo.wms.lab"}} {{(index (index .NetworkSettings.Ports "3306/tcp") 0).HostIp}} {{(index (index .NetworkSettings.Ports "3306/tcp") 0).HostPort}} {{.State.Running}}' maximo-h4-u15-lab
if ($LASTEXITCODE -ne 0 -or $labU15 -ne 'u15-hilo4 127.0.0.1 33715 true') {
    throw 'MySQL U15 debe ser el contenedor ficticio etiquetado y limitado a 127.0.0.1:33715'
}
$env:DB_CONNECTION = 'mysql'
$env:DB_HOST = '127.0.0.1'
$env:DB_PORT = '33715'
$env:DB_DATABASE = "wms_h4_u15_$Mode"
$env:DB_USERNAME = 'root'
$env:DB_PASSWORD = ''
