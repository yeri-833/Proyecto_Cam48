<?php

namespace App\Http\Controllers;

use App\Models\Alumno;
use App\Models\Asistencia;
use App\Models\Tutor;
use App\Models\User;
use App\Services\PersonasService;
use App\Services\RegistroAsistencias;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class AlumnoController extends Controller
{
    public function __construct(private readonly PersonasService $personas) {}

    public function show(Request $request, string $matricula): JsonResponse
    {
        Gate::authorize('alumnos.consultar');

        /** @var User $user */
        $user = $request->user();
        $puedeVerExpedientes = $user->can('expedientes.consultar');

        $alumno = Alumno::query()
            ->with([
                'persona',
                'tutores' => static fn ($q) => $q
                    ->where('tutores.activo', true)
                    ->wherePivot('activo', true)
                    ->with('persona'),
            ])
            ->when($puedeVerExpedientes, static fn ($q) => $q->withCount('expedientes'))
            ->where('matricula', $matricula)
            ->firstOrFail();

        $fechaEscolarHoy = CarbonImmutable::now(RegistroAsistencias::ZONA_ESCOLAR)->toDateString();

        $asistenciaHoy = Asistencia::query()
            ->join('sujetos_asistencia', 'sujetos_asistencia.id', '=', 'asistencias.sujeto_id')
            ->where('asistencias.fecha_escolar', $fechaEscolarHoy)
            ->where('sujetos_asistencia.tipo_sujeto', 'Alumno')
            ->where('sujetos_asistencia.alumno_id', $alumno->id)
            ->orderByDesc('asistencias.instante_utc')
            ->value('asistencias.hora_escolar');

        return response()->json([
            'alumno' => [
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
                'asistio_hoy' => $asistenciaHoy !== null,
                'hora_asistencia_hoy' => $asistenciaHoy !== null ? (string) $asistenciaHoy : null,
                'expedientes_count' => $puedeVerExpedientes ? (int) ($alumno->expedientes_count ?? 0) : null,
                'tutores' => $alumno->tutores->map(static fn (Tutor $tutor): array => [
                    'id' => $tutor->id,
                    'nombre_completo' => $tutor->persona->nombre_completo,
                    'telefono' => $tutor->persona->telefono,
                    'parentesco' => (string) ($tutor->pivot->parentesco ?? $tutor->parentesco_predeterminado),
                    'es_tutor_principal' => (bool) ($tutor->pivot->es_tutor_principal ?? false),
                    'autorizado_recoger' => (bool) ($tutor->pivot->autorizado_recoger ?? true),
                ])->values()->all(),
            ],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        Gate::authorize('alumnos.crear');

        $validated = $request->validate([
            'matricula' => ['required', 'string', 'max:32', Rule::unique('alumnos', 'matricula')],
            'nombre' => ['required', 'string', 'max:120'],
            'apellido' => ['required', 'string', 'max:120'],
            'sexo' => ['nullable', 'string', Rule::in(['M', 'F'])],
            'curp' => ['nullable', 'string', 'max:18', Rule::unique('personas', 'curp')],
            'fecha_nacimiento' => ['nullable', 'date'],
            'edad' => ['nullable', 'integer', 'min:0', 'max:99'],
            'nivel_educativo' => ['nullable', 'string', 'max:60'],
            'grado' => ['nullable', 'string', 'max:20'],
            'grupo' => ['nullable', 'string', 'max:15'],
            'discapacidad' => ['nullable', 'string', 'max:150'],
            'comentarios' => ['nullable', 'string', 'max:1000'],
            'foto_perfil' => ['nullable', 'image', 'mimes:jpeg,png,jpg,webp', 'max:2048'],
        ], [
            'matricula.required' => 'La matrícula es obligatoria.',
            'matricula.unique' => 'Esa matrícula ya se encuentra registrada.',
            'curp.unique' => 'Esa CURP ya está asociada a otra persona.',
        ]);

        /** @var User|null $actor */
        $actor = $request->user();

        $resultado = $this->personas->crearAlumno(
            datos: $validated,
            foto: $request->file('foto_perfil'),
            actor: $actor,
        );

        $mensaje = $resultado['conciliacion'] !== null
            ? 'Alumno registrado. Se marcó una posible coincidencia en conciliación pendiente para revisión.'
            : 'Alumno registrado correctamente.';

        return redirect()->back()->with('success', $mensaje);
    }

    public function update(Request $request, string $matricula): RedirectResponse
    {
        Gate::authorize('alumnos.actualizar');

        $alumno = Alumno::query()
            ->with(['persona', 'sujetoAsistencia'])
            ->where('matricula', $matricula)
            ->firstOrFail();

        $validated = $request->validate([
            'nombre' => ['required', 'string', 'max:120'],
            'apellido' => ['required', 'string', 'max:120'],
            'sexo' => ['nullable', 'string', Rule::in(['M', 'F'])],
            'curp' => ['nullable', 'string', 'max:18', Rule::unique('personas', 'curp')->ignore($alumno->persona_id)],
            'fecha_nacimiento' => ['nullable', 'date'],
            'edad' => ['nullable', 'integer', 'min:0', 'max:99'],
            'nivel_educativo' => ['nullable', 'string', 'max:60'],
            'grado' => ['nullable', 'string', 'max:20'],
            'grupo' => ['nullable', 'string', 'max:15'],
            'discapacidad' => ['nullable', 'string', 'max:150'],
            'comentarios' => ['nullable', 'string', 'max:1000'],
            'activo' => ['nullable', 'boolean'],
            'borrar_curp' => ['nullable', 'boolean'],
            'borrar_fecha_nacimiento' => ['nullable', 'boolean'],
            'borrar_edad' => ['nullable', 'boolean'],
            'borrar_discapacidad' => ['nullable', 'boolean'],
            'borrar_comentarios' => ['nullable', 'boolean'],
            'foto_perfil' => ['nullable', 'image', 'mimes:jpeg,png,jpg,webp', 'max:2048'],
        ]);

        /** @var User|null $actor */
        $actor = $request->user();

        $this->personas->actualizarAlumno(
            alumno: $alumno,
            datos: $validated,
            foto: $request->file('foto_perfil'),
            actor: $actor,
        );

        return redirect()->back()->with('success', 'Expediente del alumno actualizado correctamente.');
    }
}
