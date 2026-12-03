<?php

namespace App\Http\Controllers;

use App\Models\Asistencia;
use App\Models\Evento;
use App\Models\EventoConvocatoria;
use App\Models\SujetoAsistencia;
use App\Models\User;
use App\Services\AuditoriaAcceso;
use App\Services\KioscoLockService;
use App\Services\RegistroAsistencias;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Inertia\Inertia;
use Inertia\Response;

class AsistenciaController extends Controller
{
    public function __construct(
        private readonly RegistroAsistencias $registroAsistencias,
        private readonly KioscoLockService $kioscoLock,
    ) {}

    public function escaner(Request $request): Response
    {
        Gate::authorize('kiosco-access');

        /** @var User $user */
        $user = $request->user();
        $puedeRegistrarManual = $user->can('asistencia.manual');
        $fechaHoy = CarbonImmutable::now(RegistroAsistencias::ZONA_ESCOLAR)->toDateString();

        $inicioDiaUtc = CarbonImmutable::parse($fechaHoy, RegistroAsistencias::ZONA_ESCOLAR)->startOfDay()->utc();
        $finDiaUtc = CarbonImmutable::parse($fechaHoy, RegistroAsistencias::ZONA_ESCOLAR)->endOfDay()->utc();

        $eventosHoyModel = Evento::query()
            ->where('estado', '!=', 'cancelado')
            ->whereBetween('fecha_hora', [$inicioDiaUtc, $finDiaUtc])
            ->withCount([
                'convocatorias as convocados_count',
                'convocatorias as asistentes_count' => static fn ($q) => $q->where('asistio', true),
            ])
            ->orderBy('fecha_hora')
            ->get(['id', 'nombre_evento', 'fecha_hora', 'ubicacion']);

        $eventosHoy = $eventosHoyModel
            ->map(static fn (Evento $ev): array => [
                'id' => $ev->id,
                'nombre_evento' => $ev->nombre_evento,
                'fecha_legible' => $ev->fecha_hora->copy()->setTimezone(RegistroAsistencias::ZONA_ESCOLAR)->format('h:i A'),
                'ubicacion' => $ev->ubicacion,
                'convocados_count' => (int) ($ev->convocados_count ?? 0),
                'asistentes_count' => (int) ($ev->asistentes_count ?? 0),
            ])
            ->values()
            ->all();

        $eventosDisponibles = [];
        if ($user->isDirector()) {
            $eventosDisponibles = Evento::query()
                ->where('estado', 'programado')
                ->where('fecha_hora', '>=', $inicioDiaUtc)
                ->orderBy('fecha_hora')
                ->limit(10)
                ->get(['id', 'nombre_evento', 'fecha_hora', 'ubicacion'])
                ->map(static fn (Evento $ev): array => [
                    'id' => $ev->id,
                    'nombre_evento' => $ev->nombre_evento,
                    'fecha_legible' => $ev->fecha_hora->copy()->setTimezone(RegistroAsistencias::ZONA_ESCOLAR)->format('d/m/Y h:i A'),
                    'ubicacion' => $ev->ubicacion,
                ])
                ->values()
                ->all();
        }

        $totalHoy = Asistencia::query()
            ->where('fecha_escolar', $fechaHoy)
            ->count();

        // Privacidad de terminal: Operador en puerta no recibe listado histórico de nombres/IDs
        $ultimosRegistros = [];
        if ($user->isDirector()) {
            $ultimosRegistros = Asistencia::query()
                ->where('fecha_escolar', $fechaHoy)
                ->with(['sujeto.alumno.persona', 'sujeto.tutor.persona', 'sujeto.personal.persona', 'evento'])
                ->orderByDesc('instante_utc')
                ->orderByDesc('id')
                ->limit(15)
                ->get()
                ->map(fn (Asistencia $as): array => [
                    'id' => $as->id,
                    'persona' => $as->sujeto->nombreMostrar(),
                    'rol' => $as->sujeto->tipo_sujeto,
                    'identificador' => $as->sujeto->identificador_qr,
                    'hora' => $as->hora_escolar,
                    'modo' => $as->modo_registro,
                    'evento_nombre' => $as->evento?->nombre_evento,
                    'foto_url' => $this->resolverFotoAutorizada($as->sujeto, $user),
                ])
                ->values()
                ->all();
        }

        // Catálogo interactivo y resumen del día exclusivos para Dirección (Operador nunca recibe catálogo ni resumen)
        $sujetosManual = [];
        $resumenHoy = null;
        if ($puedeRegistrarManual) {
            $ahoraUtc = CarbonImmutable::now('UTC');

            $asistenciasHoyPorSujeto = Asistencia::query()
                ->where('fecha_escolar', $fechaHoy)
                ->with('evento:id,nombre_evento')
                ->orderByDesc('instante_utc')
                ->orderByDesc('id')
                ->get()
                ->unique('sujeto_id')
                ->keyBy('sujeto_id');

            /** @var array<int, array{evento_id: int, evento_nombre: string, asistio: bool}> $convocatoriasHoyPorTutor */
            $convocatoriasHoyPorTutor = [];
            if ($eventosHoyModel->isNotEmpty()) {
                $eventosHoyPorId = $eventosHoyModel->keyBy('id');
                $convs = EventoConvocatoria::query()
                    ->whereIn('evento_id', $eventosHoyModel->pluck('id'))
                    ->get(['evento_id', 'tutor_id', 'asistio']);

                foreach ($convs as $conv) {
                    $ev = $eventosHoyPorId->get($conv->evento_id);
                    if ($ev !== null && ! array_key_exists($conv->tutor_id, $convocatoriasHoyPorTutor)) {
                        $convocatoriasHoyPorTutor[$conv->tutor_id] = [
                            'evento_id' => $ev->id,
                            'evento_nombre' => $ev->nombre_evento,
                            'asistio' => (bool) $conv->asistio,
                        ];
                    }
                }
            }

            $sujetosActivos = SujetoAsistencia::query()
                ->where('activo', true)
                ->with(['alumno.persona', 'tutor.persona', 'personal.persona'])
                ->get()
                ->filter(static fn (SujetoAsistencia $s): bool => $s->estaEntidadActiva())
                ->values();

            $alumnosTotal = 0;
            $alumnosPresentes = 0;
            $tutoresTotal = 0;
            $tutoresPresentes = 0;
            $personalTotal = 0;
            $personalPresente = 0;

            $sujetosManual = $sujetosActivos
                ->map(function (SujetoAsistencia $s) use (
                    $user,
                    $asistenciasHoyPorSujeto,
                    $convocatoriasHoyPorTutor,
                    $ahoraUtc,
                    &$alumnosTotal,
                    &$alumnosPresentes,
                    &$tutoresTotal,
                    &$tutoresPresentes,
                    &$personalTotal,
                    &$personalPresente,
                ): array {
                    /** @var Asistencia|null $ultimaHoy */
                    $ultimaHoy = $asistenciasHoyPorSujeto->get($s->id);
                    $asistioHoy = $ultimaHoy !== null;
                    $enEnfriamiento = false;
                    $ultimaHoraLegible = null;

                    if ($ultimaHoy !== null) {
                        $ultimaUtc = CarbonImmutable::parse((string) $ultimaHoy->getRawOriginal('instante_utc'), 'UTC');
                        $diff = $ultimaUtc->diffInSeconds($ahoraUtc, false);
                        $enEnfriamiento = $diff >= 0 && $diff < RegistroAsistencias::SEGUNDOS_ENFRIAMIENTO;
                        $ultimaHoraLegible = $ultimaUtc->setTimezone(RegistroAsistencias::ZONA_ESCOLAR)->format('h:i A');
                    }

                    if ($s->tipo_sujeto === 'Alumno') {
                        $alumnosTotal++;
                        if ($asistioHoy) {
                            $alumnosPresentes++;
                        }
                    } elseif ($s->tipo_sujeto === 'Tutor') {
                        $tutoresTotal++;
                        if ($asistioHoy) {
                            $tutoresPresentes++;
                        }
                    } elseif ($s->tipo_sujeto === 'Personal') {
                        $personalTotal++;
                        if ($asistioHoy) {
                            $personalPresente++;
                        }
                    }

                    $convocatoriaHoy = ($s->tipo_sujeto === 'Tutor' && $s->tutor_id !== null)
                        ? ($convocatoriasHoyPorTutor[$s->tutor_id] ?? null)
                        : null;

                    $grupoEtiqueta = null;
                    if ($s->tipo_sujeto === 'Alumno' && $s->alumno !== null) {
                        $gradoGrupo = trim(($s->alumno->grado ?? '').' '.($s->alumno->grupo ?? ''));
                        $partes = array_filter(
                            [$s->alumno->nivel_educativo, $gradoGrupo],
                            static fn (?string $v): bool => $v !== null && trim($v) !== '',
                        );
                        $grupoEtiqueta = $partes !== [] ? implode(' · ', $partes) : null;
                    }

                    return [
                        'tipo_sujeto' => $s->tipo_sujeto,
                        'identificador_qr' => $s->identificador_qr,
                        'nombre' => $s->nombreMostrar(),
                        'subtitulo' => $this->resolverSubtituloSujeto($s),
                        'grupo' => $grupoEtiqueta,
                        'foto_url' => $this->resolverFotoAutorizada($s, $user),
                        'asistio_hoy' => $asistioHoy,
                        'ultima_hora_hoy' => $ultimaHoraLegible,
                        'ultimo_modo_hoy' => $ultimaHoy?->modo_registro,
                        'ultimo_evento_hoy' => $ultimaHoy?->evento?->nombre_evento,
                        'en_enfriamiento' => $enEnfriamiento,
                        'convocado_hoy_evento' => $convocatoriaHoy !== null ? $convocatoriaHoy['evento_nombre'] : null,
                    ];
                })
                ->sortBy('nombre', SORT_NATURAL | SORT_FLAG_CASE)
                ->values()
                ->all();

            $resumenHoy = [
                'alumnos_total' => $alumnosTotal,
                'alumnos_presentes' => $alumnosPresentes,
                'alumnos_pendientes' => max(0, $alumnosTotal - $alumnosPresentes),
                'tutores_total' => $tutoresTotal,
                'tutores_presentes' => $tutoresPresentes,
                'personal_total' => $personalTotal,
                'personal_presente' => $personalPresente,
                'total_personas' => $alumnosTotal + $tutoresTotal + $personalTotal,
                'presentes_total' => $alumnosPresentes + $tutoresPresentes + $personalPresente,
            ];
        }

        return Inertia::render('Acceso/Kiosco', [
            'kioscoBloqueado' => $this->kioscoLock->estaBloqueado($request, $user),
            'esOperador' => $user->isOperador(),
            'eventosHoy' => $eventosHoy,
            'eventosDisponibles' => $eventosDisponibles,
            'ultimosRegistros' => $ultimosRegistros,
            'totalHoy' => $totalHoy,
            'sujetosManual' => $sujetosManual,
            'resumenHoy' => $resumenHoy,
            'fechaEscolar' => $fechaHoy,
            'permisosPerfil' => [
                'gestionar_usuarios' => $user->can('gestionar-usuarios'),
                'dashboard_consultar' => $user->can('dashboard.consultar'),
                'kiosco_access' => $user->can('kiosco-access'),
                'asistencia_manual' => $puedeRegistrarManual,
            ],
        ]);
    }

