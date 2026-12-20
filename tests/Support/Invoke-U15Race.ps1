param(
    [Parameter(Mandatory)]
    [ValidateSet('reservas', 'pda', 'recepcion', 'picking', 'avanzado', 'facturacion', 'integraciones')]
    [string] $Scenario
)

$ErrorActionPreference = 'Stop'
. ./tests/Support/U15Lab.ps1 race
$scenariosU15 = @{
    reservas = @('33320','wms_u035_test','tests/Support/run-stock-reservations-concurrency-mysql.php')
    pda = @('33327','wms_u045_h1_race','tests/Integration/PdaConfirmationConcurrencyTest.php')
    recepcion = @('33452','wms_u052_h2_race','tests/Integration/GuidedPdaReceiptConcurrencyTest.php')
    picking = @('33671','wms_u06_picking_race_h1','tests/Integration/GuidedPickingConcurrencyTest.php')
    avanzado = @('33691','wms_u11_race','tests/Integration/AdvancedPickingConcurrencyTest.php')
    facturacion = @('33694','wms_billing_h2_race','tests/Integration/LogisticsBillingConcurrencyTest.php')
    integraciones = @('33715','wms_h4_u15_u10_race','tests/Integration/IntegrationOrderConcurrencyTest.php')
}
$portU15,$schemaU15,$scriptU15 = $scenariosU15[$Scenario]
$containerU15 = 'maximo-h4-u15-races'
if ($Scenario -eq 'integraciones') {
    $containerU15 = 'maximo-h4-u15-lab'
    $env:WMS_U10_CONCURRENCY_DB = '1'
    $env:WMS_INTEGRATIONS_LAB_ENABLED = 'true'
} else {
    $labelU15 = docker inspect --format '{{index .Config.Labels "maximo.wms.lab"}} {{.State.Running}}' $containerU15
    $bindingU15 = docker port $containerU15 '3306/tcp'
    if ($labelU15 -ne 'u15-hilo4-races true' -or $bindingU15 -notcontains "127.0.0.1:$portU15") {
        throw 'El puerto de la carrera no pertenece al contenedor etiquetado de U15'
    }
}

$env:DB_PORT = $portU15
$env:DB_DATABASE = $schemaU15
$env:LARAVEL_STORAGE_PATH = Join-Path (Get-Location) "storage/logs/u15-race-$Scenario-files"
foreach ($pathU15 in @('app/private','app/public','framework/cache/data','framework/sessions','framework/views','logs')) {
    New-Item -ItemType Directory -Force -Path (Join-Path $env:LARAVEL_STORAGE_PATH $pathU15) | Out-Null
}
docker exec $containerU15 mysql -e "CREATE DATABASE IF NOT EXISTS $schemaU15 CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"
if ($LASTEXITCODE -ne 0) { exit $LASTEXITCODE }
php artisan migrate --force | Select-Object -Last 4
if ($LASTEXITCODE -ne 0) { exit $LASTEXITCODE }
if ($Scenario -eq 'reservas') {
    php $scriptU15
} else {
    php vendor/bin/phpunit --do-not-cache-result --display-skipped $scriptU15
}
exit $LASTEXITCODE
