<?php

declare(strict_types=1);

use App\Models\Asistencia;
use App\Models\SujetoAsistencia;
use App\Services\FirmaQr;
use App\Services\PersonasService;
use App\Services\RegistroAsistencias;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;

/**
 * Verificador real de concurrencia multi-proceso en MariaDB 3310 (QR vs Manual simultáneos).
 * Modo trabajador: php scripts/verify-asistencia-concurrency.php worker <qr|manual> <matricula> <start_epoch>
 * Modo orquestador: php scripts/verify-asistencia-concurrency.php [--simulate-failure]
 */
$projectRoot = dirname(__DIR__);
require $projectRoot.'/vendor/autoload.php';

$app = require $projectRoot.'/bootstrap/app.php';
$kernel = $app->make(Kernel::class);
$kernel->bootstrap();

// Forzar conexión a la base de pruebas aislada (nunca tocar familylock_v149_dev ni puerto 3306)
config([
    'database.default' => 'mariadb',
    'database.connections.mariadb.host' => '127.0.0.1',
    'database.connections.mariadb.port' => 3310,
    'database.connections.mariadb.database' => 'familylock_v149_test',
]);
DB::purge('mariadb');
DB::reconnect('mariadb');

// Guardia previa estricta de aislamiento antes de tocar esquema o datos
$dbInfo = DB::selectOne('SELECT @@port AS port, @@datadir AS datadir, DATABASE() AS db');
$puertoReal = (int) ($dbInfo->port ?? 0);
$datadirReal = (string) ($dbInfo->datadir ?? '');
$dbReal = (string) ($dbInfo->db ?? '');

if ($puertoReal !== 3310 || $dbReal !== 'familylock_v149_test' || ! str_contains(strtolower($datadirReal), 'mariadb-dev')) {
    fwrite(
        STDERR,
        "ERROR DE AISLAMIENTO: se aborta antes de ejecutar pruebas (port={$puertoReal}, db={$dbReal}, datadir={$datadirReal}).\n"
    );
    exit(2);
}

$mode = $argv[1] ?? 'orchestrate';
$simulateFailure = in_array('--simulate-failure', $argv, true);

if ($mode === 'worker') {
    $via = $argv[2] ?? 'qr';
    $matricula = $argv[3] ?? 'CONC-001';
    $targetMicro = (float) ($argv[4] ?? microtime(true));

    while (microtime(true) < $targetMicro) {
        usleep(1000);
    }

    if ($via === 'fail') {
        fwrite(STDERR, "FALLO DELIBERADO DE TRABAJADOR PARA PRUEBA DE PROPAGACIÓN.\n");
        exit(1);
    }

    /** @var RegistroAsistencias $registro */
    $registro = app(RegistroAsistencias::class);

    if ($via === 'qr') {
        /** @var FirmaQr $firmaQr */
        $firmaQr = app(FirmaQr::class);
        $payload = json_encode($firmaQr->payloadCredencial($matricula, 'Alumno'), JSON_THROW_ON_ERROR);
        $res = $registro->registrarDesdeQr($payload);
    } else {
        $sujeto = SujetoAsistencia::query()
            ->where('tipo_sujeto', 'Alumno')
            ->where('identificador_qr', $matricula)
            ->firstOrFail();
        $res = $registro->registrarManual($sujeto, null, null, 'Prueba concurrencia');
    }

    echo json_encode([
        'via' => $via,
        'ok' => $res['ok'],
        'estado' => $res['estado'],
        'asistencia_id' => isset($res['asistencia']) ? $res['asistencia']->id : null,
    ], JSON_THROW_ON_ERROR);
    exit(0);
}

// Orquestador: prepara alumno sintético limpio en familylock_v149_test y valida código de salida
$migrateExit = Artisan::call('migrate:fresh', ['--force' => true]);
if ($migrateExit !== 0) {
    fwrite(STDERR, "ERROR: migrate:fresh falló con código {$migrateExit}.\n");
    exit(1);
}

/** @var PersonasService $personas */
$personas = app(PersonasService::class);
$matricula = '001-CONC';
$personas->crearAlumno([
    'matricula' => $matricula,
    'nombre' => 'Concurrencia',
    'apellido' => 'MariaDB',
]);

$startBarrier = microtime(true) + 0.6;
$phpBin = PHP_BINARY;
$scriptPath = __FILE__;

$cmds = [
    sprintf('"%s" "%s" worker qr "%s" "%.6f"', $phpBin, $scriptPath, $matricula, $startBarrier),
    sprintf('"%s" "%s" worker %s "%s" "%.6f"', $phpBin, $scriptPath, $simulateFailure ? 'fail' : 'manual', $matricula, $startBarrier),
];

$procs = [];
$pipesList = [];
foreach ($cmds as $idx => $cmd) {
    $descriptors = [
        0 => ['pipe', 'r'],
        1 => ['pipe', 'w'],
        2 => ['pipe', 'w'],
    ];
    $proc = proc_open($cmd, $descriptors, $pipes, $projectRoot);
    if (! is_resource($proc)) {
        fwrite(STDERR, "ERROR: No se pudo lanzar el proceso {$idx}\n");
        exit(1);
    }
    fclose($pipes[0]);
    $procs[$idx] = $proc;
    $pipesList[$idx] = $pipes;
}

$resultados = [];
$exitGlobal = 0;
foreach ($procs as $idx => $proc) {
    $stdout = stream_get_contents($pipesList[$idx][1]);
    $stderr = stream_get_contents($pipesList[$idx][2]);
    fclose($pipesList[$idx][1]);
    fclose($pipesList[$idx][2]);
    $code = proc_close($proc);

    if ($code !== 0) {
        fwrite(STDERR, "ERROR proceso {$idx} (exit {$code}): {$stderr}\n");
        $exitGlobal = 1;

        continue;
    }

    $decoded = json_decode((string) $stdout, true);
    if (! is_array($decoded)) {
        fwrite(STDERR, "ERROR salida no JSON en proceso {$idx}: {$stdout} {$stderr}\n");
        $exitGlobal = 1;

        continue;
    }
    $resultados[] = $decoded;
}

$totalFilas = Asistencia::query()->count();
$registradas = count(array_filter($resultados, static fn (array $r): bool => ($r['estado'] ?? '') === 'registrada'));
$duplicadas = count(array_filter($resultados, static fn (array $r): bool => ($r['estado'] ?? '') === 'duplicado'));

echo json_encode([
    'base_datos' => $dbReal,
    'puerto' => $puertoReal,
    'datadir' => $datadirReal,
    'total_asistencias_insertadas' => $totalFilas,
    'respuestas_registrada' => $registradas,
    'respuestas_duplicado' => $duplicadas,
    'detalle' => $resultados,
], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE).PHP_EOL;

if ($exitGlobal !== 0 || $totalFilas !== 1 || $registradas !== 1 || $duplicadas !== 1) {
    fwrite(STDERR, "FALLO DE CONCURRENCIA: esperado exit=0, 1 fila, 1 registrada y 1 duplicado.\n");
    exit(1);
}

echo "CONCURRENCIA MARIADB 3310 APROBADA (QR vs Manual simultáneos -> exactamente 1 registro).\n";
exit(0);
