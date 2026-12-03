<?php

namespace App\Http\Controllers;

use App\Models\Alumno;
use App\Models\Asistencia;
use App\Models\ConciliacionPendiente;
use App\Models\Evento;
use App\Models\NotificacionCanal;
use App\Models\Tutor;
use App\Models\User;
use App\Services\RegistroAsistencias;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class AccesoPanelController extends Controller
{
    public function dashboard(Request $request): Response
    {
        Gate::authorize('dashboard.consultar');

        /** @var User $user */
        $user = $request->user();
        $puedeVerExpedientes = $user->can('expedientes.consultar');
        $puedeVerPersonal = $user->can('personal.consultar');
        $puedeVerNotificaciones = $user->can('notificaciones.consultar');

        $busqueda = trim((string) $request->query('busqueda', ''));
        $estadoRaw = (string) $request->query('estado', 'activos');
        $estado = in_array($estadoRaw, ['activos', 'inactivos', 'todos'], true) ? $estadoRaw : 'activos';
        $nivelFiltro = trim((string) $request->query('nivel', ''));
        $asistenciaRaw = (string) $request->query('asistencia', 'todos');
        $asistenciaFiltro = in_array($asistenciaRaw, ['todos', 'presentes', 'pendientes', 'sin_tutor'], true)
            ? $asistenciaRaw
            : 'todos';

        $fechaEscolarHoy = CarbonImmutable::now(RegistroAsistencias::ZONA_ESCOLAR)->toDateString();

        // KPIs globales coherentes con Historial y Estadísticas (únicamente alumnos activos)
        $totalAlumnos = Alumno::query()->where('activo', true)->count();

        $asistenciasHoyFilas = Asistencia::query()
            ->join('sujetos_asistencia', 'sujetos_asistencia.id', '=', 'asistencias.sujeto_id')
            ->join('alumnos', 'alumnos.id', '=', 'sujetos_asistencia.alumno_id')
            ->where('asistencias.fecha_escolar', $fechaEscolarHoy)
            ->where('sujetos_asistencia.tipo_sujeto', 'Alumno')
            ->where('alumnos.activo', true)
            ->orderByDesc('asistencias.instante_utc')
            ->get(['alumnos.id as alumno_id', 'alumnos.matricula', 'asistencias.hora_escolar']);

        /** @var array<string, string> $mapaHoy */
        $mapaHoy = [];
        /** @var list<int> $alumnosPresentesIds */
        $alumnosPresentesIds = [];
        foreach ($asistenciasHoyFilas as $fila) {
            $mat = (string) $fila->getAttribute('matricula');
            if (! isset($mapaHoy[$mat])) {
                $mapaHoy[$mat] = (string) $fila->getAttribute('hora_escolar');
                $alumnosPresentesIds[] = (int) $fila->getAttribute('alumno_id');
            }
        }

        $asistenciasHoy = count($mapaHoy);

        $nivelesDisponibles = Alumno::query()
            ->whereNotNull('nivel_educativo')
            ->where('nivel_educativo', '!=', '')
            ->distinct()
            ->orderBy('nivel_educativo')
            ->pluck('nivel_educativo')
            ->values()
            ->all();

        $alumnosPaginados = Alumno::query()
            ->when($estado === 'activos', static fn ($q) => $q->where('alumnos.activo', true))
            ->when($estado === 'inactivos', static fn ($q) => $q->where('alumnos.activo', false))
            ->when($nivelFiltro !== '', static fn ($q) => $q->where('alumnos.nivel_educativo', $nivelFiltro))
            ->when($asistenciaFiltro === 'presentes', static function ($q) use ($alumnosPresentesIds): void {
                if ($alumnosPresentesIds === []) {
                    $q->whereRaw('1 = 0');
                } else {
                    $q->where('alumnos.activo', true)->whereIn('alumnos.id', $alumnosPresentesIds);
                }
            })
            ->when($asistenciaFiltro === 'pendientes', static function ($q) use ($alumnosPresentesIds): void {
                $q->where('alumnos.activo', true);
                if ($alumnosPresentesIds !== []) {
                    $q->whereNotIn('alumnos.id', $alumnosPresentesIds);
                }
            })
            ->when($asistenciaFiltro === 'sin_tutor', static function ($q): void {
                $q->where('alumnos.activo', true)
                    ->whereDoesntHave('tutores', static fn ($sub) => $sub->where('tutores.activo', true)->where('alumno_tutor.activo', true));
            })
            ->with([
                'persona',
                'tutores' => static fn ($q) => $q
                    ->where('tutores.activo', true)
                    ->wherePivot('activo', true)
                    ->with('persona'),
            ])
            ->when($puedeVerExpedientes, static fn ($q) => $q->withCount('expedientes'))
            ->when($busqueda !== '', static function ($query) use ($busqueda): void {
                $query->where(function ($sub) use ($busqueda): void {
                    $sub->where('alumnos.matricula', 'LIKE', "%{$busqueda}%")
                        ->orWhere('personas.nombre', 'LIKE', "%{$busqueda}%")
                        ->orWhere('personas.apellido', 'LIKE', "%{$busqueda}%")
                        ->orWhere('personas.nombre_completo', 'LIKE', "%{$busqueda}%")
                        ->orWhere('personas.curp', 'LIKE', "%{$busqueda}%");
                });
            })
            ->join('personas', 'personas.id', '=', 'alumnos.persona_id')
            ->select('alumnos.*')
            ->orderBy('personas.apellido')
            ->orderBy('personas.nombre')
            ->paginate(15)
            ->withQueryString();

        // Última fecha de asistencia para los alumnos visibles en la página actual (1 sola consulta)
        $idsPagina = $alumnosPaginados->getCollection()->pluck('id')->all();
        /** @var array<int, string> $ultimaAsistenciaPorAlumno */
        $ultimaAsistenciaPorAlumno = [];
        if ($idsPagina !== []) {
            $ultimas = Asistencia::query()
                ->join('sujetos_asistencia', 'sujetos_asistencia.id', '=', 'asistencias.sujeto_id')
                ->where('sujetos_asistencia.tipo_sujeto', 'Alumno')
                ->whereIn('sujetos_asistencia.alumno_id', $idsPagina)
                ->groupBy('sujetos_asistencia.alumno_id')
                ->get([
                    'sujetos_asistencia.alumno_id',
                    DB::raw('MAX(asistencias.fecha_escolar) as ultima_fecha'),
                ]);

            foreach ($ultimas as $u) {
                $ultimaAsistenciaPorAlumno[(int) $u->getAttribute('alumno_id')] = (string) $u->getAttribute('ultima_fecha');
            }
        }

        $alumnos = $alumnosPaginados->through(static fn (Alumno $alumno): array => [
            'id' => $alumno->id,
            'matricula' => $alumno->matricula,
            'nombre' => $alumno->persona->nombre,
            'apellido' => $alumno->persona->apellido,
            'nombre_completo' => $alumno->persona->nombre_completo,
            'sexo' => $alumno->sexo,
            'curp' => $alumno->persona->curp,
            'fecha_nacimiento' => $alumno->fecha_nacimiento?->format('Y-m-d'),
            'edad' => $alumno->edad,
            'nivel_educativo' => $alumno->nivel_educativo,
            'grado' => $alumno->grado,
            'grupo' => $alumno->grupo,
            'discapacidad' => $alumno->discapacidad,
            'comentarios' => $alumno->comentarios,
            'activo' => $alumno->activo,
            'foto_url' => $alumno->persona->foto_perfil !== null ? route('fotos.alumno', $alumno->matricula) : null,
            'tutor' => $alumno->tutorPrincipalNombre() ?? 'No asignado',
            'tutores' => $alumno->tutores->map(static fn (Tutor $tutor): array => [
                'id' => $tutor->id,
                'nombre_completo' => $tutor->persona->nombre_completo,
                'telefono' => $tutor->persona->telefono,
                'parentesco' => (string) ($tutor->pivot->parentesco ?? $tutor->parentesco_predeterminado),
                'es_tutor_principal' => (bool) ($tutor->pivot->es_tutor_principal ?? false),
                'autorizado_recoger' => (bool) ($tutor->pivot->autorizado_recoger ?? true),
            ])->values()->all(),
            'asistio_hoy' => $alumno->activo && isset($mapaHoy[$alumno->matricula]),
            'hora_asistencia_hoy' => $alumno->activo ? ($mapaHoy[$alumno->matricula] ?? null) : null,
            'ultima_asistencia' => $ultimaAsistenciaPorAlumno[$alumno->id] ?? null,
            'expedientes_count' => $puedeVerExpedientes ? (int) ($alumno->expedientes_count ?? 0) : null,
        ]);

        $tutoresDisponibles = Tutor::query()
            ->where('tutores.activo', true)
            ->join('personas', 'personas.id', '=', 'tutores.persona_id')
            ->select(['tutores.id', 'personas.nombre_completo', 'personas.telefono', 'tutores.parentesco_predeterminado'])
            ->orderBy('personas.nombre_completo')
            ->get()
            ->map(static fn (Tutor $t): array => [
                'id' => $t->id,
                'nombre_completo' => (string) $t->getAttribute('nombre_completo'),
                'telefono' => $t->getAttribute('telefono'),
                'parentesco' => $t->parentesco_predeterminado,
            ])
            ->values()
            ->all();

        $inicioDiaUtc = CarbonImmutable::parse($fechaEscolarHoy, RegistroAsistencias::ZONA_ESCOLAR)->startOfDay()->utc();
        $proximoEventoModel = Evento::query()
            ->where('estado', 'programado')
            ->where('fecha_hora', '>=', $inicioDiaUtc)
            ->withCount([
                'convocatorias as convocados_count',
                'convocatorias as asistentes_count' => static fn ($q) => $q->where('asistio', true),
            ])
            ->orderBy('fecha_hora')
            ->first();

        $proximoEvento = null;
        if ($proximoEventoModel !== null) {
            $fechaLocalEv = $proximoEventoModel->fecha_hora->copy()->setTimezone(RegistroAsistencias::ZONA_ESCOLAR);
            $proximoEvento = [
                'id' => $proximoEventoModel->id,
                'nombre_evento' => $proximoEventoModel->nombre_evento,
                'fecha_hora' => $fechaLocalEv->toIso8601String(),
                'fecha_legible' => $fechaLocalEv->format('d/m/Y h:i A'),
                'ubicacion' => $proximoEventoModel->ubicacion,
                'es_hoy' => $fechaLocalEv->toDateString() === $fechaEscolarHoy,
                'convocados_count' => (int) ($proximoEventoModel->convocados_count ?? 0),
                'asistentes_count' => (int) ($proximoEventoModel->asistentes_count ?? 0),
            ];
        }

        // Eventos para el calendario escolar colapsable del Dashboard
        $eventosCalendario = Evento::query()
            ->orderBy('fecha_hora')
            ->get(['id', 'nombre_evento', 'fecha_hora', 'ubicacion', 'estado'])
            ->map(static function (Evento $ev): array {
                $fechaLocal = $ev->fecha_hora->copy()->setTimezone(RegistroAsistencias::ZONA_ESCOLAR);

                return [
                    'id' => $ev->id,
                    'nombre_evento' => $ev->nombre_evento,
                    'fecha_hora' => $fechaLocal->format('Y-m-d\TH:i'),
                    'fecha_legible' => $fechaLocal->format('d/m/Y h:i A'),
                    'ubicacion' => $ev->ubicacion,
                    'estado' => $ev->estado,
                ];
            })
            ->values()
            ->all();

        // Alertas operativas accionables
        $alumnosSinTutor = Alumno::query()
            ->where('activo', true)
            ->whereDoesntHave('tutores', static fn ($q) => $q->where('tutores.activo', true)->where('alumno_tutor.activo', true))
            ->count();

        $notificacionesPendientes = $puedeVerNotificaciones
            ? NotificacionCanal::query()->where('estado', 'pendiente')->count()
            : 0;

        $notificacionesRevision = $puedeVerNotificaciones
            ? NotificacionCanal::query()->where('estado', 'incierto_revision')->count()
            : 0;

        $conciliacionesPendientes = ConciliacionPendiente::query()->where('estado', 'pendiente')->count();

        // Pulso en vivo del día: últimos 5 accesos (respetando aislamiento de Personal para Secretaría)
        $ultimosAccesosHoy = Asistencia::query()
            ->where('fecha_escolar', $fechaEscolarHoy)
            ->whereHas('sujeto', static function ($q) use ($puedeVerPersonal): void {
                if (! $puedeVerPersonal) {
                    $q->where('tipo_sujeto', '!=', 'Personal');
                }
            })
            ->with(['sujeto.alumno.persona', 'sujeto.tutor.persona', 'sujeto.personal.persona', 'evento:id,nombre_evento'])
            ->orderByDesc('instante_utc')
            ->orderByDesc('id')
            ->limit(5)
            ->get()
            ->map(static fn (Asistencia $a): array => [
                'id' => $a->id,
                'persona' => $a->sujeto->nombreMostrar(),
                'rol' => $a->sujeto->tipo_sujeto,
                'identificador' => $a->sujeto->identificador_qr,
                'hora' => $a->hora_escolar,
                'modo' => $a->modo_registro,
                'evento_nombre' => $a->evento?->nombre_evento,
            ])
            ->values()
            ->all();

        // Tendencia de asistencia (hoy vs promedio de hasta las últimas 5 jornadas escolares previas)
        $porcentajeHoy = $totalAlumnos > 0 ? (int) round(($asistenciasHoy / $totalAlumnos) * 100) : 0;
        $jornadasPrevias = Asistencia::query()
            ->join('sujetos_asistencia', 'sujetos_asistencia.id', '=', 'asistencias.sujeto_id')
            ->join('alumnos', 'alumnos.id', '=', 'sujetos_asistencia.alumno_id')
            ->where('sujetos_asistencia.tipo_sujeto', 'Alumno')
            ->where('alumnos.activo', true)
            ->where('asistencias.fecha_escolar', '<', $fechaEscolarHoy)
            ->groupBy('asistencias.fecha_escolar')
            ->orderByDesc('asistencias.fecha_escolar')
            ->limit(5)
            ->get([
                'asistencias.fecha_escolar',
                DB::raw('COUNT(DISTINCT alumnos.id) as presentes'),
            ]);

        $promedioReciente = null;
        if ($totalAlumnos > 0 && $jornadasPrevias->isNotEmpty()) {
            $sumaPorcentajes = 0.0;
            foreach ($jornadasPrevias as $j) {
                $sumaPorcentajes += min(100.0, (((int) $j->getAttribute('presentes')) / $totalAlumnos) * 100.0);
            }
            $promedioReciente = (int) round($sumaPorcentajes / $jornadasPrevias->count());
        }

        return Inertia::render('Acceso/Dashboard', [
            'stats' => [
                'totalAlumnos' => $totalAlumnos,
                'asistenciasHoy' => $asistenciasHoy,
                'pendientes' => max(0, $totalAlumnos - $asistenciasHoy),
            ],
            'tendenciaAsistencia' => [
                'porcentaje_hoy' => $porcentajeHoy,
                'promedio_reciente' => $promedioReciente,
                'delta_puntos' => $promedioReciente !== null ? ($porcentajeHoy - $promedioReciente) : null,
                'jornadas_base' => $jornadasPrevias->count(),
            ],
            'alertasOperativas' => [
                'alumnos_sin_tutor' => $alumnosSinTutor,
                'notificaciones_pendientes' => $notificacionesPendientes,
                'notificaciones_revision' => $notificacionesRevision,
                'conciliaciones_pendientes' => $conciliacionesPendientes,
            ],
            'ultimosAccesosHoy' => $ultimosAccesosHoy,
            'nivelesDisponibles' => $nivelesDisponibles,
            'alumnos' => $alumnos,
            'tutoresDisponibles' => $tutoresDisponibles,
            'proximoEvento' => $proximoEvento,
            'eventosCalendario' => $eventosCalendario,
            'filtros' => [
                'busqueda' => $busqueda,
                'estado' => $estado,
                'nivel' => $nivelFiltro,
                'asistencia' => $asistenciaFiltro,
            ],
            'conciliacionesPendientes' => $conciliacionesPendientes,
            'resumen' => [
                'totalCuentas' => User::query()->count(),
                'directores' => User::query()->whereIn('tipo_usuario', ['Director', 'Directivo'])->count(),
                'secretarias' => User::query()->whereIn('tipo_usuario', ['Secretaria', 'Secretario'])->count(),
                'operadores' => User::query()->where('tipo_usuario', 'Operador')->count(),
            ],
            'permisosPerfil' => [
                'gestionar_usuarios' => $user->can('gestionar-usuarios'),
                'dashboard_consultar' => $user->can('dashboard.consultar'),
                'kiosco_access' => $user->can('kiosco-access'),
                'asistencia_manual' => $user->can('asistencia.manual'),
                'alumnos_crear' => $user->can('alumnos.crear'),
                'alumnos_actualizar' => $user->can('alumnos.actualizar'),
                'tutores_actualizar' => $user->can('tutores.actualizar'),
                'credenciales_generar' => $user->can('credenciales.generar'),
                'expedientes_consultar' => $puedeVerExpedientes,
                'notificaciones_consultar' => $puedeVerNotificaciones,
            ],
        ]);
    }

    public function kiosco(Request $request): Response
    {
        Gate::authorize('kiosco-access');

        /** @var User $user */
        $user = $request->user();

        return Inertia::render('Acceso/Kiosco', [
            'permisosPerfil' => [
                'gestionar_usuarios' => $user->can('gestionar-usuarios'),
                'dashboard_consultar' => $user->can('dashboard.consultar'),
                'kiosco_access' => $user->can('kiosco-access'),
            ],
        ]);
    }
}