    public function procesarQr(Request $request): JsonResponse
    {
        Gate::authorize('asistencia.escanear');

        $validated = $request->validate([
            'qr_data' => ['required'],
            'evento_id' => ['nullable', 'integer', 'exists:eventos,id'],
            'modo' => ['nullable', 'string', 'in:QR,USB'],
            'clave_solicitud' => ['nullable', 'string', 'max:64'],
        ]);

        /** @var User|null $actor */
        $actor = $request->user();

        // Solo Dirección en modo administrativo (no bloqueado) puede forzar manualmente un evento;
        // Operador y kiosco bloqueado siempre delegan la resolución automática al servidor.
        $permiteSeleccionManualEvento = $actor !== null
            && $actor->isDirector()
            && ! $this->kioscoLock->estaBloqueado($request, $actor);

        $eventoIdManual = ($permiteSeleccionManualEvento && isset($validated['evento_id']))
            ? (int) $validated['evento_id']
            : null;

        $resultado = $this->registroAsistencias->registrarDesdeQr(
            qrData: $validated['qr_data'],
            eventoId: $eventoIdManual,
            actor: $actor,
            claveSolicitud: isset($validated['clave_solicitud']) ? (string) $validated['clave_solicitud'] : null,
            modo: (string) ($validated['modo'] ?? 'QR'),
        );

        $sujeto = isset($resultado['asistencia'])
            ? $resultado['asistencia']->sujeto()->with(['alumno.persona', 'tutor.persona', 'personal.persona'])->first()
            : null;

        return response()->json([
            'status' => $resultado['ok'] ? 'success' : ($resultado['estado'] === 'duplicado' ? 'warning' : 'error'),
            'estado' => $resultado['estado'],
            'codigo' => $resultado['codigo'] ?? $resultado['estado'],
            'msg' => $resultado['msg'],
            'persona' => $resultado['persona'] ?? null,
            'rol' => $resultado['rol'] ?? null,
            'identificador' => $sujeto?->identificador_qr,
            'foto_url' => ($sujeto !== null && $actor !== null) ? $this->resolverFotoAutorizada($sujeto, $actor) : null,
            'hora' => $resultado['hora'] ?? null,
            'evento_id' => $resultado['evento_id'] ?? null,
            'evento_nombre' => $resultado['evento_nombre'] ?? null,
            'asignacion_automatica_evento' => (bool) ($resultado['asignacion_automatica_evento'] ?? false),
            'asistencia_id' => isset($resultado['asistencia']) ? $resultado['asistencia']->id : null,
        ], $resultado['estado'] === 'error' ? 422 : 200);
    }

