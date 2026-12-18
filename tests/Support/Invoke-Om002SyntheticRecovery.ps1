param(
    [string] $GpgPath = 'C:/Program Files/Git/usr/bin/gpg.exe',
    [string] $VerificationImage = 'ddev/ddev-webserver:v1.24.2-jorgemonge1-built',
    [ValidateSet('OM002','OM008')]
    [string] $Round = 'OM002',
    [switch] $WithStockReconciliation
)

$ErrorActionPreference = 'Stop'
$root = (Get-Location).Path
$support = 'tests/Support/om002-synthetic-fixture.php'
$comparator = 'tests/Support/reconcile-stock.php'
$gpgControl = Join-Path (Split-Path -Parent $GpgPath) 'gpgconf.exe'
$offline = $Round -eq 'OM008'
$roundSlug = $Round.ToLowerInvariant()
$ports = if ($offline) { @(33814) } else { @(33754,19454,5204) }
if (-not (Test-Path .git -PathType Leaf) -or -not (Test-Path $support) -or -not (Test-Path vendor/autoload.php) -or
    (Test-Path .env) -or (Test-Path bootstrap/cache/config.php) -or -not (Test-Path $GpgPath -PathType Leaf) -or
    -not (Test-Path $gpgControl -PathType Leaf)) {
    throw 'Se requiere un worktree exclusivo, sin .env ni caché y con PHP, vendor y GnuPG locales'
}
git ls-files --error-unmatch -- .env.testing | Out-Null
if ($LASTEXITCODE -ne 0) { throw 'Falta el perfil sintético versionado' }
git diff --quiet HEAD -- .env.testing
if ($LASTEXITCODE -ne 0) { throw 'El perfil sintético difiere de HEAD' }
if (Get-NetTCPConnection -LocalPort $ports -State Listen -ErrorAction SilentlyContinue) {
    throw "Un puerto reservado para $Round ya está en uso"
}
if ($WithStockReconciliation -and (-not $offline -or -not (Test-Path -LiteralPath $comparator -PathType Leaf) -or
    -not (Test-Path tests/Support/StockReconciliation.php -PathType Leaf) -or
    -not (Test-Path tests/Support/StockReconciliationCoverage.php -PathType Leaf))) {
    throw 'La conciliación de inventario requiere OM008 y el comparador publicado de Hilo 1'
}

function Invoke-Lab([scriptblock] $Step) {
    & $Step
    if ($LASTEXITCODE -ne 0) { throw "Falló un paso del laboratorio con código $LASTEXITCODE" }
}

$dockerHost = if ($env:DOCKER_HOST -and -not $env:DOCKER_CONTEXT) {
    $env:DOCKER_HOST
} else {
    Invoke-Lab { docker context inspect --format '{{.Endpoints.docker.Host}}' }
}
if ($dockerHost -notmatch '^npipe:////\./pipe/(?:dockerDesktopLinuxEngine|docker_engine)$') {
    throw 'El ensayo requiere Docker Desktop local en Windows'
}

function Convert-LabGpgPath([string] $Path) {
    $converter = Join-Path (Split-Path -Parent $GpgPath) 'cygpath.exe'
    if (Test-Path -LiteralPath $converter -PathType Leaf) {
        return Invoke-Lab { & $converter -u $Path }
    }
    return $Path
}

function Wait-LabMysql([string] $Container, [string] $Socket) {
    for ($retry = 0; $retry -lt 45; $retry++) {
        $ready = docker exec $Container sh -c 'test "$(cat /proc/1/comm)" = mysqld && mysql -NBe "SELECT 1" --socket="$1"' sh $Socket 2>$null
        if ($LASTEXITCODE -eq 0 -and $ready -eq '1') { return }
        Start-Sleep -Seconds 2
    }
    throw "MySQL no alcanzó el estado definitivo en $Container"
}

