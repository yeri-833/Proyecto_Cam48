<#
.SYNOPSIS
    Ejecuta la matriz completa de verificación fail-fast para FamilyLock v1.4.9.
    Se detiene con código distinto de cero ante el primer fallo y nunca imprime aprobación falsa.
#>
[CmdletBinding()]
param(
    [switch]$SimulateFailure
)

Set-StrictMode -Version Latest
$ErrorActionPreference = 'Stop'

$appRoot = Split-Path -Path $PSScriptRoot -Parent

function Invoke-GateStep {
    param(
        [string]$Label,
        [scriptblock]$Action
    )
    Write-Host "=== $Label ==="
    $global:LASTEXITCODE = 0
    & $Action
    $code = $LASTEXITCODE
    if ($code -ne 0) {
        Write-Error "ETAPA FALLIDA [$Label] con codigo de salida $code. Se aborta la verificacion global."
        exit $code
    }
    Write-Host "[OK] $Label (exit=0)"
}

Push-Location $appRoot
try {
    if ($SimulateFailure) {
        Invoke-GateStep 'Simulacion deliberada de fallo' { cmd /c "exit 42" }
    }

    Invoke-GateStep '1. Pint (--test)' { & php vendor/bin/pint --test --format agent }
    Invoke-GateStep '2. Larastan (nivel 5)' { & php vendor/bin/phpstan analyse --memory-limit=1G --no-progress }
    Invoke-GateStep '3. Vite build + validacion lazy de chunks y ExcelJS' {
        & npm run build
        if ($LASTEXITCODE -ne 0) { return }
        & node -e "const m=require('./public/build/manifest.json'); const entry=m['resources/js/app.js']; if(!entry || !(entry.dynamicImports||[]).length){ console.error('Inertia code-splitting no activo en resources/js/app.js'); process.exit(1); } const visited=new Set(); const q=[...(entry.imports||[])]; while(q.length){ const k=q.shift(); if(visited.has(k)) continue; visited.add(k); const c=m[k]; if(c && c.imports) q.push(...c.imports); } const eagerFiles=[entry.file,...[...visited].map(k=>m[k]?.file||k)]; const heavy=['exceljs','pdfjs','html5-qrcode']; for(const h of heavy){ if(eagerFiles.some(f=>f.toLowerCase().includes(h))){ console.error('Chunk pesado cargado en bundle inicial:', h); process.exit(1); } } const allEntries=Object.values(m); const hasExcelDyn=allEntries.some(e=>(e.dynamicImports||[]).some(d=>d.toLowerCase().includes('exceljs'))); const hasExcelStatic=allEntries.some(e=>(e.imports||[]).some(i=>i.toLowerCase().includes('exceljs'))); if(!hasExcelDyn || hasExcelStatic){ console.error('ExcelJS no esta estrictamente en dynamicImports'); process.exit(1); } console.log('MANIFEST_LAZY_OK: pages=' + entry.dynamicImports.length + ', eagerImports=' + visited.size);"
    }
    Invoke-GateStep '4. PHPUnit suite completa (MariaDB 3310 familylock_v149_test)' { & php vendor/bin/phpunit --testdox }
    Invoke-GateStep '5. Concurrencia multi-proceso MariaDB 3310 (QR vs Manual)' { & php scripts/verify-asistencia-concurrency.php }

    Write-Host 'TODAS LAS ETAPAS DE VERIFICACION APROBADAS (exit=0).'
    exit 0
} finally {
    Pop-Location
}
