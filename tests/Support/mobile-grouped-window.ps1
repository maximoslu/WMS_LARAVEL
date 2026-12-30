#Requires -Version 7.4

[CmdletBinding()]
param(
    [ValidateSet('Plan', 'Window')]
    [string]$Mode = 'Plan',

    [Parameter(Mandatory)]
    [ValidatePattern('\A(?-i:[0-9a-f]{40})\z')]
    [string]$GroupCommit,

    [ValidatePattern('\A(?-i:RL[0-9A-F]{8,12})\z')]
    [string]$GroupCohort,

    [string]$ConsumerScript,

    [switch]$AgendaBlind,

    [switch]$PickingPlanning
)

Set-StrictMode -Version Latest
$ErrorActionPreference = 'Stop'
$groupTree = (Resolve-Path -LiteralPath (Join-Path $PSScriptRoot '../..')).ProviderPath
$groupBaseline = '21264e7da0dcd149e3afb2d9623d67fba8480d25'
$groupBranch = 'codex/mobile-fase3/backend-agrupado-window-' + $GroupCommit.Substring(0, 8)
$groupMigrations = @(
    'database/migrations/2026_12_30_120000_add_location_prefix_to_warehouses.php'
    'database/migrations/2026_12_30_120000_attach_mobile_relocation_movement.php'
    'database/migrations/2026_12_30_120000_create_mobile_portal_draft_receipts.php'
    'database/migrations/2026_12_30_120100_add_document_date_and_receipt_destinations.php'
    'database/migrations/2026_12_30_120100_create_location_code_aliases.php'
    'database/migrations/2026_12_30_120100_create_mobile_inbound_alert_reads.php'
    'database/migrations/2026_12_30_120510_create_goods_receipt_document_captures.php'
)

if ((& git -C $groupTree rev-parse HEAD) -ne $GroupCommit -or (& git -C $groupTree status --porcelain)) {
    throw 'El worktree debe estar limpio en el commit agrupado aprobado.'
}
$candidateMigrations = & git -C $groupTree diff --name-status $groupBaseline $GroupCommit -- database/migrations
$expectedMigrations = $groupMigrations | ForEach-Object { "A" + [char]9 + $_ }
if ($LASTEXITCODE -ne 0 -or (Compare-Object @($expectedMigrations) @($candidateMigrations))) {
    throw 'El delta de migraciones requiere revisión. Solo se admite la lista aditiva verificada.'
}
Write-Output "Candidata $GroupCommit. Retorno $groupBaseline."
$groupMigrations | Write-Output
if ($PickingPlanning -and !$AgendaBlind) { throw 'El ensayo de picking requiere la ventana AgendaBlind.' }
if ($AgendaBlind) { Write-Output 'Recorrido de solo lectura: Agenda y recuentos ciegos.' }
if ($PickingPlanning) { Write-Output 'Opt-in adicional: planificación de picking.' }
if ($Mode -eq 'Plan') { return }
if ($AgendaBlind -and !$GroupCohort) { throw 'Agenda e inventario requieren una cohorte sintética nueva.' }

$worktreesDirectory = Split-Path -Parent $groupTree
$centralDirectory = Split-Path -Parent $worktreesDirectory
if ((Split-Path -Leaf $worktreesDirectory) -ne 'WORKTREES' -or
    (Split-Path -Leaf $centralDirectory) -ne 'SERVIDOR MAXIMO WMS') {
    throw 'La ventana solo funciona desde un worktree del servidor central.'
}
if ($ConsumerScript) {
    if (!$GroupCohort) { throw 'El recorrido del consumidor requiere una cohorte sintética nueva.' }
    $consumer = (Resolve-Path -LiteralPath $ConsumerScript).ProviderPath
    $worktreesPrefix = $worktreesDirectory + [IO.Path]::DirectorySeparatorChar
    if (!$consumer.StartsWith($worktreesPrefix, [StringComparison]::OrdinalIgnoreCase) -or
        [IO.Path]::GetExtension($consumer) -ne '.ps1' -or
        (Get-Item -LiteralPath $consumer).Attributes.HasFlag([IO.FileAttributes]::ReparsePoint)) {
        throw 'El guion de consumidor debe ser un .ps1 local de WORKTREES.'
    }
}