function Get-LabDocuments([string] $Storage) {
    $app = Join-Path $Storage 'app'
    if (Get-ChildItem -LiteralPath $app -Force -Recurse -Attributes ReparsePoint) { throw 'Hay enlaces o montajes en los discos de laboratorio' }
    Get-ChildItem -LiteralPath $app -File -Force -Recurse | ForEach-Object {
        [pscustomobject]@{
            path = [IO.Path]::GetRelativePath($Storage, $_.FullName).Replace('\', '/')
            bytes = $_.Length
            sha256 = (Get-FileHash -LiteralPath $_.FullName).Hash
        }
    } | Sort-Object path
}

function Get-LabDiskBytes([string] $Directory) {
    $files = Get-ChildItem -LiteralPath $Directory -File -Force -Recurse
    return [long] ($files | Measure-Object Length -Sum).Sum
}

function Get-LabMysqlBytes([string] $Container) {
    $size = Invoke-Lab { docker exec $Container du -sk /var/lib/mysql }
    return [long] (($size -split '\s+')[0]) * 1KB
}

function Get-LabSchema([string] $Container, [string] $Socket) {
    $parts = @(
        "SELECT TABLE_NAME,TABLE_TYPE,COALESCE(ENGINE,''),COALESCE(TABLE_COLLATION,'') FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_SCHEMA=DATABASE() ORDER BY TABLE_NAME",
        "SELECT TABLE_NAME,ORDINAL_POSITION,COLUMN_NAME,COLUMN_TYPE,IS_NULLABLE,COALESCE(COLUMN_DEFAULT,'<NULL>'),COALESCE(COLLATION_NAME,''),EXTRA,GENERATION_EXPRESSION FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA=DATABASE() ORDER BY TABLE_NAME,ORDINAL_POSITION",
        "SELECT TABLE_NAME,INDEX_NAME,SEQ_IN_INDEX,COALESCE(COLUMN_NAME,''),NON_UNIQUE,COALESCE(SUB_PART,''),INDEX_TYPE,IS_VISIBLE,COALESCE(EXPRESSION,'') FROM INFORMATION_SCHEMA.STATISTICS WHERE TABLE_SCHEMA=DATABASE() ORDER BY TABLE_NAME,INDEX_NAME,SEQ_IN_INDEX",
        "SELECT TABLE_NAME,CONSTRAINT_NAME,COLUMN_NAME,ORDINAL_POSITION,COALESCE(REFERENCED_TABLE_NAME,''),COALESCE(REFERENCED_COLUMN_NAME,'') FROM INFORMATION_SCHEMA.KEY_COLUMN_USAGE WHERE TABLE_SCHEMA=DATABASE() ORDER BY TABLE_NAME,CONSTRAINT_NAME,ORDINAL_POSITION",
        "SELECT CONSTRAINT_NAME,TABLE_NAME,UPDATE_RULE,DELETE_RULE FROM INFORMATION_SCHEMA.REFERENTIAL_CONSTRAINTS WHERE CONSTRAINT_SCHEMA=DATABASE() ORDER BY TABLE_NAME,CONSTRAINT_NAME",
        "SELECT CONSTRAINT_NAME,CHECK_CLAUSE FROM INFORMATION_SCHEMA.CHECK_CONSTRAINTS WHERE CONSTRAINT_SCHEMA=DATABASE() ORDER BY CONSTRAINT_NAME",
        "SELECT TABLE_NAME,VIEW_DEFINITION,CHECK_OPTION,SECURITY_TYPE FROM INFORMATION_SCHEMA.VIEWS WHERE TABLE_SCHEMA=DATABASE() ORDER BY TABLE_NAME",
        "SELECT TRIGGER_NAME,EVENT_MANIPULATION,EVENT_OBJECT_TABLE,ACTION_ORDER,ACTION_STATEMENT,ACTION_TIMING FROM INFORMATION_SCHEMA.TRIGGERS WHERE TRIGGER_SCHEMA=DATABASE() ORDER BY TRIGGER_NAME",
        "SELECT ROUTINE_NAME,ROUTINE_TYPE,ROUTINE_DEFINITION,SQL_MODE,SECURITY_TYPE FROM INFORMATION_SCHEMA.ROUTINES WHERE ROUTINE_SCHEMA=DATABASE() ORDER BY ROUTINE_NAME",
        "SELECT EVENT_NAME,EVENT_DEFINITION,EVENT_TYPE,STATUS,ON_COMPLETION FROM INFORMATION_SCHEMA.EVENTS WHERE EVENT_SCHEMA=DATABASE() ORDER BY EVENT_NAME"
    )
    Invoke-Lab { docker exec $Container mysql --socket=$Socket -N -B --database=$schema -e ($parts -join '; ') }
}

function Export-LabSql([string] $Container, [string] $Socket, [string] $Target, [switch] $RowsOnly) {
    $extra = if ($RowsOnly) { @('--no-create-info','--skip-triggers') } else { @('--routines','--events','--triggers') }
    Invoke-Lab {
        docker exec $Container mysqldump --socket=$Socket --single-transaction --skip-comments --hex-blob --order-by-primary --set-gtid-purged=OFF --no-tablespaces @extra --result-file=/tmp/om002-export.sql $schema
    }
    Invoke-Lab { docker cp ($Container + ':/tmp/om002-export.sql') $Target }
}

$revision = (Invoke-Lab { git rev-parse HEAD }).Trim()
$schema = "wms_${roundSlug}_hilo4"
$run = [guid]::NewGuid().ToString('N').Substring(0, 10)
$source = "$roundSlug-h4-src-$run"
$target = "$roundSlug-h4-dst-$run"
$socketVolume = "$roundSlug-h4-socket-$run"
$sourceVolume = "$roundSlug-h4-seed-$run"
$labelValue = "$roundSlug-u00-h4"
$sourceSocket = if ($offline) { '/om008-seed/mysql.sock' } else { '/var/run/mysqld/mysqld.sock' }
$targetSocket = '/om002-socket/mysql.sock'
$lab = Join-Path (Split-Path -Parent $root) "laboratorio-$roundSlug-$run"
$custody = Join-Path ([IO.Path]::GetTempPath()) "$roundSlug-custodia-ficticia-$run"
$operator = Join-Path ([IO.Path]::GetTempPath()) "$roundSlug-exporter-public-$run"
$stage = Join-Path $lab 'export'
$sourceStorage = Join-Path $lab 'source-storage'
$restored = Join-Path $lab 'restored'
$delivery = Join-Path $lab 'received'
$paths = @($operator,$custody,$stage,$restored,$delivery)
$paths += @('app/private','app/public','framework/cache/data','framework/sessions','framework/views','logs' | ForEach-Object { Join-Path $sourceStorage $_ })
New-Item -ItemType Directory -Path $paths | Out-Null
$started = [System.Collections.Generic.List[string]]::new()
$times = [ordered]@{}
$watch = [Diagnostics.Stopwatch]::StartNew()
$eventScheduler = '--event-scheduler=OFF'
$drive = [IO.DriveInfo]::new([IO.Path]::GetPathRoot($lab))
$freeBefore = $drive.AvailableFreeSpace

function Confirm-LabMysqlIsolated([string] $Container) {
    if ((Invoke-Lab { docker inspect --format '{{.HostConfig.NetworkMode}}' $Container }) -ne 'none' -or
        (Invoke-Lab { docker port $Container })) {
        throw 'El servidor MySQL debe usar red none y carecer de puertos publicados'
    }
}

function Invoke-LabOfflinePhp([string] $Socket, [string] $Volume, [string] $Mount,
    [string] $Storage, [string] $InsideStorage, [switch] $WritableStorage, [string] $ReconciliationDirectory,
    [string[]] $Arguments) {
    $storageMode = if ($WritableStorage) { '' } else { ',readonly' }
    $phpArgs = @(
        'run','--rm','--pull','never','--network','none','--read-only','--tmpfs','/tmp','--entrypoint','/usr/bin/php8.4',
        '--mount',"type=bind,source=$root,target=/workspace,readonly",
        '--mount',"type=bind,source=$Storage,target=$InsideStorage$storageMode",
        '--mount',"type=volume,source=$Volume,target=$Mount,readonly",
        '--workdir','/workspace','--env','APP_ENV=testing','--env','APP_URL=http://127.0.0.1','--env','APP_DEBUG=false',
        '--env','DB_CONNECTION=mysql','--env',"DB_DATABASE=$schema",'--env','DB_USERNAME=root','--env','DB_PASSWORD=',
        '--env','DB_HOST=localhost','--env',"DB_SOCKET=$Socket",'--env',"LARAVEL_STORAGE_PATH=$InsideStorage",
        '--env','MAIL_MAILER=array','--env','QUEUE_CONNECTION=sync','--env','CACHE_STORE=array','--env','SESSION_DRIVER=array',
        '--env','WMS_INTEGRATIONS_LAB_ENABLED=false','--env','WMS_TRAINING_LAB_ENABLED=false',
        '--env','WMS_PICKING_LABORATORY=false','--env','WMS_ORDER_PROCESS_LABORATORY=false',
        '--env','DECA_DISPATCH_ENABLED=false','--env','LOG_CHANNEL=stderr','--env','VIEW_COMPILED_PATH=/tmp',
        '--env','APP_PACKAGES_CACHE=/tmp/packages.php','--env','APP_SERVICES_CACHE=/tmp/services.php'
    )
    if ($ReconciliationDirectory) {
        $phpArgs += @('--mount',"type=bind,source=$ReconciliationDirectory,target=/om008-reconciliation")
    }
    $phpArgs += @($VerificationImage) + $Arguments
    Invoke-Lab { docker @phpArgs }
}

try {
    Invoke-Lab { docker image inspect mysql:8.4 --format '{{.Id}}' } | Out-Null
    Invoke-Lab { docker image inspect $VerificationImage --format '{{.Id}}' } | Out-Null
    if ($offline) {
        Invoke-Lab { docker volume create --label "maximo.wms.lab=$labelValue" $sourceVolume } | Out-Null
        Invoke-Lab { docker run -d --pull never --name $source --label "maximo.wms.lab=$labelValue" --network none --mount "type=volume,source=$sourceVolume,destination=/om008-seed" --env MYSQL_ALLOW_EMPTY_PASSWORD=yes --env MYSQL_DATABASE=$schema mysql:8.4 $eventScheduler --skip-log-bin --skip-networking --socket=$sourceSocket } | Out-Null
    } else {
        Invoke-Lab { docker run -d --pull never --name $source --label "maximo.wms.lab=$labelValue" --publish 127.0.0.1:33754:3306 --env MYSQL_ALLOW_EMPTY_PASSWORD=yes --env MYSQL_DATABASE=$schema mysql:8.4 $eventScheduler --skip-log-bin } | Out-Null
    }
    $started.Add($source)
    if ($offline) {
        Confirm-LabMysqlIsolated $source
    } elseif ((Invoke-Lab { docker port $source '3306/tcp' }) -ne '127.0.0.1:33754') {
        throw 'Origen MySQL fuera del puerto de laboratorio'
    }
    Wait-LabMysql $source $sourceSocket

    if ($offline) {
        Invoke-LabOfflinePhp -Socket $sourceSocket -Volume $sourceVolume -Mount '/om008-seed' -Storage $sourceStorage -InsideStorage '/om008-source-storage' -WritableStorage -Arguments @('artisan','migrate','--force') | Set-Content (Join-Path $lab 'migrations.log')
        $fixture = Invoke-LabOfflinePhp -Socket $sourceSocket -Volume $sourceVolume -Mount '/om008-seed' -Storage $sourceStorage -InsideStorage '/om008-source-storage' -WritableStorage -Arguments @($support,'seed') | ConvertFrom-Json
    } else {
        $env:APP_ENV='testing'
        $env:APP_URL='http://127.0.0.1:19454'
        $env:APP_DEBUG='false'
        $env:APP_KEY=([xml](Get-Content phpunit.xml -Raw)).phpunit.php.env.Where({ $_.name -eq 'APP_KEY' }).value
        $env:DB_CONNECTION='mysql'
        $env:DB_HOST='127.0.0.1'
        $env:DB_PORT='33754'
        $env:DB_DATABASE=$schema
        $env:DB_USERNAME='root'
        $env:DB_PASSWORD=''
        $env:DB_URL=''
        $env:DB_SOCKET=''
        $env:MAIL_MAILER='array'
        $env:CACHE_STORE='array'
        $env:SESSION_DRIVER='array'
        $env:QUEUE_CONNECTION='sync'
        $env:WMS_INTEGRATIONS_LAB_ENABLED='false'
        $env:WMS_TRAINING_LAB_ENABLED='false'
        $env:WMS_PICKING_LABORATORY='false'
        $env:WMS_ORDER_PROCESS_LABORATORY='false'
        $env:DECA_DISPATCH_ENABLED='false'
        $env:LOG_CHANNEL='stderr'
        $env:LARAVEL_STORAGE_PATH=$sourceStorage
        Invoke-Lab { php artisan migrate --force } | Set-Content (Join-Path $lab 'migrations.log')
        $fixture = Invoke-Lab { php $support seed } | ConvertFrom-Json
    }
    $sourceMysqlBytes = Get-LabMysqlBytes $source
    $times.preparation_seconds=[Math]::Round($watch.Elapsed.TotalSeconds,2)

    $watch.Restart()
    $dump = Join-Path $stage 'database.sql'
    $rows = Join-Path $lab 'source.rows.sql'
    Export-LabSql $source $sourceSocket $dump
    Export-LabSql $source $sourceSocket $rows -RowsOnly
    $schemaSnapshot = @(Get-LabSchema $source $sourceSocket)
    $docs = @(Get-LabDocuments $sourceStorage)
    if ($docs.Count -lt 3) { throw 'El conjunto sintético no contiene los documentos esperados' }
    $stockFile = 'stock-reconciliation.ndjson'
    $archiveMembers = @('database.sql','manifest.json')
    $stockHash = $null
    if ($WithStockReconciliation) {
        Invoke-LabOfflinePhp -Socket $sourceSocket -Volume $sourceVolume -Mount '/om008-seed' -Storage $sourceStorage -InsideStorage '/om008-source-storage' -ReconciliationDirectory $stage -Arguments @($comparator,'capture',"/om008-reconciliation/$stockFile",'expanded') | Out-Null
        $stockHash = (Get-FileHash -LiteralPath (Join-Path $stage $stockFile)).Hash
        $archiveMembers += $stockFile
    }
    $manifest = [ordered]@{
        dataset="$Round exclusivamente sintético"
        revision=$revision
        scope='esquema completo WMS y todos los archivos de storage/app del laboratorio'
        sql_sha256=(Get-FileHash -LiteralPath $dump).Hash
        rows_sha256=(Get-FileHash -LiteralPath $rows).Hash
        stock_reconciliation_sha256=$stockHash
        files=$docs
        fixture=$fixture
    }
    $manifest | ConvertTo-Json -Depth 8 | Set-Content (Join-Path $stage 'manifest.json') -Encoding utf8NoBOM
    $plain = Join-Path $lab 'fixture.tar'
    Invoke-Lab { tar -cf $plain -C $stage @archiveMembers -C $sourceStorage app }
    $times.capture_seconds=[Math]::Round($watch.Elapsed.TotalSeconds,2)

    $watch.Restart()
    $identity = "$Round prueba $run <lab-$roundSlug-$run@example.invalid>"
    $keyArgs = @('--no-options','--batch','--yes','--homedir',(Convert-LabGpgPath $custody),'--pinentry-mode','loopback','--passphrase','')
    Invoke-Lab { & $GpgPath @keyArgs --quick-generate-key $identity rsa2048 sign 1d } | Out-Null
    $line = Invoke-Lab { & $GpgPath @keyArgs --with-colons --list-secret-keys $identity } | Where-Object { $_ -like 'fpr:*' } | Select-Object -First 1
    $fingerprint = ($line -split ':')[9]
    if ($fingerprint -notmatch '^[A-F0-9]{40}$') { throw 'No se obtuvo una identidad sintética válida' }
    Invoke-Lab { & $GpgPath @keyArgs --quick-add-key $fingerprint rsa2048 encr 1d } | Out-Null
    $public = Join-Path $operator 'recipient.asc'
    Invoke-Lab { & $GpgPath @keyArgs --armor --output (Convert-LabGpgPath $public) --export $fingerprint } | Out-Null
    $operatorArgs = @('--no-options','--batch','--yes','--homedir',(Convert-LabGpgPath $operator),'--no-auto-key-retrieve')
    Invoke-Lab { & $GpgPath @operatorArgs --import (Convert-LabGpgPath $public) } | Out-Null
    if (Invoke-Lab { & $GpgPath @operatorArgs --with-colons --list-secret-keys } | Where-Object { $_ -like 'sec:*' }) {
        throw 'El exportador contiene una clave privada'
    }
    $encrypted = Join-Path $lab 'fixture.tar.gpg'
    Invoke-Lab { & $GpgPath @operatorArgs --trust-model always --output (Convert-LabGpgPath $encrypted) --recipient $fingerprint --encrypt (Convert-LabGpgPath $plain) } | Out-Null
    $times.synthetic_key_and_encryption_seconds=[Math]::Round($watch.Elapsed.TotalSeconds,2)

    $watch.Restart()
    $transport = Join-Path $delivery 'fixture.tar.gpg'
    Copy-Item -LiteralPath $encrypted -Destination $transport
    $cipherHash = (Get-FileHash -LiteralPath $encrypted).Hash
    if ((Get-FileHash -LiteralPath $transport).Hash -ne $cipherHash) { throw 'El cifrado recibido difiere del origen' }
    $times.copy_and_hash_seconds=[Math]::Round($watch.Elapsed.TotalSeconds,2)
    $watch.Restart()
    $decoded = Join-Path $delivery 'fixture.tar'
    Invoke-Lab { & $GpgPath @keyArgs --output (Convert-LabGpgPath $decoded) --decrypt (Convert-LabGpgPath $transport) } | Out-Null
    $archiveItems = Invoke-Lab { tar -tf $decoded }
    if ($archiveItems | Where-Object { ($_ -cnotin $archiveMembers -and $_ -notmatch '^app/') -or $_ -match '(?:^|/)\.\.(?:/|$)' }) {
        throw 'El archivo contiene rutas fuera del manifiesto de laboratorio'
    }
    Invoke-Lab { tar -xf $decoded -C $restored }
    $recoveredManifest = Get-Content -Raw (Join-Path $restored 'manifest.json') | ConvertFrom-Json
    $restoredDocs = @(Get-LabDocuments $restored)
    if ((Get-FileHash -LiteralPath (Join-Path $restored 'database.sql')).Hash -ne $recoveredManifest.sql_sha256 -or
        (ConvertTo-Json -Depth 8 -Compress @($recoveredManifest.files)) -cne (ConvertTo-Json -Depth 8 -Compress $restoredDocs)) {
        throw 'La copia descifrada presenta diferencias con su manifiesto'
    }
    if ($WithStockReconciliation -and
        (Get-FileHash -LiteralPath (Join-Path $restored $stockFile)).Hash -ne $recoveredManifest.stock_reconciliation_sha256) {
        throw 'El manifiesto de conciliación descifrado difiere de su huella'
    }
    $times.decrypt_extract_and_verify_seconds=[Math]::Round($watch.Elapsed.TotalSeconds,2)

    $watch.Restart()
    Invoke-Lab { docker volume create --label "maximo.wms.lab=$labelValue" $socketVolume } | Out-Null
    Invoke-Lab { docker run -d --pull never --name $target --label "maximo.wms.lab=$labelValue" --network none --mount "type=volume,source=$socketVolume,destination=/om002-socket" --env MYSQL_ALLOW_EMPTY_PASSWORD=yes --env MYSQL_DATABASE=$schema mysql:8.4 $eventScheduler --skip-log-bin --skip-networking --socket=$targetSocket } | Out-Null
    $started.Add($target)
    Confirm-LabMysqlIsolated $target
    Wait-LabMysql $target $targetSocket
    if ((Invoke-Lab { docker exec $target mysql "--socket=$targetSocket" -NBe "SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA='$schema'" }) -ne '0') {
        throw 'El esquema de recuperación no está vacío'
    }
    $times.restore_environment_seconds=[Math]::Round($watch.Elapsed.TotalSeconds,2)
    $watch.Restart()
    Invoke-Lab { docker cp (Join-Path $restored 'database.sql') ($target + ':/tmp/om002-restore.sql') }
    Invoke-Lab { docker exec $target sh -c 'mysql --socket="$1" "$2" < /tmp/om002-restore.sql' sh $targetSocket $schema }
    $times.import_seconds=[Math]::Round($watch.Elapsed.TotalSeconds,2)

    $watch.Restart()
    $targetRows = Join-Path $lab 'restored.rows.sql'
    Export-LabSql $target $targetSocket $targetRows -RowsOnly
    $restoredSchema = @(Get-LabSchema $target $targetSocket)
    if ((Get-FileHash -LiteralPath $targetRows).Hash -ne $recoveredManifest.rows_sha256 -or
        ($schemaSnapshot -join [char]10) -cne ($restoredSchema -join [char]10)) { throw 'Los datos o la estructura restaurados difieren del origen' }
    $verification = Invoke-LabOfflinePhp -Socket $targetSocket -Volume $socketVolume -Mount '/om002-socket' -Storage $restored -InsideStorage '/om002-storage' -Arguments @($support,'verify') | ConvertFrom-Json
    if ((ConvertTo-Json -Compress $fixture) -cne (ConvertTo-Json -Compress $verification.restored)) {
        throw 'El resumen de la aplicación difiere del origen'
    }
    $stockVerified = $null
    if ($WithStockReconciliation) {
        $comparison = Join-Path $lab 'reconciliation'
        New-Item -ItemType Directory -Path $comparison | Out-Null
        Copy-Item -LiteralPath (Join-Path $restored $stockFile) -Destination (Join-Path $comparison 'before.ndjson')
        $reconcile = @{
            Socket=$targetSocket; Volume=$socketVolume; Mount='/om002-socket'
            Storage=$restored; InsideStorage='/om002-storage'; ReconciliationDirectory=$comparison
        }
        Invoke-LabOfflinePhp @reconcile -Arguments @($comparator,'capture','/om008-reconciliation/after.ndjson','expanded') | Out-Null
        Invoke-LabOfflinePhp @reconcile -Arguments @($comparator,'compare','/om008-reconciliation/before.ndjson','/om008-reconciliation/after.ndjson') |
            Set-Content (Join-Path $comparison 'summary.json')
        $stockVerified = $true
    }
    $times.restore_validation_seconds=[Math]::Round($watch.Elapsed.TotalSeconds,2)
    [ordered]@{
        revision=$revision; lab=$lab; times=$times; sql_bytes=(Get-Item -LiteralPath $dump).Length
        encrypted_bytes=(Get-Item -LiteralPath $transport).Length; ciphertext_sha256=$cipherHash
        archive_bytes=(Get-Item -LiteralPath $plain).Length; document_bytes=($docs | Measure-Object bytes -Sum).Sum
        host_artifact_bytes=(Get-LabDiskBytes $lab); host_free_bytes_before=$freeBefore; host_free_bytes_after=$drive.AvailableFreeSpace
        source_mysql_allocated_bytes=$sourceMysqlBytes; restored_mysql_allocated_bytes=(Get-LabMysqlBytes $target)
        source_network=(Invoke-Lab { docker inspect --format '{{.HostConfig.NetworkMode}}' $source })
        restored_network=(Invoke-Lab { docker inspect --format '{{.HostConfig.NetworkMode}}' $target })
        document_count=$docs.Count; schema_metadata_rows=$restoredSchema.Count
        mysql=(Invoke-Lab { docker exec $target mysql "--socket=$targetSocket" -NBe 'SELECT @@version' })
        verification=$verification; stock_reconciliation_match=$stockVerified
    } | ConvertTo-Json -Depth 10 | Tee-Object -FilePath (Join-Path $lab 'result.json')
} finally {
    foreach ($container in $started) {
        $label = docker inspect --format '{{index .Config.Labels "maximo.wms.lab"}}' $container
        if ($label -eq $labelValue) { docker stop --timeout 25 $container | Out-Null }
    }
    foreach ($labKeyring in $operator,$custody) {
        & $gpgControl --homedir (Convert-LabGpgPath $labKeyring) --kill gpg-agent
    }
}
