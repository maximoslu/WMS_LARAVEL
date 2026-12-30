#Requires -Version 7.4

[CmdletBinding()]
param()

Set-StrictMode -Version Latest
$ErrorActionPreference = 'Stop'
if ($env:MAXIMO_LAB_PORTAL_INCIDENT_CASE_E2E -cne '1' -or
    $env:MAXIMO_LAB_ACCEL_COHORT -cnotmatch '\ARL[0-9A-F]{8,12}\z' -or
    !$env:MAXIMO_LAB_PORTAL_INCIDENT_CASE_MOBILE_WORKTREE) {
    throw 'La ventana optativa de casos requiere la cohorte y el worktree Mobile del consumidor.'
}

$worktrees = (Resolve-Path -LiteralPath (Join-Path $PSScriptRoot '../../..')).ProviderPath
$mobile = (Resolve-Path -LiteralPath $env:MAXIMO_LAB_PORTAL_INCIDENT_CASE_MOBILE_WORKTREE).ProviderPath
if ((Split-Path -Leaf $worktrees) -ne 'WORKTREES' -or (Split-Path -Parent $mobile) -ne $worktrees -or
    (Get-Item -LiteralPath $mobile).Attributes.HasFlag([IO.FileAttributes]::ReparsePoint)) {
    throw 'El candidato Mobile debe ser un worktree directo del servidor central.'
}
if (!(Test-Path -LiteralPath (Join-Path $mobile 'tests/e2e-laboratory/portal-incident-case.spec.ts') -PathType Leaf)) {
    throw 'El candidato Mobile carece de la prueba de casos.'
}
$candidate = Join-Path $mobile 'dist-laboratory'
if (!(Test-Path -LiteralPath (Join-Path $candidate 'index.html') -PathType Leaf)) {
    throw 'Falta el bundle LABORATORIO del consumidor de casos.'
}
$changes = & git -C $mobile status --porcelain
if ($LASTEXITCODE -ne 0 -or $changes) { throw 'El worktree Mobile debe estar en un commit limpio.' }

$previousCandidate = $env:MAXIMO_LAB_WEB_CANDIDATE
Push-Location -LiteralPath $mobile
try {
    $env:MAXIMO_LAB_WEB_CANDIDATE = $candidate
    & git rev-parse HEAD
    if ($LASTEXITCODE -ne 0) { throw 'No se pudo identificar el commit del consumidor de casos.' }
    & npx --no-install playwright test --config playwright.laboratory.config.ts portal-incident-case.spec.ts
    if ($LASTEXITCODE -ne 0) { throw 'Falló el recorrido Firefox de casos.' }
} finally {
    $env:MAXIMO_LAB_WEB_CANDIDATE = $previousCandidate
    Pop-Location
}
