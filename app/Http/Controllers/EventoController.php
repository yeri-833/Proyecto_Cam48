<?php

namespace App\Http\Controllers;

use App\Models\Alumno;
use App\Models\Evento;
use App\Models\EventoConvocatoria;
use App\Models\Tutor;
use App\Models\User;
use App\Services\AuditoriaAcceso;
use App\Services\RegistroAsistencias;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class EventoController extends Controller
{
    public function index(): Response
    {
        Gate::authorize('eventos.consultar');

        $eventos = Evento::query()
            ->withCount([
                'convocatorias as convocados_count',
                'convocatorias as asistentes_count' => static fn ($q) => $q->where('asistio', true),
            ])
            ->orderByDesc('fecha_hora')
            ->get()
            ->map(static function (Evento $evento): array {
                $fechaLocal = $evento->fecha_hora->copy()->setTimezone(RegistroAsistencias::ZONA_ESCOLAR);

                return [
                    'id' => $evento->id,
                    'nombre_evento' => $evento->nombre_evento,
                    'descripcion' => $evento->descripcion,
                    'fecha_hora' => $fechaLocal->format('Y-m-d\TH:i'),
                    'fecha_legible' => $fechaLocal->format('d/m/Y h:i A'),
                    'ubicacion' => $evento->ubicacion,
                    'estado' => $evento->estado,
                    'es_proximo' => $evento->estado === 'programado' && $evento->fecha_hora->isFuture(),
                    'convocados_count' => (int) $evento->convocados_count,
                    'asistentes_count' => (int) $evento->asistentes_count,
                ];
            })
            ->values()
            ->all();

        $niveles = Alumno::query()
            ->where('activo', true)
            ->whereNotNull('nivel_educativo')
            ->distinct()
            ->orderBy('nivel_educativo')
            ->pluck('nivel_educativo')
            ->values()
            ->all();

        $tutores = Tutor::query()
            ->where('activo', true)
            ->with('persona')
            ->get()
            ->map(static fn (Tutor $t): array => [
                'id' => $t->id,
                'nombre_completo' => $t->persona->nombre_completo,
            ])
            ->sortBy('nombre_completo')
            ->values()
            ->all();

        return Inertia::render('Agenda/Index', [
            'eventos' => $eventos,
            'niveles' => $niveles,
            'tutores' => $tutores,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        Gate::authorize('eventos.crear');

        $validated = $request->validate([
            'nombre_evento' => ['required', 'string', 'max:255'],
            'descripcion' => ['nullable', 'string', 'max:1500'],
            'fecha_hora' => ['required', 'date'],
            'ubicacion' => ['nullable', 'string', 'max:255'],
        ]);

        /** @var User|null $actor */
        $actor = $request->user();

        $fechaUtc = CarbonImmutable::parse((string) $validated['fecha_hora'], RegistroAsistencias::ZONA_ESCOLAR)->utc();

        $evento = Evento::query()->create([
            'nombre_evento' => trim($validated['nombre_evento']),
            'descripcion' => isset($validated['descripcion']) && trim($validated['descripcion']) !== '' ? trim($validated['descripcion']) : null,
            'fecha_hora' => $fechaUtc,
            'ubicacion' => isset($validated['ubicacion']) && trim($validated['ubicacion']) !== '' ? trim($validated['ubicacion']) : null,
            'estado' => 'programado',
            'creado_por_usuario_id' => $actor?->id,
        ]);

        AuditoriaAcceso::registrar(
            actorUsuarioId: $actor?->id,
            accion: 'evento.creado',
            entidad: 'eventos',
            referenciaInterna: "evento:{$evento->id}",
        );

        return redirect()->back()->with('success', 'Evento registrado en la agenda institucional.');
    }

    public function update(Request $request, Evento $evento): RedirectResponse
    {
        Gate::authorize('eventos.actualizar');

        $validated = $request->validate([
            'nombre_evento' => ['required', 'string', 'max:255'],
            'descripcion' => ['nullable', 'string', 'max:1500'],
            'fecha_hora' => ['required', 'date'],
            'ubicacion' => ['nullable', 'string', 'max:255'],
            'estado' => ['nullable', 'string', Rule::in(['programado', 'realizado', 'cancelado'])],
        ]);

        /** @var User|null $actor */
        $actor = $request->user();

        $fechaUtc = CarbonImmutable::parse((string) $validated['fecha_hora'], RegistroAsistencias::ZONA_ESCOLAR)->utc();

        $evento->update([
            'nombre_evento' => trim($validated['nombre_evento']),
            'descripcion' => isset($validated['descripcion']) && trim($validated['descripcion']) !== '' ? trim($validated['descripcion']) : null,
            'fecha_hora' => $fechaUtc,
            'ubicacion' => isset($validated['ubicacion']) && trim($validated['ubicacion']) !== '' ? trim($validated['ubicacion']) : null,
            'estado' => $validated['estado'] ?? $evento->estado,
        ]);

        AuditoriaAcceso::registrar(
            actorUsuarioId: $actor?->id,
            accion: 'evento.actualizado',
            entidad: 'eventos',
            referenciaInterna: "evento:{$evento->id}",
        );

        return redirect()->back()->with('success', 'Evento actualizado correctamente.');
    }

    public function convocatorias(Evento $evento): JsonResponse
    {
        Gate::authorize('convocatorias.consultar');

        $items = EventoConvocatoria::query()
            ->where('evento_id', $evento->id)
            ->with(['tutor.persona', 'alumno.persona'])
            ->get()
            ->map(static fn (EventoConvocatoria $c): array => [
                'id' => $c->id,
                'tutor_id' => $c->tutor_id,
                'tutor_nombre' => $c->tutor->persona->nombre_completo,
                'tutor_telefono' => $c->tutor->persona->telefono,
                'alumno_matricula' => $c->alumno?->matricula,
                'alumno_nombre' => $c->alumno?->persona->nombre_completo,
                'notificado' => $c->notificado,
                'asistio' => $c->asistio,
                'asistio_en' => $c->asistio_en?->toIso8601String(),
            ])
            ->sortBy('tutor_nombre')
            ->values()
            ->all();

        return response()->json([
            'evento' => [
                'id' => $evento->id,
                'nombre_evento' => $evento->nombre_evento,
                'fecha_hora' => $evento->fecha_hora->toIso8601String(),
                'ubicacion' => $evento->ubicacion,
            ],
            'convocatorias' => $items,
        ]);
    }

    public function convocar(Request $request, Evento $evento): RedirectResponse
    {
        Gate::authorize('convocatorias.gestionar');

        $validated = $request->validate([
            'alcance' => ['required', 'string', Rule::in(['todos', 'nivel', 'seleccion'])],
            'nivel_educativo' => ['nullable', 'string', 'max:60'],
            'grado' => ['nullable', 'string', 'max:20'],
            'grupo' => ['nullable', 'string', 'max:15'],
            'tutores_ids' => ['nullable', 'array'],
            'tutores_ids.*' => ['integer', 'exists:tutores,id'],
        ]);

        /** @var array<int, int|null> $mapaTutorAlumno */
        $mapaTutorAlumno = [];

        if ($validated['alcance'] === 'todos') {
            $tutores = Tutor::query()
                ->where('activo', true)
                ->with(['alumnos' => static fn ($q) => $q->wherePivot('activo', true)])
                ->get();

            foreach ($tutores as $tutor) {
                $mapaTutorAlumno[$tutor->id] = $tutor->alumnos->first()?->id;
            }
        } elseif ($validated['alcance'] === 'nivel') {
            $alumnos = Alumno::query()
                ->where('activo', true)
                ->when(! empty($validated['nivel_educativo']), static fn ($q) => $q->where('nivel_educativo', $validated['nivel_educativo']))
                ->when(! empty($validated['grado']), static fn ($q) => $q->where('grado', $validated['grado']))
                ->when(! empty($validated['grupo']), static fn ($q) => $q->where('grupo', mb_strtoupper((string) $validated['grupo'])))
                ->with(['tutores' => static fn ($q) => $q->wherePivot('activo', true)])
                ->get();

            foreach ($alumnos as $alumno) {
                foreach ($alumno->tutores as $tutor) {
                    if ($tutor->activo && ! array_key_exists($tutor->id, $mapaTutorAlumno)) {
                        $mapaTutorAlumno[$tutor->id] = $alumno->id;
                    }
                }
            }
        } else {
            $ids = $validated['tutores_ids'] ?? [];
            $tutores = Tutor::query()
                ->whereIn('id', $ids)
                ->where('activo', true)
                ->with(['alumnos' => static fn ($q) => $q->wherePivot('activo', true)])
                ->get();

            foreach ($tutores as $tutor) {
                $mapaTutorAlumno[$tutor->id] = $tutor->alumnos->first()?->id;
            }
        }

        $creadas = 0;
        DB::transaction(function () use ($evento, $mapaTutorAlumno, &$creadas): void {
            $ahora = now();
            foreach ($mapaTutorAlumno as $tutorId => $alumnoId) {
                $creadas += DB::table('evento_convocatorias')->insertOrIgnore([
                    'evento_id' => $evento->id,
                    'tutor_id' => $tutorId,
                    'alumno_id' => $alumnoId,
                    'notificado' => false,
                    'asistio' => false,
                    'created_at' => $ahora,
                    'updated_at' => $ahora,
                ]);
            }
        });

        /** @var User|null $actor */
        $actor = $request->user();
        AuditoriaAcceso::registrar(
            actorUsuarioId: $actor?->id,
            accion: 'evento.convocatoria_generada',
            entidad: 'evento_convocatorias',
            referenciaInterna: "evento:{$evento->id}:nuevas:{$creadas}",
        );

        return redirect()->back()->with('success', "Convocatoria actualizada: {$creadas} tutor(es) añadido(s) al evento.");
    }
}
