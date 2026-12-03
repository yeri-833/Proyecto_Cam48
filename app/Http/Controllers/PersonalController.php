<?php

namespace App\Http\Controllers;

use App\Models\Personal;
use App\Models\User;
use App\Services\PersonasService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class PersonalController extends Controller
{
    public function __construct(private readonly PersonasService $personas) {}

    public function index(Request $request): Response
    {
        Gate::authorize('personal.consultar');

        $busqueda = trim((string) $request->query('busqueda', ''));

        $personal = Personal::query()
            ->where('activo', true)
            ->with('persona')
            ->when($busqueda !== '', static function ($query) use ($busqueda): void {
                $query->where(function ($sub) use ($busqueda): void {
                    $sub->where('identificador_institucional', 'LIKE', "%{$busqueda}%")
                        ->orWhere('funcion', 'LIKE', "%{$busqueda}%")
                        ->orWhere('categoria', 'LIKE', "%{$busqueda}%")
                        ->orWhereHas('persona', static function ($pq) use ($busqueda): void {
                            $pq->where('nombre_completo', 'LIKE', "%{$busqueda}%")
                                ->orWhere('correo', 'LIKE', "%{$busqueda}%");
                        });
                });
            })
            ->orderBy('identificador_institucional')
            ->paginate(15)
            ->withQueryString()
            ->through(static fn (Personal $item): array => [
                'id' => $item->id,
                'identificador_institucional' => $item->identificador_institucional,
                'nombre_completo' => $item->persona->nombre_completo,
                'correo' => $item->persona->correo,
                'telefono' => $item->persona->telefono,
                'rfc' => $item->rfc,
                'categoria' => $item->categoria,
                'funcion' => $item->funcion,
                'plaza' => $item->plaza,
                'grado_grupo' => $item->grado_grupo,
                'telegram_chat_id' => $item->telegram_chat_id,
                'foto_url' => $item->persona->foto_perfil !== null ? route('fotos.personal', $item->id) : null,
            ]);

        return Inertia::render('Personal/Index', [
            'personal' => $personal,
            'filtros' => ['busqueda' => $busqueda],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        Gate::authorize('personal.crear');

        $validated = $request->validate([
            'identificador_institucional' => ['required', 'string', 'max:32', Rule::unique('personal', 'identificador_institucional')],
            'nombre_completo' => ['required', 'string', 'max:255'],
            'correo' => ['nullable', 'email', 'max:191'],
            'telefono' => ['nullable', 'string', 'max:30'],
            'rfc' => ['nullable', 'string', 'max:50'],
            'categoria' => ['nullable', 'string', 'max:100'],
            'funcion' => ['nullable', 'string', 'max:150'],
            'plaza' => ['nullable', 'string', 'max:100'],
            'grado_grupo' => ['nullable', 'string', 'max:50'],
            'telegram_chat_id' => ['nullable', 'string', 'max:100'],
            'foto_perfil' => ['nullable', 'image', 'mimes:jpeg,png,jpg,webp', 'max:2048'],
        ], [
            'identificador_institucional.unique' => 'Ese identificador institucional ya está registrado.',
        ]);

        /** @var User|null $actor */
        $actor = $request->user();

        $this->personas->crearPersonal(
            datos: $validated,
            foto: $request->file('foto_perfil'),
            actor: $actor,
        );

        return redirect()->back()->with('success', 'Personal registrado correctamente.');
    }

    public function update(Request $request, Personal $personal): RedirectResponse
    {
        Gate::authorize('personal.actualizar');

        $validated = $request->validate([
            'nombre_completo' => ['required', 'string', 'max:255'],
            'correo' => ['nullable', 'email', 'max:191'],
            'telefono' => ['nullable', 'string', 'max:30'],
            'rfc' => ['nullable', 'string', 'max:50'],
            'categoria' => ['nullable', 'string', 'max:100'],
            'funcion' => ['nullable', 'string', 'max:150'],
            'plaza' => ['nullable', 'string', 'max:100'],
            'grado_grupo' => ['nullable', 'string', 'max:50'],
            'telegram_chat_id' => ['nullable', 'string', 'max:100'],
            'foto_perfil' => ['nullable', 'image', 'mimes:jpeg,png,jpg,webp', 'max:2048'],
        ]);

        /** @var User|null $actor */
        $actor = $request->user();

        $this->personas->actualizarPersonal(
            personal: $personal->load(['persona', 'sujetoAsistencia']),
            datos: $validated,
            foto: $request->file('foto_perfil'),
            actor: $actor,
        );

        return redirect()->back()->with('success', 'Datos del personal actualizados correctamente.');
    }

    public function destroy(Request $request, Personal $personal): RedirectResponse
    {
        Gate::authorize('personal.eliminar');

        /** @var User|null $actor */
        $actor = $request->user();

        $this->personas->desactivarPersonal($personal->load('sujetoAsistencia'), $actor);

        return redirect()->back()->with('success', 'Personal dado de baja lógica correctamente.');
    }
}
