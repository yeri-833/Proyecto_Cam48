<#
.SYNOPSIS
    Inicia MariaDB aislada (127.0.0.1:3310), ejecuta migraciones/seed y abre FamilyLock-v1.4.9-nuevo en http://127.0.0.1:8090.
#>
[CmdletBinding()]
param(
    [int]$HttpPort = 8090
)

Set-StrictMode -Version Latest
$ErrorActionPreference = 'Stop'

$appRoot = Split-Path -Path $PSScriptRoot -Parent
Push-Location $appRoot
try {
    & powershell -NoProfile -ExecutionPolicy Bypass -File (Join-Path $PSScriptRoot 'mariadb-dev.ps1')
    if ($LASTEXITCODE -ne 0) { exit $LASTEXITCODE }

    & php artisan migrate --seed --no-interaction
    if ($LASTEXITCODE -ne 0) { exit $LASTEXITCODE }

    Write-Host "Abriendo FamilyLock v1.4.9 (Módulos 1 a 8) en http://127.0.0.1:$HttpPort"
    & php -S "127.0.0.1:$HttpPort" -t public
} finally {
    Pop-Location
}
