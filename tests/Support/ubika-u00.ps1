param(
    [Parameter(Mandatory = $true)]
    [ValidateSet('Init', 'Seed', 'Restore', 'MysqlTests', 'Concurrency', 'Check')]
    [string]$Action
)

# Run in a separate PowerShell process. Uses only the named disposable container.
$ErrorActionPreference = 'Stop'
Set-StrictMode -Version Latest
$u00Root = [IO.Path]::GetFullPath((Join-Path $PSScriptRoot '../..'))
Set-Location -LiteralPath $u00Root
$u00Private = Join-Path $u00Root 'storage/app/private/u00'
$u00PasswordPath = Join-Path $u00Private 'mysql-password.txt'
$u00Container = 'maximo-ubika-u00-mysql'
if (-not (Test-Path -LiteralPath $u00PasswordPath)) {
    throw 'Prepare the dedicated MySQL container and its ignored password file as documented in the U00 runbook.'
}
$u00ContainerInfo = docker inspect --format '{{index .Config.Labels "maximo.purpose"}}|{{(index (index .NetworkSettings.Ports "3306/tcp") 0).HostIp}}|{{(index (index .NetworkSettings.Ports "3306/tcp") 0).HostPort}}' $u00Container
if ($LASTEXITCODE -ne 0 -or $u00ContainerInfo -ne 'ubika-u00|127.0.0.1|33307') {
    throw 'Container identity, loopback binding or port differs from the U00 sandbox.'
}
$env:APP_ENV = 'testing'
$env:APP_KEY = 'base64:MTIzNDU2Nzg5MDEyMzQ1Njc4OTAxMjM0NTY3ODkwMTI='
$env:APP_URL = 'http://127.0.0.1'
$env:DB_CONNECTION = 'mysql'
$env:DB_HOST = '127.0.0.1'
$env:DB_PORT = '33307'
$env:DB_DATABASE = 'wms_ubika_u00'
$env:DB_USERNAME = 'root'
$env:DB_PASSWORD = [IO.File]::ReadAllText($u00PasswordPath).Trim()
$env:DB_URL = ''
$env:DB_PREFIX = ''
$env:DB_SOCKET = ''
$env:MYSQL_PWD = $env:DB_PASSWORD
$env:CACHE_STORE = 'array'
$env:SESSION_DRIVER = 'array'
$env:MAIL_MAILER = 'array'
$env:QUEUE_CONNECTION = 'sync'
$env:BREVO_API_KEY = ''
$env:OPENAI_API_KEY = ''
$env:GOOGLE_CALENDAR_ENABLED = 'false'
$env:DECA_DISPATCH_ENABLED = 'false'

function Invoke-U00Php {
    param([string[]]$PhpArguments)
    & php @PhpArguments
    if ($LASTEXITCODE -ne 0) { throw 'U00 PHP command failed. Inspect its output before continuing.' }
}

Invoke-U00Php @('tests/Support/ubika-u00.php', 'check')
switch ($Action) {
    'Init' { Invoke-U00Php @('tests/Support/ubika-u00.php', 'init') }
    'Seed' { Invoke-U00Php @('tests/Support/ubika-u00.php', 'seed') }
    'Restore' {
        Invoke-U00Php @('tests/Support/ubika-u00.php', 'manifest-source')
        $env:DB_DATABASE = 'wms_ubika_u00_restore'
        Invoke-U00Php @('tests/Support/ubika-u00.php', 'restore-empty')
        $u00Dump = Join-Path $u00Private 'synthetic-database.sql'
        docker exec --env MYSQL_PWD $u00Container mysqldump --user=root --single-transaction --routines --events --triggers --no-tablespaces --set-gtid-purged=OFF wms_ubika_u00 > $u00Dump
        if ($LASTEXITCODE -ne 0) { throw 'Synthetic dump failed.' }
        docker cp $u00Dump "${u00Container}:/tmp/u00-synthetic.sql"
        if ($LASTEXITCODE -ne 0) { throw 'Synthetic dump transfer failed.' }
        docker exec --env MYSQL_PWD $u00Container sh -c 'exec mysql --user=root wms_ubika_u00_restore < /tmp/u00-synthetic.sql'
        if ($LASTEXITCODE -ne 0) { throw 'Synthetic restore failed.' }
        $u00RestoredFiles = Join-Path $u00Private 'restore-files'
        if (Test-Path -LiteralPath $u00RestoredFiles) { throw 'Restored attachments already exist; do not overwrite evidence.' }
        Copy-Item -LiteralPath (Join-Path $u00Root 'storage/app/private/u00-fixtures') -Destination $u00RestoredFiles -Recurse
        Invoke-U00Php @('tests/Support/ubika-u00.php', 'manifest-restore')
        Get-FileHash -LiteralPath $u00Dump -Algorithm SHA256 | Select-Object Algorithm,Hash
    }
    'MysqlTests' {
        $env:DB_DATABASE = 'wms_ubika_u00_tests'
        Invoke-U00Php @('tests/Support/ubika-u00.php', 'check')
        Invoke-U00Php @('vendor/phpunit/phpunit/phpunit', '--colors=never', '--filter', 'GoodsReceiptManagementTest|ActualPalletQuantityPreparationTest|PartialDispatchClosureWithDecaTest|StockRelocationTest|StockInventorySessionTest|BackupModuleTest|RoleAccessTest|ClientGoodsReceiptDocumentTest', '--log-junit', 'storage/logs/u00-baseline-mysql.xml')
    }
    'Concurrency' {
        $env:DB_DATABASE = 'wms_ubika_u00_tests'
        Invoke-U00Php @('tests/Support/ubika-u00.php', 'check')
        Invoke-U00Php @('tests/Support/run-stock-concurrency-mysql.php')
        Invoke-U00Php @('tests/Support/run-stock-import-concurrency-mysql.php')
        Invoke-U00Php @('tests/Support/run-notification-concurrency-mysql.php')
    }
}
