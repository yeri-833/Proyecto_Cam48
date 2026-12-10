<?php

namespace App\Http\Controllers;

use App\Models\Alumno;
use App\Models\Evento;
use App\Models\Tutor;
use App\Services\FamiliaService;
use App\Services\RegistroAsistencias;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Query\Builder as QueryBuilder;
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
     * Panel analítico de Estadísticas sobre el esquema normalizado.
     * Respeta el aislamiento de perfiles (Secretaria nunca recibe datos de Personal)
     * y mantiene coherencia exacta con los KPIs del Dashboard mediante consultas JOIN planas.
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

        $asistenciasActivasBase = static function () use ($puedeVerPersonal): QueryBuilder {
            return DB::table('asistencias as a')
                ->join('sujetos_asistencia as sa', 'sa.id', '=', 'a.sujeto_id')
                ->leftJoin('alumnos as al', 'al.id', '=', 'sa.alumno_id')
                ->leftJoin('tutores as t', 't.id', '=', 'sa.tutor_id')
                ->leftJoin('personal as p', 'p.id', '=', 'sa.personal_id')
                ->where(static function (QueryBuilder $q) use ($puedeVerPersonal): void {
                    $q->where(static fn (QueryBuilder $sub) => $sub->where('sa.tipo_sujeto', 'Alumno')->where('al.activo', true))
                        ->orWhere(static fn (QueryBuilder $sub) => $sub->where('sa.tipo_sujeto', 'Tutor')->where('t.activo', true));

                    if ($puedeVerPersonal) {
                        $q->orWhere(static fn (QueryBuilder $sub) => $sub->where('sa.tipo_sujeto', 'Personal')->where('p.activo', true));
                    }
                });
        };

        // -----------------------------------------------------------------
        // 1. Gráfica de Dona + Totales Generales (una sola agregación por rol)
        // -----------------------------------------------------------------
        $mapaEtiquetas = [
            'Alumno' => 'Alumnos',
            'Personal' => 'Personal',
            'Tutor' => 'Tutores',
        ];
        $ordenCanonico = ['Alumnos', 'Personal', 'Tutores'];

        $conteosRolesRaw = $asistenciasActivasBase()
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

        // KPIs Generales (coherentes con Dashboard y excluyendo inactivos)
        $totalRegistros = (int) $conteosRolesRaw->sum();
        $diasActivos = (int) $asistenciasActivasBase()->distinct()->count('a.fecha_escolar');
        $totalAlumnos = Alumno::query()->where('activo', true)->count();

        $asistenciasHoy = (int) DB::table('asistencias as a')
            ->join('sujetos_asistencia as sa', 'sa.id', '=', 'a.sujeto_id')
            ->join('alumnos as al', 'al.id', '=', 'sa.alumno_id')
            ->where('a.fecha_escolar', $fechaHoy)
            ->where('sa.tipo_sujeto', 'Alumno')
            ->where('al.activo', true)
            ->distinct()
            ->count('a.sujeto_id');

        $promedioAsistenciaHoy = $totalAlumnos > 0
            ? (int) round(($asistenciasHoy / $totalAlumnos) * 100)
            : 0;

        // Tutores activos sin ningún alumno activo vinculado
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
        $graficaDias = $asistenciasActivasBase()
            ->select('a.fecha_escolar', DB::raw('COUNT(*) as total'))
            ->groupBy('a.fecha_escolar')
            ->orderByDesc('a.fecha_escolar')
            ->limit($limiteJornadas)
            ->get()
            ->reverse()
            ->values()
            ->map(static function (object $row): array {
                $fecha = (string) $row->fecha_escolar;

                return [
                    'dia' => CarbonImmutable::createFromFormat('!Y-m-d', $fecha, RegistroAsistencias::ZONA_ESCOLAR)?->format('d/m') ?? $fecha,
                    'fecha' => $fecha,
                    'total' => (int) $row->total,
                ];
            })
            ->all();

        // -----------------------------------------------------------------
        // 3. Ranking Top 20 Padres Comprometidos (deduplicado en SQL + hidratación acotada)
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
            ->distinct()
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

        // Acotar hidratación solo a candidatos con conteo >= umbral del puesto 20 (preserva desempate alfabético exacto)
        $conteosPorTutor = array_map(static fn (array $sesiones): int => count($sesiones), $sesionesPorTutor);
        arsort($conteosPorTutor);
        $valoresOrdenados = array_values($conteosPorTutor);
        $umbralTop = count($valoresOrdenados) > 20 ? $valoresOrdenados[19] : 0;

        $tutorIdsCandidatos = array_keys(array_filter(
            $conteosPorTutor,
            static fn (int $conteo): bool => $conteo >= $umbralTop
        ));

        /** @var Collection<int, Tutor> $tutoresMap */
        $tutoresMap = $tutorIdsCandidatos !== []
            ? Tutor::query()
                ->whereIn('id', $tutorIdsCandidatos)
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

        $rankingTutores = collect($tutorIdsCandidatos)
            ->map(static function (int $tutorId) use ($tutoresMap, $conteosPorTutor): ?array {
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
                    'asistencias' => $conteosPorTutor[$tutorId] ?? 0,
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
        // 4. Asistencia a Juntas y Eventos (carga en lote sin N+1 + FamiliaService)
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

        $ultimosEventos = Evento::query()
            ->where('estado', '!=', 'cancelado')
            ->orderByDesc('fecha_hora')
            ->limit(5)
            ->get();

        $eventoIds = $ultimosEventos->pluck('id')->all();
        $fechasEventos = $ultimosEventos
            ->map(static fn (Evento $ev): string => $ev->fecha_hora->copy()->setTimezone(RegistroAsistencias::ZONA_ESCOLAR)->toDateString())
            ->unique()
            ->values()
            ->all();

        /** @var array<int, list<int>> $convocadosPorEvento */
        $convocadosPorEvento = [];
        /** @var array<int, list<int>> $explicitosPorEvento */
        $explicitosPorEvento = [];
        /** @var array<string, list<int>> $historicosPorFecha */
        $historicosPorFecha = [];
        /** @var array<int, bool> $tutorIdsLote */
        $tutorIdsLote = [];

        if ($eventoIds !== []) {
            $filasConvocados = DB::table('evento_convocatorias as ec')
                ->join('tutores as t', 't.id', '=', 'ec.tutor_id')
                ->whereIn('ec.evento_id', $eventoIds)
                ->where('t.activo', true)
                ->select(['ec.evento_id', 'ec.tutor_id'])
                ->distinct()
                ->get();

            foreach ($filasConvocados as $fila) {
                $evId = (int) $fila->evento_id;
                $tId = (int) $fila->tutor_id;
                $convocadosPorEvento[$evId][] = $tId;
                $tutorIdsLote[$tId] = true;
            }

            $filasExplicitos = DB::table('asistencias as a')
                ->join('sujetos_asistencia as sa', 'sa.id', '=', 'a.sujeto_id')
                ->join('tutores as t', 't.id', '=', 'sa.tutor_id')
                ->where('sa.tipo_sujeto', 'Tutor')
                ->where('t.activo', true)
                ->whereIn('a.evento_id', $eventoIds)
                ->select(['a.evento_id', 't.id as tutor_id'])
                ->distinct()
                ->get();

            foreach ($filasExplicitos as $fila) {
                $evId = (int) $fila->evento_id;
                $tId = (int) $fila->tutor_id;
                $explicitosPorEvento[$evId][] = $tId;
                $tutorIdsLote[$tId] = true;
            }

            if ($fechasEventos !== []) {
                $filasHistoricos = DB::table('asistencias as a')
                    ->join('sujetos_asistencia as sa', 'sa.id', '=', 'a.sujeto_id')
                    ->join('tutores as t', 't.id', '=', 'sa.tutor_id')
                    ->where('sa.tipo_sujeto', 'Tutor')
                    ->where('t.activo', true)
                    ->whereNull('a.evento_id')
                    ->whereIn('a.fecha_escolar', $fechasEventos)
                    ->select(['a.fecha_escolar', 't.id as tutor_id'])
                    ->distinct()
                    ->get();

                foreach ($filasHistoricos as $fila) {
                    $fechaEv = (string) $fila->fecha_escolar;
                    $tId = (int) $fila->tutor_id;
                    $historicosPorFecha[$fechaEv][] = $tId;
                    $tutorIdsLote[$tId] = true;
                }
            }
        }

        /** @var Collection<int, Tutor> $tutoresEventosMap */
        $tutoresEventosMap = $tutorIdsLote !== []
            ? Tutor::query()->whereIn('id', array_keys($tutorIdsLote))->with('persona')->get()->keyBy('id')
            : new Collection;

        $participacionEventos = $ultimosEventos
            ->map(function (Evento $evento) use (
                $eventosPorFechaEscolar,
                $totalFamiliasActivas,
                $totalTutoresActivos,
                $convocadosPorEvento,
                $explicitosPorEvento,
                $historicosPorFecha,
                $tutoresEventosMap
            ): array {
                $fechaLocal = $evento->fecha_hora->copy()->setTimezone(RegistroAsistencias::ZONA_ESCOLAR);
                $fechaEscolarEvento = $fechaLocal->toDateString();

                // A. Familias y tutores convocados (explícitos si hay convocatorias; fallback general)
                $convocadosTutorIds = $convocadosPorEvento[$evento->id] ?? [];
                $tieneConvocatoriasExplicitas = $convocadosTutorIds !== [];

                if ($tieneConvocatoriasExplicitas) {
                    $tutoresConvocados = collect($convocadosTutorIds)
                        ->map(static fn (int $id): ?Tutor => $tutoresEventosMap->get($id))
                        ->filter()
                        ->values();
                    $familiasConvocadasCount = $this->familias->contarFamiliasUnicas($tutoresConvocados);
                    $tutoresConvocadosCount = $tutoresConvocados->count();
                } else {
                    $familiasConvocadasCount = $totalFamiliasActivas;
                    $tutoresConvocadosCount = $totalTutoresActivos;
                }

                // B. Asistencias deduplicadas (explícitas por evento_id + históricas si evento único en la fecha)
                $explicitosTutorIds = $explicitosPorEvento[$evento->id] ?? [];
                $eventosEnMismaFecha = $eventosPorFechaEscolar->get($fechaEscolarEvento)?->count() ?? 1;
                $historicosFechaIds = $historicosPorFecha[$fechaEscolarEvento] ?? [];
                $historicosAsociadosIds = [];
                $registrosAmbiguosCount = 0;

                if ($eventosEnMismaFecha === 1) {
                    $historicosBrutos = $tieneConvocatoriasExplicitas
                        ? array_values(array_intersect($historicosFechaIds, $convocadosTutorIds))
                        : $historicosFechaIds;

                    $historicosAsociadosIds = array_values(array_diff($historicosBrutos, $explicitosTutorIds));
                } else {
                    $registrosAmbiguosCount = count($historicosFechaIds);
                }

                $asistentesTutorIds = array_values(array_unique(array_merge($explicitosTutorIds, $historicosAsociadosIds)));
                $tutoresAsistentes = collect($asistentesTutorIds)
                    ->map(static fn (int $id): ?Tutor => $tutoresEventosMap->get($id))
                    ->filter()
                    ->values();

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
                'totalAlumnos' => $totalAlumnos,
                'asistenciasHoy' => $asistenciasHoy,
                'porcentajeHoy' => $promedioAsistenciaHoy,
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
