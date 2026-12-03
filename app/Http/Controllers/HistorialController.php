<?php

namespace App\Http\Controllers;

use App\Models\Asistencia;
use App\Models\User;
use App\Services\AuditoriaAcceso;
use App\Services\RegistroAsistencias;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class HistorialController extends Controller
{
    public function index(Request $request): Response
    {
        Gate::authorize('historial.consultar');

        [$fecha, $busqueda, $rol] = $this->extraerFiltros($request);
        $puedeVerPersonal = Gate::allows('personal.consultar');

        $conteosRaw = $this->consultaBaseAutorizada($fecha, $puedeVerPersonal)
            ->join('sujetos_asistencia as sa_count', 'sa_count.id', '=', 'asistencias.sujeto_id')
            ->selectRaw('sa_count.tipo_sujeto, COUNT(*) as total')
            ->groupBy('sa_count.tipo_sujeto')
            ->pluck('total', 'sa_count.tipo_sujeto');

        $estadisticas = [
            'Alumno' => (int) ($conteosRaw['Alumno'] ?? 0),
            'Tutor' => (int) ($conteosRaw['Tutor'] ?? 0),
            'Personal' => $puedeVerPersonal ? (int) ($conteosRaw['Personal'] ?? 0) : 0,
            'total' => (int) ($conteosRaw['Alumno'] ?? 0)
                + (int) ($conteosRaw['Tutor'] ?? 0)
                + ($puedeVerPersonal ? (int) ($conteosRaw['Personal'] ?? 0) : 0),
        ];

        $registros = $this->consultaFiltrada($fecha, $busqueda, $rol, $puedeVerPersonal)
            ->with([
                'sujeto.alumno.persona',
                'sujeto.tutor.persona',
                'sujeto.tutor.alumnos' => static fn ($q) => $q->wherePivot('activo', true)->with('persona'),
                'sujeto.personal.persona',
                'evento',
            ])
            ->orderByDesc('hora_escolar')
            ->orderByDesc('id')
            ->paginate(50)
            ->withQueryString()
            ->through(static fn (Asistencia $as): array => [
                'id' => $as->id,
                'fecha_escolar' => $as->fecha_escolar,
                'hora_escolar' => $as->hora_escolar,
                'modo_registro' => $as->modo_registro,
                'rol' => $as->sujeto->tipo_sujeto,
                'identificador' => $as->sujeto->identificador_qr,
                'nombre_completo' => $as->sujeto->nombreMostrar(),
                'evento' => $as->evento?->nombre_evento,
                'alumno_relacionado' => $as->sujeto->tipo_sujeto === 'Tutor'
                    ? ($as->sujeto->tutor?->alumnos->map(static fn ($al): string => $al->persona->nombre_completo)->implode(', ') ?: 'Sin asignar')
                    : null,
            ]);

        return Inertia::render('Asistencia/Historial', [
            'registros' => $registros,
            'fechaFiltro' => $fecha,
            'busquedaActual' => $busqueda,
            'rolActual' => (! $puedeVerPersonal && $rol === 'Personal') ? 'Todos' : $rol,
            'estadisticas' => $estadisticas,
            'puedeVerPersonal' => $puedeVerPersonal,
        ]);
    }

    public function exportarCsv(Request $request): StreamedResponse
    {
        Gate::authorize('historial.exportar');

        [$fecha, $busqueda, $rol] = $this->extraerFiltros($request);
        $puedeVerPersonal = Gate::allows('personal.consultar');

        /** @var User|null $actor */
        $actor = $request->user();
        AuditoriaAcceso::registrar(
            actorUsuarioId: $actor?->id,
            accion: 'historial.exportado_csv',
            entidad: 'asistencias',
            referenciaInterna: "fecha:{$fecha}:rol:{$rol}",
        );

        $registros = $this->consultaFiltrada($fecha, $busqueda, $rol, $puedeVerPersonal)
            ->with([
                'sujeto.alumno.persona',
                'sujeto.tutor.persona',
                'sujeto.personal.persona',
                'evento',
            ])
            ->orderBy('hora_escolar')
            ->orderBy('id')
            ->get();

        $nombreArchivo = "asistencias_{$fecha}.csv";

        return response()->streamDownload(function () use ($registros): void {
            $salida = fopen('php://output', 'w');
            if ($salida === false) {
                return;
            }

            fwrite($salida, "\xEF\xBB\xBF");
            fputcsv($salida, ['Fecha', 'Hora', 'Rol', 'Identificador', 'Nombre Completo', 'Modo', 'Evento']);

            foreach ($registros as $as) {
                fputcsv($salida, [
                    $this->sanitizarCeldaCsv($as->fecha_escolar),
                    $this->sanitizarCeldaCsv($as->hora_escolar),
                    $this->sanitizarCeldaCsv($as->sujeto->tipo_sujeto),
                    $this->sanitizarCeldaCsv($as->sujeto->identificador_qr),
                    $this->sanitizarCeldaCsv($as->sujeto->nombreMostrar()),
                    $this->sanitizarCeldaCsv($as->modo_registro),
                    $this->sanitizarCeldaCsv($as->evento !== null ? $as->evento->nombre_evento : ''),
                ]);
            }

            fclose($salida);
        }, $nombreArchivo, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Cache-Control' => 'private, no-store, max-age=0',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /**
     * @return array{string, string, string}
     */
    private function extraerFiltros(Request $request): array
    {
        $fechaRaw = $request->query('fecha');
        $fecha = CarbonImmutable::now(RegistroAsistencias::ZONA_ESCOLAR)->toDateString();
        if (is_string($fechaRaw) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $fechaRaw)) {
            $parseada = CarbonImmutable::createFromFormat('!Y-m-d', $fechaRaw);
            if ($parseada !== null && $parseada->format('Y-m-d') === $fechaRaw) {
                $fecha = $fechaRaw;
            }
        }

        $busquedaRaw = $request->query('busqueda', '');
        $rolRaw = $request->query('rol', 'Todos');

        if (! is_string($busquedaRaw) || ! is_string($rolRaw)) {
            abort(422, 'Filtros no válidos.');
        }

        $rol = in_array($rolRaw, ['Todos', 'Alumno', 'Tutor', 'Personal'], true) ? $rolRaw : 'Todos';

        return [$fecha, trim($busquedaRaw), $rol];
    }

    /**
     * @return Builder<Asistencia>
     */
    private function consultaBaseAutorizada(string $fecha, bool $puedeVerPersonal): Builder
    {
        return Asistencia::query()
            ->where('asistencias.fecha_escolar', $fecha)
            ->whereHas('sujeto', static function (Builder $sq) use ($puedeVerPersonal): void {
                if (! $puedeVerPersonal) {
                    $sq->whereIn('tipo_sujeto', ['Alumno', 'Tutor']);
                }
            });
    }

    /**
     * @return Builder<Asistencia>
     */
    private function consultaFiltrada(string $fecha, string $busqueda, string $rol, bool $puedeVerPersonal): Builder
    {
        $query = $this->consultaBaseAutorizada($fecha, $puedeVerPersonal);

        if ($rol !== 'Todos') {
            if ($rol === 'Personal' && ! $puedeVerPersonal) {
                $query->whereRaw('1 = 0');
            } else {
                $query->whereHas('sujeto', static fn (Builder $sq) => $sq->where('tipo_sujeto', $rol));
            }
        }

        if ($busqueda !== '') {
            $query->whereHas('sujeto', static function (Builder $sq) use ($busqueda, $puedeVerPersonal): void {
                $sq->where('identificador_qr', 'LIKE', "%{$busqueda}%")
                    ->orWhereHas('alumno.persona', static fn (Builder $pq) => $pq->where('nombre_completo', 'LIKE', "%{$busqueda}%"))
                    ->orWhereHas('tutor.persona', static fn (Builder $pq) => $pq->where('nombre_completo', 'LIKE', "%{$busqueda}%"));

                if ($puedeVerPersonal) {
                    $sq->orWhereHas('personal.persona', static fn (Builder $pq) => $pq->where('nombre_completo', 'LIKE', "%{$busqueda}%"));
                }
            });
        }

        return $query;
    }

    private function sanitizarCeldaCsv(string $valor): string
    {
        $sinEspaciosInicio = ltrim($valor, ' ');
        if ($sinEspaciosInicio !== '' && in_array($sinEspaciosInicio[0], ['=', '+', '-', '@', "\t", "\r", "\n"], true)) {
            return "'".$valor;
        }

        return $valor;
    }
}
