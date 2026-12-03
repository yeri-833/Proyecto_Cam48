<?php

namespace App\Http\Controllers;

use App\Models\Alumno;
use App\Models\Asistencia;
use App\Models\Evento;
use App\Models\Tutor;
use App\Services\FamiliaService;
use App\Services\RegistroAsistencias;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class EstadisticasController extends Controller
{
    private const PERIODOS_PERMITIDOS = [
        '7d' => 7,
        '14d' => 14,
        '30d' => 30,
    ];

    public function __construct(private readonly FamiliaService $familias) {}

    /**
     * Panel analítico de Estadísticas (restaurado de v1.4.8 sobre el esquema normalizado v1.4.9).
     * Respeta el aislamiento de perfiles (Secretaria nunca recibe datos de Personal)
     * y mantiene coherencia exacta con los KPIs del Dashboard.
     */
    public function index(Request $request): Response
    {
        Gate::authorize('estadisticas.consultar');

        $this->familias->limpiarCache();

        $puedeVerPersonal = Gate::allows('personal.consultar');
        $fechaHoy = CarbonImmutable::now(RegistroAsistencias::ZONA_ESCOLAR)->toDateString();

        $periodoRaw = $request->query('periodo', '7d');
        $periodo = is_string($periodoRaw) && isset(self::PERIODOS_PERMITIDOS[$periodoRaw])
            ? $periodoRaw
            : '7d';
        $limiteJornadas = self::PERIODOS_PERMITIDOS[$periodo];

        $baseQuery = static function () use ($puedeVerPersonal): Builder {
            return Asistencia::query()->whereHas('sujeto', static function (Builder $sq) use ($puedeVerPersonal): void {
                $sq->where(static function (Builder $activoQuery) use ($puedeVerPersonal): void {
                    $activoQuery
                        ->where(static fn (Builder $q) => $q
                            ->where('tipo_sujeto', 'Alumno')
                            ->whereHas('alumno', static fn (Builder $aq) => $aq->where('activo', true))
                        )
                        ->orWhere(static fn (Builder $q) => $q
                            ->where('tipo_sujeto', 'Tutor')
                            ->whereHas('tutor', static fn (Builder $tq) => $tq->where('activo', true))
                        );

                    if ($puedeVerPersonal) {
                        $activoQuery->orWhere(static fn (Builder $q) => $q
                            ->where('tipo_sujeto', 'Personal')
                            ->whereHas('personal', static fn (Builder $pq) => $pq->where('activo', true))
                        );
                    }
                });
            });
        };

        // -----------------------------------------------------------------
        // 1. KPIs Generales (coherentes con Dashboard y excluyendo inactivos)
        // -----------------------------------------------------------------
        $diasActivos = $baseQuery()->distinct('fecha_escolar')->count('fecha_escolar');
        $totalRegistros = $baseQuery()->count();
        $totalAlumnos = Alumno::query()->where('activo', true)->count();

        $asistenciasHoy = Asistencia::query()
            ->where('fecha_escolar', $fechaHoy)
            ->whereHas('sujeto', static fn (Builder $sq) => $sq
                ->where('tipo_sujeto', 'Alumno')
                ->whereHas('alumno', static fn (Builder $aq) => $aq->where('activo', true))
            )
            ->distinct('sujeto_id')
            ->count('sujeto_id');

        $promedioAsistenciaHoy = $totalAlumnos > 0
            ? (int) round(($asistenciasHoy / $totalAlumnos) * 100)
            : 0;

        // Tutores activos sin ningún alumno activo vinculado (equivalente v1.4.8 de tutoresInactivos)
        $tutoresInactivos = Tutor::query()
            ->where('activo', true)
            ->whereDoesntHave('alumnos', static function (Builder $q): void {
                $q->where('alumnos.activo', true)
                    ->where('alumno_tutor.activo', true);
            })
            ->count();

        // -----------------------------------------------------------------
        // 2. Gráfica de Barras: últimas N jornadas escolares con actividad
        // -----------------------------------------------------------------
        $graficaDias = $baseQuery()
            ->select('fecha_escolar', DB::raw('COUNT(*) as total'))
            ->groupBy('fecha_escolar')
            ->orderByDesc('fecha_escolar')
            ->limit($limiteJornadas)
            ->get()
            ->reverse()
            ->values()
            ->map(static fn (Asistencia $row): array => [
                'dia' => CarbonImmutable::createFromFormat('!Y-m-d', $row->fecha_escolar, RegistroAsistencias::ZONA_ESCOLAR)?->format('d/m') ?? $row->fecha_escolar,
                'fecha' => $row->fecha_escolar,
                'total' => (int) $row->getAttribute('total'),
            ])
            ->all();

        // -----------------------------------------------------------------
        // 3. Gráfica de Dona: participación por rol autorizado
        // -----------------------------------------------------------------
        $mapaEtiquetas = [
            'Alumno' => 'Alumnos',
            'Personal' => 'Personal',
            'Tutor' => 'Tutores',
        ];
        $ordenCanonico = ['Alumnos', 'Personal', 'Tutores'];

        $conteosRolesRaw = DB::table('asistencias as a')
            ->join('sujetos_asistencia as sa', 'sa.id', '=', 'a.sujeto_id')
            ->leftJoin('alumnos as al', 'al.id', '=', 'sa.alumno_id')
            ->leftJoin('tutores as t', 't.id', '=', 'sa.tutor_id')
            ->leftJoin('personal as p', 'p.id', '=', 'sa.personal_id')
            ->where(static function ($q) use ($puedeVerPersonal): void {
                $q->where(static fn ($sub) => $sub->where('sa.tipo_sujeto', 'Alumno')->where('al.activo', true))
                    ->orWhere(static fn ($sub) => $sub->where('sa.tipo_sujeto', 'Tutor')->where('t.activo', true));

                if ($puedeVerPersonal) {
                    $q->orWhere(static fn ($sub) => $sub->where('sa.tipo_sujeto', 'Personal')->where('p.activo', true));
                }
            })
            ->select('sa.tipo_sujeto', DB::raw('COUNT(*) as total'))
            ->groupBy('sa.tipo_sujeto')
            ->pluck('total', 'sa.tipo_sujeto');

        $graficaRoles = [];
        foreach ($ordenCanonico as $etiqueta) {
            $clave = array_search($etiqueta, $mapaEtiquetas, true);
            if ($clave === false) {
                continue;
            }
            if ($clave === 'Personal' && ! $puedeVerPersonal) {
                continue;
            }
            $total = (int) ($conteosRolesRaw[$clave] ?? 0);
            if ($total > 0) {
                $graficaRoles[] = [
                    'tipo' => $etiqueta,
                    'total' => $total,
                ];
            }
        }

        // -----------------------------------------------------------------
        // 4. Ranking Top 20 Padres Comprometidos (sesiones deduplicadas + unificación evento único por fecha)
        // -----------------------------------------------------------------
        $eventosActivos = Evento::query()
            ->where('estado', '!=', 'cancelado')
            ->get(['id', 'nombre_evento', 'fecha_hora']);

        $eventosPorFechaEscolar = $eventosActivos->groupBy(
            static fn (Evento $ev): string => $ev->fecha_hora->copy()->setTimezone(RegistroAsistencias::ZONA_ESCOLAR)->toDateString()
        );

        $registrosTutores = DB::table('asistencias as a')
            ->join('sujetos_asistencia as sa', 'sa.id', '=', 'a.sujeto_id')
            ->join('tutores as t', 't.id', '=', 'sa.tutor_id')
            ->where('sa.tipo_sujeto', 'Tutor')
            ->where('t.activo', true)
            ->select(['t.id as tutor_id', 'a.evento_id', 'a.fecha_escolar'])
            ->get();

        /** @var array<int, array<string, bool>> $sesionesPorTutor */
        $sesionesPorTutor = [];
        foreach ($registrosTutores as $reg) {
            $tutorId = (int) $reg->tutor_id;
            $fechaStr = (string) $reg->fecha_escolar;

            if ($reg->evento_id !== null) {
                $sesionKey = 'ev:'.(int) $reg->evento_id;
            } else {
                $eventosFecha = $eventosPorFechaEscolar->get($fechaStr);
                if ($eventosFecha !== null && $eventosFecha->count() === 1) {
                    /** @var Evento $unicoEvento */
                    $unicoEvento = $eventosFecha->first();
                    $sesionKey = 'ev:'.$unicoEvento->id;
                } else {
                    $sesionKey = 'fecha:'.$fechaStr;
                }
            }

            $sesionesPorTutor[$tutorId][$sesionKey] = true;
        }

        $tutorIdsConAsistencia = array_keys($sesionesPorTutor);
        /** @var Collection<int, Tutor> $tutoresMap */
        $tutoresMap = $tutorIdsConAsistencia !== []
            ? Tutor::query()
                ->whereIn('id', $tutorIdsConAsistencia)
                ->where('activo', true)
                ->with([
                    'persona',
                    'alumnos' => static fn ($q) => $q
                        ->where('alumnos.activo', true)
                        ->wherePivot('activo', true)
                        ->with('persona'),
                ])
                ->get()
                ->keyBy('id')
            : new Collection;

        $rankingTutores = collect($sesionesPorTutor)
            ->map(static function (array $sesiones, int $tutorId) use ($tutoresMap): ?array {
                /** @var Tutor|null $tutor */
                $tutor = $tutoresMap->get($tutorId);
                if ($tutor === null) {
                    return null;
                }

                $nombresAlumnos = $tutor->alumnos
                    ->map(static fn (Alumno $al): string => mb_strtoupper(trim($al->persona->nombre_completo), 'UTF-8'))
                    ->filter(static fn (string $n): bool => $n !== '')
                    ->values()
                    ->implode(', ');

                $matriculas = $tutor->alumnos
                    ->pluck('matricula')
                    ->values()
                    ->implode(', ');

                return [
                    'tutor_id' => $tutor->id,
                    'nombre_tutor' => mb_strtoupper(trim($tutor->persona->nombre_completo), 'UTF-8'),
                    'telefono' => $tutor->persona->telefono,
                    'nombre_alumno' => $nombresAlumnos !== '' ? $nombresAlumnos : 'Sin alumno',
                    'matricula_alumno' => $matriculas !== '' ? $matriculas : null,
                    'asistencias' => count($sesiones),
                ];
            })
            ->filter()
            ->sort(static function (array $a, array $b): int {
                if ($b['asistencias'] !== $a['asistencias']) {
                    return $b['asistencias'] <=> $a['asistencias'];
                }

                return strcmp($a['nombre_tutor'], $b['nombre_tutor']);
            })
            ->take(20)
            ->values()
            ->all();

        // -----------------------------------------------------------------
        // 5. Asistencia a Juntas y Eventos (familias únicas vía FamiliaService)
        // -----------------------------------------------------------------
        $tutoresActivosConAlumno = Tutor::query()
            ->where('activo', true)
            ->whereHas('alumnos', static function (Builder $q): void {
                $q->where('alumnos.activo', true)
                    ->where('alumno_tutor.activo', true);
            })
            ->with('persona')
            ->get();

        if ($tutoresActivosConAlumno->isEmpty()) {
            $tutoresActivosConAlumno = Tutor::query()
                ->where('activo', true)
                ->with('persona')
                ->get();
        }

        $totalFamiliasActivas = $this->familias->contarFamiliasUnicas($tutoresActivosConAlumno);
        $totalTutoresActivos = $tutoresActivosConAlumno->count();

        $participacionEventos = Evento::query()
            ->where('estado', '!=', 'cancelado')
            ->orderByDesc('fecha_hora')
            ->limit(5)
            ->get()
            ->map(function (Evento $evento) use ($eventosPorFechaEscolar, $totalFamiliasActivas, $totalTutoresActivos): array {
                $fechaLocal = $evento->fecha_hora->copy()->setTimezone(RegistroAsistencias::ZONA_ESCOLAR);
                $fechaEscolarEvento = $fechaLocal->toDateString();

                // A. Familias y tutores convocados (explícitos si hay convocatorias; fallback general)
                $convocadosTutorIds = DB::table('evento_convocatorias as ec')
                    ->join('tutores as t', 't.id', '=', 'ec.tutor_id')
                    ->where('ec.evento_id', $evento->id)
                    ->where('t.activo', true)
                    ->distinct()
                    ->pluck('ec.tutor_id')
                    ->map(static fn (mixed $id): int => (int) $id)
                    ->values()
                    ->all();

                $tieneConvocatoriasExplicitas = $convocadosTutorIds !== [];

                if ($tieneConvocatoriasExplicitas) {
                    $tutoresConvocados = Tutor::query()
                        ->whereIn('id', $convocadosTutorIds)
                        ->with('persona')
                        ->get();
                    $familiasConvocadasCount = $this->familias->contarFamiliasUnicas($tutoresConvocados);
                    $tutoresConvocadosCount = $tutoresConvocados->count();
                } else {
                    $familiasConvocadasCount = $totalFamiliasActivas;
                    $tutoresConvocadosCount = $totalTutoresActivos;
                }

                // B. Asistencias deduplicadas (explícitas por evento_id + históricas si evento único en la fecha)
                $explicitosTutorIds = DB::table('asistencias as a')
                    ->join('sujetos_asistencia as sa', 'sa.id', '=', 'a.sujeto_id')
                    ->join('tutores as t', 't.id', '=', 'sa.tutor_id')
                    ->where('sa.tipo_sujeto', 'Tutor')
                    ->where('t.activo', true)
                    ->where('a.evento_id', $evento->id)
                    ->distinct()
                    ->pluck('t.id')
                    ->map(static fn (mixed $id): int => (int) $id)
                    ->values()
                    ->all();

                $eventosEnMismaFecha = $eventosPorFechaEscolar->get($fechaEscolarEvento)?->count() ?? 1;
                $historicosAsociadosIds = [];
                $registrosAmbiguosCount = 0;

                if ($eventosEnMismaFecha === 1) {
                    $historicosQuery = DB::table('asistencias as a')
                        ->join('sujetos_asistencia as sa', 'sa.id', '=', 'a.sujeto_id')
                        ->join('tutores as t', 't.id', '=', 'sa.tutor_id')
                        ->where('sa.tipo_sujeto', 'Tutor')
                        ->where('t.activo', true)
                        ->whereNull('a.evento_id')
                        ->where('a.fecha_escolar', $fechaEscolarEvento);

                    if ($tieneConvocatoriasExplicitas) {
                        $historicosQuery->whereIn('t.id', $convocadosTutorIds);
                    }

                    $historicosBrutos = $historicosQuery
                        ->distinct()
                        ->pluck('t.id')
                        ->map(static fn (mixed $id): int => (int) $id)
                        ->values()
                        ->all();

                    $historicosAsociadosIds = array_values(array_diff($historicosBrutos, $explicitosTutorIds));
                } else {
                    $registrosAmbiguosCount = DB::table('asistencias as a')
                        ->join('sujetos_asistencia as sa', 'sa.id', '=', 'a.sujeto_id')
                        ->join('tutores as t', 't.id', '=', 'sa.tutor_id')
                        ->where('sa.tipo_sujeto', 'Tutor')
                        ->where('t.activo', true)
                        ->whereNull('a.evento_id')
                        ->where('a.fecha_escolar', $fechaEscolarEvento)
                        ->distinct('t.id')
                        ->count('t.id');
                }

                $asistentesTutorIds = array_values(array_unique(array_merge($explicitosTutorIds, $historicosAsociadosIds)));
                $tutoresAsistentes = $asistentesTutorIds !== []
                    ? Tutor::query()->whereIn('id', $asistentesTutorIds)->with('persona')->get()
                    : new Collection;

                $familiasAsistentes = $this->familias->contarFamiliasUnicas($tutoresAsistentes);
                $tutoresPersonasCount = $tutoresAsistentes->count();

                $porcentaje = $familiasConvocadasCount > 0
                    ? min(100, (int) round(($familiasAsistentes / $familiasConvocadasCount) * 100))
                    : 0;

                return [
                    'id' => $evento->id,
                    'nombre' => $evento->nombre_evento,
                    'nombre_evento' => $evento->nombre_evento,
                    'fecha' => $fechaLocal->format('d/m/Y'),
                    'convocados' => $familiasConvocadasCount,
                    'tutores_convocados' => $tutoresConvocadosCount,
                    'asistentes' => $familiasAsistentes,
                    'tutores_asistentes' => $tutoresPersonasCount,
                    'asistentes_explicitos' => count($explicitosTutorIds),
                    'asistentes_historicos' => count($historicosAsociadosIds),
                    'registros_ambiguos' => $registrosAmbiguosCount,
                    'es_fecha_ambigua' => $eventosEnMismaFecha > 1,
                    'porcentaje' => $porcentaje,
                ];
            })
            ->values()
            ->all();

        return Inertia::render('Estadisticas/Index', [
            'kpis' => [
                'diasActivos' => $diasActivos,
                'promedioAsistenciaHoy' => $promedioAsistenciaHoy,
                'tutoresInactivos' => $tutoresInactivos,
                // Alias conservados para compatibilidad con contratos previos
                'totalAlumnos' => $totalAlumnos,
                'asistenciasHoy' => $asistenciasHoy,
                'porcentajeHoy' => $promedioAsistenciaHoy,
                'diasConAsistencia' => $diasActivos,
                'totalRegistros' => $totalRegistros,
            ],
            'graficaDias' => $graficaDias,
            'graficaRoles' => $graficaRoles,
            'rankingTutores' => $rankingTutores,
            'participacionEventos' => $participacionEventos,
            'filtros' => [
                'periodo' => $periodo,
            ],
            'puedeVerPersonal' => $puedeVerPersonal,
        ]);
    }
}