    public function registrarManual(Request $request): RedirectResponse|JsonResponse
    {
        // Registro manual reservado exclusivamente para Dirección (Admin)
        Gate::authorize('asistencia.manual');

        $validated = $request->validate([
            'tipo_sujeto' => ['required', 'string', 'in:Alumno,Tutor,Personal'],
            'identificador_qr' => ['required', 'string', 'max:32'],
            'evento_id' => ['nullable', 'integer', 'exists:eventos,id'],
            'notas' => ['nullable', 'string', 'max:255'],
            'clave_solicitud' => ['nullable', 'string', 'max:64'],
        ]);

        /** @var User $actor */
        $actor = $request->user();

        $sujeto = SujetoAsistencia::query()
            ->with(['alumno.persona', 'tutor.persona', 'personal.persona'])
            ->where('tipo_sujeto', $validated['tipo_sujeto'])
            ->where('identificador_qr', trim($validated['identificador_qr']))
            ->firstOrFail();

        $resultado = $this->registroAsistencias->registrarManual(
            sujeto: $sujeto,
            eventoId: isset($validated['evento_id']) ? (int) $validated['evento_id'] : null,
            actor: $actor,
            notas: isset($validated['notas']) ? (string) $validated['notas'] : null,
            claveSolicitud: isset($validated['clave_solicitud']) ? (string) $validated['clave_solicitud'] : null,
        );

        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json([
                'status' => $resultado['ok'] ? 'success' : ($resultado['estado'] === 'duplicado' ? 'warning' : 'error'),
                'estado' => $resultado['estado'],
                'codigo' => $resultado['codigo'] ?? $resultado['estado'],
                'msg' => $resultado['msg'],
                'persona' => $resultado['persona'] ?? null,
                'rol' => $resultado['rol'] ?? $sujeto->tipo_sujeto,
                'identificador' => $sujeto->identificador_qr,
                'foto_url' => $this->resolverFotoAutorizada($sujeto, $actor),
                'hora' => $resultado['hora'] ?? null,
                'evento_id' => $resultado['evento_id'] ?? null,
                'evento_nombre' => $resultado['evento_nombre'] ?? null,
                'asignacion_automatica_evento' => (bool) ($resultado['asignacion_automatica_evento'] ?? false),
                'asistencia_id' => isset($resultado['asistencia']) ? $resultado['asistencia']->id : null,
            ], $resultado['estado'] === 'error' ? 422 : 200);
        }

