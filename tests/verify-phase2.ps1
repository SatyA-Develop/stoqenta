$ErrorActionPreference = 'Stop'
$root = Split-Path -Parent $PSScriptRoot
$plugin = Join-Path $root 'wordpress/wp-content/plugins/stoqenta'

$required = @(
    'includes/class-stoqenta-catalog-service.php',
    'includes/class-stoqenta-inventory-service.php',
    'includes/class-stoqenta-inventory-rest-controller.php'
)
foreach ($relative in $required) {
    if (-not (Test-Path -LiteralPath (Join-Path $plugin $relative) -PathType Leaf)) {
        throw "Required Phase 2 file is missing: $relative"
    }
}

$database = Get-Content -Raw -LiteralPath (Join-Path $plugin 'includes/class-stoqenta-database.php')
$inventory = Get-Content -Raw -LiteralPath (Join-Path $plugin 'includes/class-stoqenta-inventory-service.php')
$rest = Get-Content -Raw -LiteralPath (Join-Path $plugin 'includes/class-stoqenta-inventory-rest-controller.php')

@('products','product_variants','product_barcodes','product_category_data','inventory','stock_movements','idempotency_keys') | ForEach-Object {
    if ($database -notmatch [regex]::Escape("'$_'")) { throw "Phase 2 schema missing: $_" }
}
@('START TRANSACTION','FOR UPDATE','ROLLBACK','idempotency_key','insufficient_stock','stock_movements','inventory.movement_recorded','audit_insert_failed','is_counter_sale','stock_discrepancy','discrepancy_units') | ForEach-Object {
    if ($inventory -notmatch [regex]::Escape($_)) { throw "Inventory invariant missing: $_" }
}
if ($rest -notmatch 'products/barcode' -or $rest -notmatch 'permission_callback') {
    throw 'Phase 2 REST routes or permission callbacks are incomplete.'
}

$phpFiles = Get-ChildItem -Recurse -LiteralPath $plugin -Filter '*.php'
foreach ($file in $phpFiles) {
    $raw = Get-Content -Raw -LiteralPath $file.FullName
    if (([regex]::Matches($raw,'\{')).Count -ne ([regex]::Matches($raw,'\}')).Count) { throw "Unbalanced braces: $($file.Name)" }
    if (([regex]::Matches($raw,'\(')).Count -ne ([regex]::Matches($raw,'\)')).Count) { throw "Unbalanced parentheses: $($file.Name)" }
}

Write-Output 'Phase 2 repository verification passed.'
