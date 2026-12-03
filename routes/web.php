<?php

use App\Http\Controllers\AccesoPanelController;
use App\Http\Controllers\AlumnoController;
use App\Http\Controllers\AsistenciaController;
use App\Http\Controllers\Auth\AuthenticatedSessionController;
use App\Http\Controllers\Auth\NewPasswordController;
use App\Http\Controllers\Auth\PasswordResetLinkController;
use App\Http\Controllers\Auth\RegisteredUserController;
use App\Http\Controllers\CredencialController;
use App\Http\Controllers\EstadisticasController;
use App\Http\Controllers\EventoController;
use App\Http\Controllers\ExpedienteController;
use App\Http\Controllers\FotoPrivadaController;
use App\Http\Controllers\HistorialController;
use App\Http\Controllers\NotificacionController;
use App\Http\Controllers\PersonalController;
use App\Http\Controllers\TutorController;
use App\Http\Middleware\EnsureAuthorizedProfile;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

Route::get('/', static function (Request $request): RedirectResponse {
    /** @var User|null $user */
    $user = $request->user();

    if ($user === null) {
        return redirect()->route('login');
    }

    return redirect()->to(EnsureAuthorizedProfile::rutaInicioPara($user));
})->name('home');

Route::get('/privacidad', static function (Request $request): InertiaResponse {
    /** @var User|null $user */
    $user = $request->user();

    return Inertia::render('Legal/Privacidad', [
        'rutaRetorno' => $user !== null ? EnsureAuthorizedProfile::rutaInicioPara($user) : route('login'),
        'autenticado' => $user !== null,
    ]);
})->name('privacidad.show');

Route::middleware('guest')->group(function (): void {
    Route::get('/login', [AuthenticatedSessionController::class, 'create'])->name('login');
    Route::post('/login', [AuthenticatedSessionController::class, 'store'])
        ->middleware('throttle:30,1');

    Route::get('/forgot-password', [PasswordResetLinkController::class, 'create'])
        ->name('password.request');
    Route::post('/forgot-password', [PasswordResetLinkController::class, 'store'])
        ->middleware('throttle:6,1')
        ->name('password.email');

    Route::get('/reset-password/{token}', [NewPasswordController::class, 'create'])
        ->name('password.reset');
    Route::post('/reset-password', [NewPasswordController::class, 'store'])
        ->middleware('throttle:6,1')
        ->name('password.store');
});