$groupMutex = [Threading.Mutex]::new($false, 'MAXIMO_WMS_MOBILE_GROUPED_WINDOW')
$groupWindowLocked = $false
try {
    $groupWindowLocked = $groupMutex.WaitOne(0)
    if (!$groupWindowLocked) { throw 'Ya hay una ventana agrupada en ejecución.' }

    $runner = Join-Path $centralDirectory 'LAB/WMS-MOBILE/lab.ps1'
    . $runner -Action Status
    Assert-LabHttpTestReady
    if ((& git -C $repo rev-parse HEAD) -ne $groupBaseline -or (& git -C $repo status --porcelain)) {
        throw 'El clon activo debe estar limpio en el corte de retorno.'
    }
    $workerBefore = (Read-ManagedProcess 'mysql').Id
    $uuidBefore = Assert-DatabaseIdentity -PassThru
    $index = Join-Path $web 'index.html'
    $indexBefore = (Get-FileHash -LiteralPath $index -Algorithm SHA256).Hash

    $branchName = & git -C $repo branch --list $groupBranch
    if (!$branchName) {
        & git -C $repo branch $groupBranch $GroupCommit
        if ($LASTEXITCODE -ne 0) { throw 'No se pudo preparar la referencia local de la ventana.' }
    }
    if ((& git -C $repo rev-parse $groupBranch) -ne $GroupCommit) {
        throw 'La rama de ventana ya existe en otro commit.'
    }

    $script:mobileGroupedExistingEnvironment = (Get-Command Get-WmsEnvironment -CommandType Function).ScriptBlock
    $script:mobileGroupedEnabled = $false
    $script:mobileGroupedPicking = $PickingPlanning.IsPresent
    function Get-WmsEnvironment {
        $environment = & $script:mobileGroupedExistingEnvironment
        if ($script:mobileGroupedEnabled) {
            $environment.WMS_MOBILE_LAB_VARIANT = 'grouped'
            $environment.WMS_PUTAWAY_LABORATORY = 'true'
            $environment.OPENAI_API_KEY = ''
            $environment.GOOGLE_CALENDAR_ENABLED = 'false'
            if ($script:mobileGroupedPicking) {
                $environment.WMS_PICKING_LABORATORY = 'true'
                $environment.WMS_MOBILE_GROUP_PICKING = 'true'
            }
        }
        return $environment
    }

    $inboxBranch = $groupBranch
    $InboxCommit = $GroupCommit
    $groupFixtureSeeded = $false
    $groupConsumerStarted = $false
    try {
        Stop-LabApplication
        & git -C $repo switch $groupBranch
        if ($LASTEXITCODE -ne 0) { throw 'No se pudo montar la variante agrupada.' }
        $script:inboxOptIn = $true
        $script:mobileGroupedEnabled = $true
        Assert-WmsClone
        Assert-DatabaseIdentity

        $arguments = @('migrate', '--isolated=75', '--no-interaction')
        foreach ($migration in $groupMigrations) { $arguments += "--path=$migration" }
        Invoke-LabArtisan $arguments
        if ($GroupCohort) {
            $groupFixtureEnvironment = Get-WmsEnvironment
            $groupFixtureEnvironment.WMS_MOBILE_GROUP_COHORT = $GroupCohort
            $groupFixtureEnvironment.WMS_MOBILE_GROUP_ISOLATED_UUID = $uuidBefore
            if ($AgendaBlind) {
                $groupFixtureScript = Join-Path $repo 'tests/Support/mobile-agenda-blind-fixture.php'
            } else {
                Invoke-LabArtisan @('db:seed','--class=Database\Seeders\MobileRelocationLabSeeder','--no-interaction') -FixtureVariables @{
                    WMS_MOBILE_RELOCATION_COHORT = $GroupCohort
                    WMS_MOBILE_RELOCATION_ISOLATED_UUID = $uuidBefore
                }
                $groupFixtureScript = Join-Path $repo 'tests/Support/mobile-grouped-fixture.php'
            }
            $fixtureResult = Invoke-CapturedLabProcess $php @($groupFixtureScript,'seed') $groupFixtureEnvironment
            Write-LabTestResult $fixtureResult
            $groupFixtureSeeded = $true
            $fixture = $fixtureResult.Stdout | ConvertFrom-Json
        }
        Start-LabApplication
        try { Show-LabStatus } catch { Show-LabStatus }
        $scenarioEnvironment = @{}
        if ($AgendaBlind) {
            $scenarioEnvironment = @{
                MAXIMO_LAB_BOOKING_ID = $fixture.bookingId
                MAXIMO_LAB_BOOKING_REFERENCE = $fixture.bookingReference
                MAXIMO_LAB_BOOKING_OTHER_ID = $fixture.bookingOtherId
                MAXIMO_LAB_BOOKING_OTHER_REFERENCE = $fixture.bookingOtherReference
                MAXIMO_LAB_BOOKING_DATE = $fixture.bookingDate
                MAXIMO_LAB_BLIND_COUNT_ID = $fixture.blindCountId
                MAXIMO_LAB_BLIND_COUNT_OTHER_ID = $fixture.blindCountOtherId
                MAXIMO_LAB_BLIND_COUNT_LINE_ID = $fixture.blindCountLineId
                MAXIMO_LAB_BLIND_COUNT_SKU = $fixture.blindCountSku
                MAXIMO_LAB_BLIND_COUNT_LOCATION = $fixture.blindCountLocation
                MAXIMO_LAB_BLIND_COUNT_WAREHOUSE = $fixture.blindCountWarehouse
                MAXIMO_LAB_BLIND_COUNT_LOT = $fixture.blindCountLot
            }
            if ($PickingPlanning) {
                $scenarioEnvironment.MAXIMO_LAB_PICKING_ID = $fixture.pickingId
                $scenarioEnvironment.MAXIMO_LAB_PICKING_ORDER_REFERENCE = $fixture.pickingOrderReference
                $scenarioEnvironment.MAXIMO_LAB_PICKING_CLIENT_ID = $fixture.pickingClientId
                $scenarioEnvironment.MAXIMO_LAB_PICKING_WAREHOUSE_ID = $fixture.pickingWarehouseId
                $scenarioEnvironment.MAXIMO_LAB_PICKING_WAREHOUSE = $fixture.pickingWarehouse
                $scenarioEnvironment.MAXIMO_LAB_PICKING_LOCATION = $fixture.pickingLocation
                $scenarioEnvironment.MAXIMO_LAB_PICKING_UNITS = [string]$fixture.pickingUnits
            }
            if ($fixture.portalDraftReference) {
                $scenarioEnvironment.MAXIMO_LAB_PORTAL_DRAFT_REFERENCE = $fixture.portalDraftReference
            }
            Write-LabTestResult (Invoke-CapturedLabProcess $node @(
                (Join-Path $repo 'tests/Support/mobile-agenda-blind-smoke.mjs')
            ) $scenarioEnvironment)
        } else {
            Write-LabTestResult (Invoke-CapturedLabProcess $node @(
                (Join-Path $repo 'tests/Support/mobile-grouped-smoke.mjs'), 'grouped'
            ) @{})
        }
        if ($ConsumerScript) {
            $firefox = Join-Path $lab 'browsers/firefox-1589/firefox/firefox.exe'
            if (!(Test-Path -LiteralPath $firefox -PathType Leaf)) { throw 'Falta el Firefox dedicado.' }
            $consumerEnvironment = @{
                MAXIMO_LAB_ACCEL_COHORT = $GroupCohort
                MAXIMO_LAB_FIREFOX = $firefox
                MAXIMO_LAB_FIXTURE_FILE = $fixtureFile
                NODE_EXTRA_CA_CERTS = $proxyCa
            } + $scenarioEnvironment
            if (!$AgendaBlind) {
                $consumerEnvironment.MAXIMO_LAB_PUTAWAY_REFERENCE = $fixture.putawayReference
                $consumerEnvironment.MAXIMO_LAB_INBOX_REFERENCE = $fixture.inboxReference
                $consumerEnvironment.MAXIMO_LAB_DRAFT_SKU = $fixture.draftSku
            }
            $previous = @{}
            foreach ($entry in $consumerEnvironment.GetEnumerator()) {
                $previous[$entry.Key] = [Environment]::GetEnvironmentVariable($entry.Key, 'Process')
                [Environment]::SetEnvironmentVariable($entry.Key, $entry.Value, 'Process')
            }
            try {
                $groupConsumerStarted = $true
                & $consumer
                if (!$? -or $LASTEXITCODE -ne 0) { throw 'Falló el recorrido del consumidor.' }
            } finally {
                foreach ($entry in $previous.GetEnumerator()) {
                    [Environment]::SetEnvironmentVariable($entry.Key, $entry.Value, 'Process')
                }
            }
        }
    } finally {
        try {
            if ($groupFixtureSeeded) {
                try {
                    if ($AgendaBlind -or $groupConsumerStarted) {
                        Write-LabTestResult (Invoke-CapturedLabProcess $php @($groupFixtureScript,'audit') $groupFixtureEnvironment)
                    }
                } finally {
                    Write-LabTestResult (Invoke-CapturedLabProcess $php @($groupFixtureScript,'close') $groupFixtureEnvironment)
                }
            }
        } finally {
            $script:mobileGroupedEnabled = $false
            $script:inboxOptIn = $false
            Stop-LabApplication
            & git -C $repo switch 'feature/mobile-api-v1'
            if ($LASTEXITCODE -ne 0 -or (& git -C $repo rev-parse HEAD) -ne $groupBaseline) {
                throw 'No se restauró el corte base del Backend móvil.'
            }
            Start-LabApplication
            try { Show-LabStatus } catch { Show-LabStatus }
            if ((Read-ManagedProcess 'mysql').Id -ne $workerBefore -or (Assert-DatabaseIdentity -PassThru) -ne $uuidBefore) {
                throw 'La identidad de MySQL cambió durante la ventana.'
            }
            if ((Get-FileHash -LiteralPath $index -Algorithm SHA256).Hash -ne $indexBefore) {
                throw 'El índice web estable cambió durante la ventana.'
            }
            Write-LabTestResult (Invoke-CapturedLabProcess $node @(
                (Join-Path $groupTree 'tests/Support/mobile-grouped-smoke.mjs'), 'stable'
            ) @{})
            Write-Output "Corte base $groupBaseline restaurado. MySQL mantuvo PID $workerBefore e índice web $indexBefore."
        }
    }
} finally {
    if ($groupWindowLocked) { $groupMutex.ReleaseMutex() }
    $groupMutex.Dispose()
}
