#Requires -Version 7.4

[CmdletBinding()]
param()

Set-StrictMode -Version Latest
$ErrorActionPreference = 'Stop'
if ($env:MAXIMO_LAB_EXPERIENCE_E2E -cne '1' -or
    $env:MAXIMO_LAB_ACCEL_COHORT -cnotmatch '\ARL[0-9A-F]{8,12}\z' -or
    !$env:MAXIMO_LAB_EXPERIENCE_MOBILE_WORKTREE) {
    throw 'La prueba Experience requiere la cohorte agrupada y el worktree Mobile.'
}

$worktrees = (Resolve-Path -LiteralPath (Join-Path $PSScriptRoot '../../..')).ProviderPath
$mobile = (Resolve-Path -LiteralPath $env:MAXIMO_LAB_EXPERIENCE_MOBILE_WORKTREE).ProviderPath
if ((Split-Path -Leaf $worktrees) -ne 'WORKTREES' -or (Split-Path -Parent $mobile) -ne $worktrees -or
    (Get-Item -LiteralPath $mobile).Attributes.HasFlag([IO.FileAttributes]::ReparsePoint)) {
    throw 'El candidato Mobile debe ser un worktree directo del servidor central.'
}

$candidate = Join-Path $mobile 'dist-laboratory'
$spec = 'experience-recognition.spec.ts'
if (!(Test-Path -LiteralPath (Join-Path $mobile "tests/e2e-laboratory/$spec") -PathType Leaf) -or
    !(Test-Path -LiteralPath (Join-Path $candidate 'index.html') -PathType Leaf)) {
    throw 'El candidato Mobile requiere la prueba y el bundle LABORATORIO de Experience.'
}
$changes = & git -C $mobile status --porcelain
if ($LASTEXITCODE -ne 0 -or $changes) { throw 'El worktree Mobile debe estar en un commit limpio.' }

$previousCandidate = $env:MAXIMO_LAB_WEB_CANDIDATE
Push-Location -LiteralPath $mobile
try {
    $env:MAXIMO_LAB_WEB_CANDIDATE = $candidate
    & git rev-parse HEAD
    if ($LASTEXITCODE -ne 0) { throw 'No se pudo identificar el commit del consumidor de Experience.' }
    & npx --no-install playwright test --config playwright.laboratory.config.ts $spec
    if ($LASTEXITCODE -ne 0) { throw 'Falló el recorrido Firefox de Experience.' }
} finally {
    $env:MAXIMO_LAB_WEB_CANDIDATE = $previousCandidate
    Pop-Location
}
