$ErrorActionPreference = 'Stop'
$root = Split-Path -Parent $PSScriptRoot

$required = @(
    'README.md', 'ARCHITECTURE.md', 'DATABASE.md', 'CATEGORY_SYSTEM.md', 'API.md',
    'BRANDING.md', 'IMPLEMENTATION_PLAN.md',
    'wordpress/wp-content/plugins/stoqenta/stoqenta.php',
    'wordpress/wp-content/plugins/stoqenta/includes/class-stoqenta-database.php',
    'wordpress/wp-content/plugins/stoqenta/includes/class-stoqenta-access.php',
    'wordpress/wp-content/plugins/stoqenta/includes/class-stoqenta-rest-controller.php'
)

foreach ($relative in $required) {
    $path = Join-Path $root $relative
    if (-not (Test-Path -LiteralPath $path -PathType Leaf)) {
        throw "Required file is missing: $relative"
    }
}

$expectedHashes = @{
    'assets/branding/stoqenta-icon.png' = '530D414076720601C9ECF9486A684B71076E4B00774D0CBC1CD4F548A112B3A0'
    'assets/branding/stoqenta-logo.png' = '7B1D258E7F1F15712E0335D546532EB15D910D9DEA72A4FF0AFB88FA45ECA429'
}
foreach ($entry in $expectedHashes.GetEnumerator()) {
    $actual = (Get-FileHash -Algorithm SHA256 -LiteralPath (Join-Path $root $entry.Key)).Hash
    if ($actual -ne $entry.Value) {
        throw "Approved asset changed: $($entry.Key)"
    }
}

$database = Get-Content -Raw -LiteralPath (Join-Path $root 'wordpress/wp-content/plugins/stoqenta/includes/class-stoqenta-database.php')
$activator = Get-Content -Raw -LiteralPath (Join-Path $root 'wordpress/wp-content/plugins/stoqenta/includes/class-stoqenta-activator.php')
$rest = Get-Content -Raw -LiteralPath (Join-Path $root 'wordpress/wp-content/plugins/stoqenta/includes/class-stoqenta-rest-controller.php')
$service = Get-Content -Raw -LiteralPath (Join-Path $root 'wordpress/wp-content/plugins/stoqenta/includes/class-stoqenta-organization-service.php')

@('organizations','stores','business_categories','category_fields','roles','permissions','organization_users','audit_logs') | ForEach-Object {
    if ($database -notmatch [regex]::Escape("'$_'")) { throw "Schema definition missing: $_" }
}
if (($activator | Select-String -Pattern "'[^']+',?" -AllMatches).Matches.Count -lt 28) {
    throw 'Category seed appears incomplete.'
}
if ($rest -notmatch 'permission_callback') { throw 'REST routes lack permission callbacks.' }
if ($service -notmatch 'START TRANSACTION' -or $service -notmatch 'ROLLBACK' -or $service -notmatch 'audit_insert_failed') {
    throw 'Transactional organization/store audit invariants are missing.'
}

Write-Output 'Phase 1 repository verification passed.'