Route::middleware(['auth', 'perfil.autorizado'])->group(function (): void {
    Route::post('/logout', [AuthenticatedSessionController::class, 'destroy'])->name('logout');

    Route::get('/dashboard', [AccesoPanelController::class, 'dashboard'])
        ->middleware('can:dashboard.consultar')
        ->name('dashboard');

    Route::get('/kiosco', [AsistenciaController::class, 'escaner'])
        ->middleware('can:kiosco-access')
        ->name('kiosco.index');
    Route::post('/kiosco/procesar-qr', [AsistenciaController::class, 'procesarQr'])
        ->middleware(['can:asistencia.escanear', 'throttle:60,1'])
        ->name('kiosco.procesar-qr');
    Route::post('/kiosco/bloquear', [AsistenciaController::class, 'bloquearKiosco'])
        ->middleware('can:kiosco-access')
        ->name('kiosco.bloquear');
    Route::post('/kiosco/desbloquear', [AsistenciaController::class, 'desbloquearKiosco'])
        ->middleware('can:kiosco-access')
        ->name('kiosco.desbloquear');
    Route::post('/asistencias/manual', [AsistenciaController::class, 'registrarManual'])
        ->middleware(['can:asistencia.manual', 'throttle:60,1'])
        ->name('asistencias.manual');

    // Módulo 1: Gestión de cuentas (solo Dirección)
    Route::middleware('can:gestionar-usuarios')->group(function (): void {
        Route::get('/register', [RegisteredUserController::class, 'create'])->name('register');
        Route::post('/register', [RegisteredUserController::class, 'store'])
            ->middleware('throttle:20,1')
            ->name('register.store');
    });

    // Módulo 2: Personas y vínculos
    Route::get('/alumnos/{matricula}', [AlumnoController::class, 'show'])
        ->middleware('can:alumnos.consultar')
        ->name('alumnos.show');
    Route::post('/alumnos', [AlumnoController::class, 'store'])
        ->middleware('can:alumnos.crear')
        ->name('alumnos.store');
    Route::put('/alumnos/{matricula}', [AlumnoController::class, 'update'])
        ->middleware('can:alumnos.actualizar')
        ->name('alumnos.update');

    Route::get('/tutores', [TutorController::class, 'index'])
        ->middleware('can:tutores.consultar')
        ->name('tutores.index');
    Route::post('/tutores', [TutorController::class, 'store'])
        ->middleware('can:tutores.crear')
        ->name('tutores.store');
    Route::put('/tutores/{tutor}', [TutorController::class, 'update'])
        ->middleware('can:tutores.actualizar')
        ->name('tutores.update');
    Route::post('/tutores/{tutor}/vincular-alumno', [TutorController::class, 'vincularAlumno'])
        ->middleware('can:tutores.actualizar')
        ->name('tutores.vincular');
    Route::delete('/tutores/{tutor}/desvincular-alumno/{matricula}', [TutorController::class, 'desvincularAlumno'])
        ->middleware('can:tutores.actualizar')
        ->name('tutores.desvincular');
    Route::post('/tutores/{tutor}/contactos-secundarios', [TutorController::class, 'agregarContactoSecundario'])
        ->middleware('can:tutores.actualizar')
        ->name('tutores.contactos.store');

    Route::middleware('can:personal.consultar')->group(function (): void {
        Route::get('/personal', [PersonalController::class, 'index'])->name('personal.index');
        Route::post('/personal', [PersonalController::class, 'store'])
            ->middleware('can:personal.crear')
            ->name('personal.store');
        Route::put('/personal/{personal}', [PersonalController::class, 'update'])
            ->middleware('can:personal.actualizar')
            ->name('personal.update');
        Route::delete('/personal/{personal}', [PersonalController::class, 'destroy'])
            ->middleware('can:personal.eliminar')
            ->name('personal.destroy');
    });

    // Fotografías privadas autorizadas por perfil (nunca expuestas en /storage)
    Route::get('/fotos/alumno/{matricula}', [FotoPrivadaController::class, 'alumno'])
        ->middleware('can:alumnos.consultar')
        ->name('fotos.alumno');
    Route::get('/fotos/tutor/{tutor}', [FotoPrivadaController::class, 'tutor'])
        ->middleware('can:tutores.consultar')
        ->name('fotos.tutor');
    Route::get('/fotos/personal/{personal}', [FotoPrivadaController::class, 'personal'])
        ->middleware('can:personal.consultar')
        ->name('fotos.personal');

    // Módulo 3: Credenciales y QR
    Route::get('/credenciales', [CredencialController::class, 'index'])
        ->middleware('can:credenciales.generar')
        ->name('credenciales.index');
    Route::post('/credenciales/regenerar', [CredencialController::class, 'regenerar'])
        ->middleware(['can:credenciales.generar', 'throttle:60,1'])
        ->name('credenciales.regenerar');

    // Módulo 4: Eventos y convocatorias
    Route::get('/eventos', [EventoController::class, 'index'])
        ->middleware('can:eventos.consultar')
        ->name('eventos.index');
    Route::post('/eventos', [EventoController::class, 'store'])
        ->middleware('can:eventos.crear')
        ->name('eventos.store');
    Route::put('/eventos/{evento}', [EventoController::class, 'update'])
        ->middleware('can:eventos.actualizar')
        ->name('eventos.update');
    Route::get('/eventos/{evento}/convocatorias', [EventoController::class, 'convocatorias'])
        ->middleware('can:convocatorias.consultar')
        ->name('eventos.convocatorias');
    Route::post('/eventos/{evento}/convocar', [EventoController::class, 'convocar'])
        ->middleware('can:convocatorias.gestionar')
        ->name('eventos.convocar');

    // Módulo 6: Historial, estadísticas y exportaciones
    Route::get('/historial', [HistorialController::class, 'index'])
        ->middleware('can:historial.consultar')
        ->name('historial.index');
    Route::get('/historial/exportar-csv', [HistorialController::class, 'exportarCsv'])
        ->middleware('can:historial.exportar')
        ->name('historial.csv');
    Route::get('/estadisticas', [EstadisticasController::class, 'index'])
        ->middleware('can:estadisticas.consultar')
        ->name('estadisticas.index');

    // Módulo 7: Expedientes privados (exclusivo de Dirección)
    Route::middleware('can:expedientes.consultar')->group(function (): void {
        Route::get('/expedientes', [ExpedienteController::class, 'index'])->name('expedientes.index');
        Route::get('/expedientes/{expediente}/ver', [ExpedienteController::class, 'ver'])->name('expedientes.ver');
        Route::get('/expedientes/{expediente}/descargar', [ExpedienteController::class, 'descargar'])->name('expedientes.descargar');
        Route::post('/expedientes', [ExpedienteController::class, 'store'])
            ->middleware('can:expedientes.gestionar')
            ->name('expedientes.store');
        Route::delete('/expedientes/{expediente}', [ExpedienteController::class, 'destroy'])
            ->middleware('can:expedientes.gestionar')
            ->name('expedientes.destroy');
    });

    // Módulo 8: Notificaciones con bandeja outbox
    Route::get('/notificaciones', [NotificacionController::class, 'index'])
        ->middleware('can:notificaciones.consultar')
        ->name('notificaciones.index');
    Route::post('/notificaciones', [NotificacionController::class, 'store'])
        ->middleware('can:notificaciones.gestionar')
        ->name('notificaciones.store');
    Route::post('/notificaciones/canales/{canal}/resolver', [NotificacionController::class, 'resolver'])
        ->middleware('can:notificaciones.gestionar')
        ->name('notificaciones.resolver');
    Route::post('/notificaciones/procesar-pendientes', [NotificacionController::class, 'procesarPendientes'])
        ->middleware('can:notificaciones.gestionar')
        ->name('notificaciones.procesar');
});
