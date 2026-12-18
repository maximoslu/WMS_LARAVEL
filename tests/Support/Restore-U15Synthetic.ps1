$ErrorActionPreference = 'Stop'
$rootU15 = (Get-Location).Path
$workU15 = Join-Path $rootU15 ('storage/logs/u15-restore-' + [guid]::NewGuid().ToString('N'))
$sourceU15 = Join-Path $workU15 'source'
$targetU15 = Join-Path $workU15 'target'
$fixtureU15 = 'tests/Support/run-u15-load-mysql.php'
$mysqlU15 = 'maximo-h4-u15-lab'
$reportU15 = [ordered]@{}

function Invoke-U15([scriptblock] $Step) {
    & $Step
    if ($LASTEXITCODE -ne 0) { throw "Falló la operación local U15: $Step" }
}

. ./tests/Support/U15Lab.ps1 load
$emptyU15 = Invoke-U15 { docker exec $mysqlU15 mysql -NBe 'SHOW TABLES FROM wms_h4_u15_load' }
if (-not $emptyU15) { throw 'Primero ejecuta migrate y siembra la base de carga con almacenamiento exclusivo' }
$existingU15 = Invoke-U15 { docker exec $mysqlU15 mysql -NBe "SELECT SCHEMA_NAME FROM INFORMATION_SCHEMA.SCHEMATA WHERE SCHEMA_NAME='wms_h4_u15_restored'" }
if ($existingU15) { throw 'El esquema de prueba de destino ya existe. Usa otro contenedor U15 recién preparado' }

$env:LARAVEL_STORAGE_PATH = Join-Path $rootU15 'storage/logs/u15-load-files'
$fileU15 = Join-Path $env:LARAVEL_STORAGE_PATH 'app/private/u15-evidencias/control.txt'
if (-not (Test-Path -LiteralPath $fileU15)) { throw 'Falta la evidencia sintética del paso seed' }
New-Item -ItemType Directory -Path $sourceU15,$targetU15 | Out-Null
$beforeU15 = Invoke-U15 { php $fixtureU15 snapshot }

$backupU15 = [System.Diagnostics.Stopwatch]::StartNew()
Invoke-U15 { docker exec $mysqlU15 mysqldump --single-transaction --skip-comments --order-by-primary --no-tablespaces --set-gtid-purged=OFF --result-file=/tmp/u15-source.sql wms_h4_u15_load }
Invoke-U15 { docker cp "${mysqlU15}:/tmp/u15-source.sql" (Join-Path $sourceU15 'database.sql') }
Invoke-U15 { tar -cf (Join-Path $sourceU15 'files.tar') -C $env:LARAVEL_STORAGE_PATH app/private }
$backupU15.Stop()

$restoreU15 = [System.Diagnostics.Stopwatch]::StartNew()
Invoke-U15 { docker exec $mysqlU15 mysql -e 'CREATE DATABASE wms_h4_u15_restored CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci' }
Invoke-U15 { docker exec $mysqlU15 sh -c 'mysql wms_h4_u15_restored < /tmp/u15-source.sql' }
. ./tests/Support/U15Lab.ps1 restored
$env:LARAVEL_STORAGE_PATH = $targetU15
Invoke-U15 { tar -xf (Join-Path $sourceU15 'files.tar') -C $targetU15 }
$afterU15 = Invoke-U15 { php $fixtureU15 snapshot }
Invoke-U15 { docker exec $mysqlU15 mysqldump --single-transaction --skip-comments --order-by-primary --no-tablespaces --set-gtid-purged=OFF --result-file=/tmp/u15-restored.sql wms_h4_u15_restored }
Invoke-U15 { docker cp "${mysqlU15}:/tmp/u15-restored.sql" (Join-Path $targetU15 'database.sql') }
$restoreU15.Stop()
$sourceSqlUx = Get-FileHash (Join-Path $sourceU15 'database.sql')
$targetSqlUx = Get-FileHash (Join-Path $targetU15 'database.sql')
if ($sourceSqlUx.Hash -ne $targetSqlUx.Hash -or ($beforeU15 -join "`n") -ne ($afterU15 -join "`n")) {
    throw 'La copia restaurada difiere del esquema o del documento sintético de origen'
}
$reportU15.snapshot = ($afterU15 -join "`n" | ConvertFrom-Json)
$reportU15.backup_seconds = [math]::Round($backupU15.Elapsed.TotalSeconds, 2)
$reportU15.restore_and_verify_seconds = [math]::Round($restoreU15.Elapsed.TotalSeconds, 2)
$reportU15.database_bytes = (Get-Item $sourceSqlUx.Path).Length
$reportU15.database_sha256 = $sourceSqlUx.Hash
$reportU15 | ConvertTo-Json -Depth 8

# Cada paso usa un proceso nuevo. El primer envío falla y persiste para el reintento posterior.
New-Item -ItemType Directory -Force -Path (Join-Path $targetU15 'logs') | Out-Null
Invoke-U15 { php artisan integrations:work }
Invoke-U15 { php artisan integrations:work }
Start-Sleep -Seconds 31
Invoke-U15 { php artisan integrations:work }
Invoke-U15 { php artisan integrations:work }
Invoke-U15 { php $fixtureU15 assert-recovered }
