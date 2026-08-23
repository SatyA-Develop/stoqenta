$ErrorActionPreference = 'Stop'
$root = Split-Path -Parent $PSScriptRoot
Set-Location $root
$port = if ($env:STOQENTA_HTTP_PORT) { $env:STOQENTA_HTTP_PORT } else { '8090' }
$localUrl = "http://localhost:$port"

docker info *> $null
if ($LASTEXITCODE -ne 0) { throw 'Docker Desktop is not running.' }

docker compose up -d database wordpress
if ($LASTEXITCODE -ne 0) { throw 'Failed to start the local containers.' }

$deadline = (Get-Date).AddMinutes(3)
do {
    Start-Sleep -Seconds 3
    docker compose run --rm wpcli core is-installed *> $null
    $installed = ($LASTEXITCODE -eq 0)
    if ($installed) { break }
    $httpReady = $false
    try { $httpReady = (Invoke-WebRequest -UseBasicParsing -Uri "$localUrl/wp-admin/install.php" -TimeoutSec 5).StatusCode -lt 500 } catch {}
} while (-not $httpReady -and (Get-Date) -lt $deadline)

if (-not $installed) {
    $adminUser = if ($env:STOQENTA_ADMIN_USER) { $env:STOQENTA_ADMIN_USER } else { 'admin' }
    $adminPassword = if ($env:STOQENTA_ADMIN_PASSWORD) { $env:STOQENTA_ADMIN_PASSWORD } else { 'StoqentaLocal2026!' }
    $adminEmail = if ($env:STOQENTA_ADMIN_EMAIL) { $env:STOQENTA_ADMIN_EMAIL } else { 'admin@example.test' }
    docker compose run --rm wpcli core install --url=$localUrl --title='Stoqenta Local' --admin_user=$adminUser --admin_password=$adminPassword --admin_email=$adminEmail --skip-email
    if ($LASTEXITCODE -ne 0) { throw 'WordPress installation failed.' }
}

docker compose run --rm wpcli plugin activate stoqenta
if ($LASTEXITCODE -ne 0) { throw 'Stoqenta plugin activation failed.' }
docker compose run --rm wpcli rewrite structure '/%postname%/' --hard

Write-Output "Stoqenta business application: $localUrl/app/"
Write-Output "Stoqenta platform administration: $localUrl/wp-admin/"
Write-Output "WordPress login: $localUrl/wp-login.php"
if (-not $env:STOQENTA_ADMIN_PASSWORD) { Write-Output 'Local default login: admin / StoqentaLocal2026!' }
