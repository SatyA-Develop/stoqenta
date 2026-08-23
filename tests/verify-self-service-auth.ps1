$ErrorActionPreference='Stop'
$root=Split-Path -Parent $PSScriptRoot
$plugin=Join-Path $root 'wordpress/wp-content/plugins/stoqenta'
@('includes/class-stoqenta-auth-service.php','includes/class-stoqenta-registration-service.php','includes/class-stoqenta-auth-rest-controller.php','assets/registration.js')|ForEach-Object{if(-not(Test-Path -LiteralPath(Join-Path $plugin $_))){throw "Self-service auth file missing: $_"}}
$schema=Get-Content -Raw -LiteralPath(Join-Path $plugin 'includes/class-stoqenta-database.php')
$registration=Get-Content -Raw -LiteralPath(Join-Path $plugin 'includes/class-stoqenta-registration-service.php')
$auth=Get-Content -Raw -LiteralPath(Join-Path $plugin 'includes/class-stoqenta-auth-service.php')
@('auth_sessions','access_token_hash','refresh_token_hash','revoked_at')|ForEach-Object{if($schema-notmatch[regex]::Escape($_)){throw "Auth schema invariant missing: $_"}}
@('wp_insert_user','stoqenta_business_owner','business_category_id','trial_ends_at','rate_limit')|ForEach-Object{if($registration-notmatch[regex]::Escape($_)){throw "Registration invariant missing: $_"}}
@("hash('sha256'",'random_bytes','access_expires_at','refresh_expires_at')|ForEach-Object{if($auth-notmatch[regex]::Escape($_)){throw "Token invariant missing: $_"}}
Write-Output 'Self-service authentication verification passed.'
