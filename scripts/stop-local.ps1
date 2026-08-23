$ErrorActionPreference = 'Stop'
$root = Split-Path -Parent $PSScriptRoot
Set-Location $root
docker compose stop
Write-Output 'Stoqenta local containers stopped. Database and WordPress data were preserved.'
