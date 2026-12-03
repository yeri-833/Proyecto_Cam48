<#
.SYNOPSIS
    Arranca y verifica la instancia MariaDB 12.3 aislada de desarrollo y pruebas para FamilyLock-v1.4.9-nuevo (127.0.0.1:3310).
#>
[CmdletBinding()]
param(
    [int]$Port = 3310,
    [string]$MariaDbBinDir = 'C:\Program Files\MariaDB 12.3\bin',
    [switch]$Stop
)

Set-StrictMode -Version Latest
$ErrorActionPreference = 'Stop'

$appRoot = Split-Path -Path $PSScriptRoot -Parent
$mariaRoot = Join-Path $appRoot 'storage\mariadb-dev'
$dataDir = Join-Path $mariaRoot 'data'
$pidFile = Join-Path $mariaRoot 'mariadbd.pid'
$errLog = Join-Path $mariaRoot 'mariadbd.err'
$mariadbExe = Join-Path $MariaDbBinDir 'mariadb.exe'
$mariadbdExe = Join-Path $MariaDbBinDir 'mariadbd.exe'
$installDbExe = Join-Path $MariaDbBinDir 'mariadb-install-db.exe'

if ($Stop) {
    if (Test-Path -LiteralPath $pidFile) {
        $procId = [int](Get-Content -LiteralPath $pidFile -Raw).Trim()
        Stop-Process -Id $procId -Force -ErrorAction SilentlyContinue
        Remove-Item -LiteralPath $pidFile -Force -ErrorAction SilentlyContinue
        Write-Host "MariaDB aislada (PID=$procId, puerto=$Port) detenida."
    } else {
        Write-Host "No se encontro PID activo en $pidFile."
    }
    return
}

if (-not (Test-Path -LiteralPath $mariadbdExe -PathType Leaf)) {
    throw "No se encontro mariadbd.exe en $MariaDbBinDir"
}

New-Item -ItemType Directory -Force -Path $mariaRoot | Out-Null
if (-not (Test-Path -LiteralPath (Join-Path $dataDir 'mysql') -PathType Container)) {
    Write-Host "Inicializando datadir limpio en $dataDir ..."
    New-Item -ItemType Directory -Force -Path $dataDir | Out-Null
    & $installDbExe "--datadir=$dataDir" "--default-user" 2>&1 | Out-Null
    if ($LASTEXITCODE -ne 0) { throw "mariadb-install-db fallo (exit=$LASTEXITCODE)" }
}

function Test-MariaReady {
    $prev = $ErrorActionPreference; $ErrorActionPreference = 'Continue'
    try {
        $out = & $mariadbExe "--host=127.0.0.1" "--port=$Port" "--user=root" "--batch" "--skip-column-names" -e "SELECT @@port, @@datadir, @@version;" 2>$null
        if ($LASTEXITCODE -eq 0 -and $out) { return [string](@($out) | Select-Object -First 1) }
        return $null
    } finally {
        $ErrorActionPreference = $prev
    }
}

$existing = Test-MariaReady
if (-not $existing) {
    $proc = Start-Process -FilePath $mariadbdExe `
        -ArgumentList @("`"--datadir=$dataDir`"", "--port=$Port", "--bind-address=127.0.0.1", "--console", "--innodb-flush-log-at-trx-commit=1") `
        -PassThru -NoNewWindow -RedirectStandardError $errLog
    Set-Content -LiteralPath $pidFile -Value $proc.Id -Encoding ASCII

    for ($i = 0; $i -lt 40; $i++) {
        Start-Sleep -Milliseconds 400
        $existing = Test-MariaReady
        if ($existing) { break }
    }
    if (-not $existing) {
        throw "La instancia MariaDB aislada no respondio en 127.0.0.1:$Port (revisa $errLog)."
    }
}

if ($existing -notmatch "^$Port\t.*mariadb-dev") {
    throw "Aislamiento abortado: @@port/@@datadir no corresponde a storage/mariadb-dev ($existing)."
}

$prev = $ErrorActionPreference; $ErrorActionPreference = 'Continue'
try {
    & $mariadbExe "--host=127.0.0.1" "--port=$Port" "--user=root" -e "CREATE DATABASE IF NOT EXISTS familylock_v149_dev CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci; CREATE DATABASE IF NOT EXISTS familylock_v149_test CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;" 2>$null | Out-Null
    if ($LASTEXITCODE -ne 0) { throw "No se pudieron crear las bases aisladas en puerto $Port." }
    $checkDev = & $mariadbExe "--host=127.0.0.1" "--port=$Port" "--user=root" "--batch" "--skip-column-names" "familylock_v149_dev" -e "SELECT @@port, @@datadir, DATABASE();" 2>$null
    $checkTest = & $mariadbExe "--host=127.0.0.1" "--port=$Port" "--user=root" "--batch" "--skip-column-names" "familylock_v149_test" -e "SELECT @@port, @@datadir, DATABASE();" 2>$null
    Write-Host "MARIADB_DEV_OK: $(@($checkDev) | Select-Object -First 1)"
    Write-Host "MARIADB_TEST_OK: $(@($checkTest) | Select-Object -First 1)"
} finally {
    $ErrorActionPreference = $prev
}
