<?php

namespace App\Http\Controllers;

use App\Models\Alumno;
use App\Models\Tutor;
use App\Models\TutorContactoSecundario;
use App\Models\User;
use App\Services\PersonasService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class TutorController extends Controller
{
    public function __construct(private readonly PersonasService $personas) {}

    public function index(Request $request): Response
    {
        Gate::authorize('tutores.consultar');

        $busqueda = trim((string) $request->query('busqueda', ''));

        $tutores = Tutor::query()
            ->where('activo', true)
            ->with([
                'persona',
                'contactosSecundarios',
                'alumnos' => static fn ($q) => $q->wherePivot('activo', true)->with('persona'),
            ])
            ->when($busqueda !== '', static function ($query) use ($busqueda): void {
                $query->where(function ($sub) use ($busqueda): void {
                    $sub->whereHas('persona', static function ($pq) use ($busqueda): void {
                        $pq->where('nombre_completo', 'LIKE', "%{$busqueda}%")
                            ->orWhere('telefono', 'LIKE', "%{$busqueda}%")
                            ->orWhere('correo', 'LIKE', "%{$busqueda}%");
                    })->orWhereHas('alumnos', static function ($aq) use ($busqueda): void {
                        $aq->where('matricula', 'LIKE', "%{$busqueda}%")
                            ->orWhereHas('persona', static function ($apq) use ($busqueda): void {
                                $apq->where('nombre_completo', 'LIKE', "%{$busqueda}%");
                            });
                    });
                });
            })
            ->orderByDesc('id')
            ->paginate(15)
            ->withQueryString()
            ->through(static fn (Tutor $tutor): array => [
                'id' => $tutor->id,
                'nombre_completo' => $tutor->persona->nombre_completo,
                'telefono' => $tutor->persona->telefono,
                'correo' => $tutor->persona->correo,
                'parentesco' => $tutor->parentesco_predeterminado,
                'telegram_chat_id' => $tutor->telegram_chat_id,
                'whatsapp_telefono' => $tutor->whatsapp_telefono,
                'foto_url' => $tutor->persona->foto_perfil !== null ? route('fotos.tutor', $tutor->id) : null,
                'alumnos' => $tutor->alumnos->map(static fn (Alumno $alumno): array => [
                    'id' => $alumno->id,
                    'matricula' => $alumno->matricula,
                    'nombre_completo' => $alumno->persona->nombre_completo,
                    'parentesco' => (string) ($alumno->pivot->parentesco ?? $tutor->parentesco_predeterminado),
                    'es_tutor_principal' => (bool) ($alumno->pivot->es_tutor_principal ?? false),
                    'autorizado_recoger' => (bool) ($alumno->pivot->autorizado_recoger ?? true),
                ])->values()->all(),
                'contactos_secundarios' => $tutor->contactosSecundarios->map(static fn (TutorContactoSecundario $c): array => [
                    'id' => $c->id,
                    'nombre' => $c->nombre,
                    'parentesco' => $c->parentesco,
                    'telefono' => $c->telefono,
                    'autorizado_recoger' => $c->autorizado_recoger,
                ])->values()->all(),
            ]);

        $alumnosDisponibles = Alumno::query()
            ->where('activo', true)
            ->with('persona')
            ->orderBy('matricula')
            ->get()
            ->map(static fn (Alumno $alumno): array => [
                'matricula' => $alumno->matricula,
                'nombre_completo' => $alumno->persona->nombre_completo,
            ])
            ->values()
            ->all();

        return Inertia::render('Tutores/Index', [
            'tutores' => $tutores,
            'alumnos' => $alumnosDisponibles,
            'filtros' => ['busqueda' => $busqueda],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        Gate::authorize('tutores.crear');

        $validated = $request->validate([
            'nombre_completo' => ['required', 'string', 'max:255'],
            'telefono' => ['required', 'string', 'max:30'],
            'correo' => ['nullable', 'email', 'max:191'],
            'parentesco' => ['nullable', 'string', 'max:60'],
            'telegram_chat_id' => ['nullable', 'string', 'max:100'],
            'whatsapp_telefono' => ['nullable', 'string', 'max:30'],
            'matricula_alumno' => ['nullable', 'string', 'exists:alumnos,matricula'],
            'es_tutor_principal' => ['nullable', 'boolean'],
            'contacto_secundario_nombre' => ['nullable', 'string', 'max:150'],
            'contacto_secundario_parentesco' => ['nullable', 'string', 'max:60'],
            'contacto_secundario_telefono' => ['nullable', 'string', 'max:30'],
            'contacto_secundario_autorizado' => ['nullable', 'boolean'],
            'foto_perfil' => ['nullable', 'image', 'mimes:jpeg,png,jpg,webp', 'max:2048'],
        ]);

        /** @var User|null $actor */
        $actor = $request->user();

        $resultado = $this->personas->crearTutor(
            datos: $validated,
            foto: $request->file('foto_perfil'),
            actor: $actor,
        );

        $mensaje = $resultado['conciliacion'] !== null
            ? 'Tutor registrado. Se marcó una posible coincidencia en conciliación pendiente para revisión.'
            : 'Tutor registrado correctamente.';

        return redirect()->back()->with('success', $mensaje);
    }

    public function update(Request $request, Tutor $tutor): RedirectResponse
    {
        Gate::authorize('tutores.actualizar');

        $validated = $request->validate([
            'nombre_completo' => ['required', 'string', 'max:255'],
            'telefono' => ['required', 'string', 'max:30'],
            'correo' => ['nullable', 'email', 'max:191'],
            'parentesco' => ['nullable', 'string', 'max:60'],
            'telegram_chat_id' => ['nullable', 'string', 'max:100'],
            'whatsapp_telefono' => ['nullable', 'string', 'max:30'],
            'foto_perfil' => ['nullable', 'image', 'mimes:jpeg,png,jpg,webp', 'max:2048'],
        ]);

        /** @var User|null $actor */
        $actor = $request->user();

        $this->personas->actualizarTutor(
            tutor: $tutor->load('persona'),
            datos: $validated,
            foto: $request->file('foto_perfil'),
            actor: $actor,
        );

        return redirect()->back()->with('success', 'Datos del tutor actualizados correctamente.');
    }

    public function vincularAlumno(Request $request, Tutor $tutor): RedirectResponse
    {
        Gate::authorize('tutores.actualizar');

        $validated = $request->validate([
            'matricula_alumno' => ['required', 'string', 'exists:alumnos,matricula'],
            'parentesco' => ['nullable', 'string', 'max:60'],
            'es_tutor_principal' => ['nullable', 'boolean'],
            'autorizado_recoger' => ['nullable', 'boolean'],
            'motivo' => ['nullable', 'string', 'max:255'],
        ]);

        $alumno = Alumno::query()->where('matricula', $validated['matricula_alumno'])->firstOrFail();

        /** @var User|null $actor */
        $actor = $request->user();

        $this->personas->vincularTutorAlumno(
            alumno: $alumno,
            tutor: $tutor,
            parentesco: ! empty($validated['parentesco']) ? $validated['parentesco'] : $tutor->parentesco_predeterminado,
            esPrincipal: (bool) ($validated['es_tutor_principal'] ?? false),
            autorizadoRecoger: (bool) ($validated['autorizado_recoger'] ?? true),
            actor: $actor,
            motivo: $validated['motivo'] ?? 'Vinculación familiar',
        );

        return redirect()->back()->with('success', 'Vínculo familiar guardado y registrado en historial.');
    }

    public function desvincularAlumno(Request $request, Tutor $tutor, string $matricula): RedirectResponse
    {
        Gate::authorize('tutores.actualizar');

        $alumno = Alumno::query()->where('matricula', $matricula)->firstOrFail();

        /** @var User|null $actor */
        $actor = $request->user();

        $this->personas->desvincularTutorAlumno(
            alumno: $alumno,
            tutor: $tutor,
            actor: $actor,
            motivo: 'Desvinculación desde directorio de tutores',
        );

        return redirect()->back()->with('success', 'Vínculo desactivado y asentado en el historial.');
    }

    public function agregarContactoSecundario(Request $request, Tutor $tutor): RedirectResponse
    {
        Gate::authorize('tutores.actualizar');

        $validated = $request->validate([
            'nombre' => ['required', 'string', 'max:150'],
            'parentesco' => ['nullable', 'string', 'max:60'],
            'telefono' => ['required', 'string', 'max:30'],
            'autorizado_recoger' => ['nullable', 'boolean'],
        ]);

        TutorContactoSecundario::query()->create([
            'tutor_id' => $tutor->id,
            'nombre' => mb_strtoupper(trim($validated['nombre'])),
            'parentesco' => ! empty($validated['parentesco']) ? trim($validated['parentesco']) : 'Contacto alterno',
            'telefono' => trim($validated['telefono']),
            'autorizado_recoger' => (bool) ($validated['autorizado_recoger'] ?? false),
        ]);

        return redirect()->back()->with('success', 'Contacto secundario registrado correctamente.');
    }
}