        $llaveFlash = $resultado['ok'] ? 'success' : 'error';

        return redirect()->back()->with($llaveFlash, $resultado['msg']);
    }

    public function bloquearKiosco(Request $request): RedirectResponse|JsonResponse
    {
        Gate::authorize('kiosco-access');

        /** @var User $user */
        $user = $request->user();

        $cookie = $this->kioscoLock->activarBloqueo($request, $user);

        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()
                ->json(['kiosco_bloqueado' => true, 'msg' => 'Modo kiosco bloqueado en servidor.'])
                ->withCookie($cookie);
        }

        return redirect()
            ->route('kiosco.index')
            ->with('success', 'Modo kiosco bloqueado. Se requerirá contraseña para salir.')
            ->withCookie($cookie);
    }

    public function desbloquearKiosco(Request $request): RedirectResponse|JsonResponse
    {
        Gate::authorize('kiosco-access');

        /** @var User $user */
        $user = $request->user();
        $ip = (string) ($request->ip() ?? 'unknown');

        $claveCuenta = 'kiosco:unlock:user:'.$user->id;
        $claveIp = 'kiosco:unlock:ip:'.$ip;

        if (RateLimiter::tooManyAttempts($claveCuenta, 5) || RateLimiter::tooManyAttempts($claveIp, 20)) {
            $retryCuenta = RateLimiter::tooManyAttempts($claveCuenta, 5) ? RateLimiter::availableIn($claveCuenta) : 0;
            $retryIp = RateLimiter::tooManyAttempts($claveIp, 20) ? RateLimiter::availableIn($claveIp) : 0;
            $retryAfter = max(1, $retryCuenta, $retryIp);

            AuditoriaAcceso::registrar(
                actorUsuarioId: $user->id,
                accion: 'kiosco.desbloqueo_limitado',
                entidad: 'kiosco',
                referenciaInterna: "ip:{$ip}",
                resultado: 'denegado',
            );

            if ($request->header('X-Inertia')) {
                return redirect()
                    ->back()
                    ->withErrors(['password' => "Demasiados intentos de desbloqueo. Espere {$retryAfter} segundos."])
                    ->withHeaders(['Retry-After' => (string) $retryAfter]);
            }

            return response()->json([
                'message' => "Demasiados intentos de desbloqueo. Espere {$retryAfter} segundos.",
                'retry_after' => $retryAfter,
            ], 429, ['Retry-After' => (string) $retryAfter]);
        }

        $validated = $request->validate([
            'password' => ['required', 'string', 'max:72'],
            'correo_autorizador' => ['nullable', 'email', 'max:255'],
        ]);

        $autorizador = $user;
        if (! empty($validated['correo_autorizador'])) {
            $candidato = User::query()
                ->where('correo', strtolower(trim((string) $validated['correo_autorizador'])))
                ->first();

            if ($candidato !== null && $candidato->isDirector()) {
                $autorizador = $candidato;
            } else {
                $autorizador = null;
            }
        }

        if ($autorizador === null || ! Hash::check($validated['password'], $autorizador->password)) {
            RateLimiter::hit($claveCuenta, 60);
            RateLimiter::hit($claveIp, 60);

            AuditoriaAcceso::registrar(
                actorUsuarioId: $user->id,
                accion: 'kiosco.desbloqueo_fallido',
                entidad: 'kiosco',
                referenciaInterna: "ip:{$ip}",
                resultado: 'denegado',
            );

            if ($request->expectsJson() && ! $request->header('X-Inertia')) {
                return response()->json([
                    'message' => 'Contraseña incorrecta para desbloquear el kiosco.',
                ], 422);
            }

            return redirect()->back()->withErrors([
                'password' => 'Contraseña incorrecta para desbloquear el kiosco.',
            ]);
        }

        RateLimiter::clear($claveCuenta);
        $cookie = $this->kioscoLock->levantarBloqueo($request, $user, $autorizador->id);

        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()
                ->json(['kiosco_bloqueado' => false, 'msg' => 'Kiosco desbloqueado correctamente.'])
                ->withCookie($cookie);
        }

        $destino = $user->isDirector() ? route('dashboard') : route('kiosco.index');

        return redirect()
            ->to($destino)
            ->with('success', 'Bloqueo de kiosco desactivado.')
            ->withCookie($cookie);
    }

    private function resolverFotoAutorizada(SujetoAsistencia $sujeto, User $user): ?string
    {
        if ($sujeto->tipo_sujeto === 'Alumno' && $sujeto->alumno !== null && $user->can('alumnos.consultar')) {
            return $sujeto->alumno->persona->foto_perfil !== null
                ? route('fotos.alumno', $sujeto->alumno->matricula)
                : null;
        }

        if ($sujeto->tipo_sujeto === 'Tutor' && $sujeto->tutor !== null && $user->can('tutores.consultar')) {
            return $sujeto->tutor->persona->foto_perfil !== null
                ? route('fotos.tutor', $sujeto->tutor->id)
                : null;
        }

        if ($sujeto->tipo_sujeto === 'Personal' && $sujeto->personal !== null && $user->can('personal.consultar')) {
            return $sujeto->personal->persona->foto_perfil !== null
                ? route('fotos.personal', $sujeto->personal->id)
                : null;
        }

        return null;
    }

    private function resolverSubtituloSujeto(SujetoAsistencia $sujeto): string
    {
        if ($sujeto->tipo_sujeto === 'Alumno' && $sujeto->alumno !== null) {
            return trim(($sujeto->alumno->nivel_educativo ?? 'Alumno').' '.($sujeto->alumno->grado ?? '').' '.($sujeto->alumno->grupo ?? ''));
        }

        if ($sujeto->tipo_sujeto === 'Tutor' && $sujeto->tutor !== null) {
            return $sujeto->tutor->parentesco_predeterminado ?: 'Tutor';
        }

        if ($sujeto->tipo_sujeto === 'Personal' && $sujeto->personal !== null) {
            return $sujeto->personal->funcion ?? $sujeto->personal->categoria ?? 'Personal';
        }

        return $sujeto->tipo_sujeto;
    }
}
