$ErrorActionPreference = 'Stop'
$root = Split-Path -Parent $PSScriptRoot
$mobile = Join-Path $root 'mobile'

@(
    'STOQENTA_RUSH_MODE_PLAN.md',
    'mobile/src/domain/movement.ts',
    'mobile/src/storage/schema.ts',
    'mobile/src/storage/database.ts',
    'mobile/src/storage/movementRepository.ts',
    'mobile/tests/movementRepository.test.ts'
) | ForEach-Object {
    if (-not (Test-Path -LiteralPath (Join-Path $root $_) -PathType Leaf)) { throw "Rush Stage 1 file missing: $_" }
}

$schema = Get-Content -Raw -LiteralPath (Join-Path $mobile 'src/storage/schema.ts')
$repository = Get-Content -Raw -LiteralPath (Join-Path $mobile 'src/storage/movementRepository.ts')
@('movement_id TEXT PRIMARY KEY','sync_status','inventory_snapshots','local_movements_sync_queue') | ForEach-Object {
    if ($schema -notmatch [regex]::Escape($_)) { throw "Local persistence invariant missing: $_" }
}
@('crypto.randomUUID','invalid_sync_transition','effectiveStock') | ForEach-Object {
    if ($repository -notmatch [regex]::Escape($_)) { throw "Movement repository invariant missing: $_" }
}

Push-Location $mobile
try {
    npm test
    if ($LASTEXITCODE -ne 0) { throw 'Rush Stage 1 tests failed.' }
    npm run typecheck
    if ($LASTEXITCODE -ne 0) { throw 'Rush Stage 1 typecheck failed.' }
} finally { Pop-Location }

Write-Output 'Rush Mode Stage 1 verification passed.'
