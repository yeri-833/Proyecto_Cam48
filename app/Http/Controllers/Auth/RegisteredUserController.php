<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\AuditoriaAcceso;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Inertia\Inertia;
use Inertia\Response;

class RegisteredUserController extends Controller
{
    public function create(): Response
    {
        Gate::authorize('gestionar-usuarios');

        $cuentas = User::query()
            ->orderByDesc('id')
            ->limit(100)
            ->get(['id', 'nombre_completo', 'correo', 'tipo_usuario', 'fecha_registro'])
            ->map(static fn (User $u): array => [
                'id' => $u->id,
                'name' => $u->name,
                'email' => $u->email,
                'role' => $u->canonicalRole() ?? $u->role,
                'created_at' => $u->fecha_registro?->format('d/m/Y H:i'),
            ])
            ->values();

        return Inertia::render('Auth/Register', [
            'cuentas' => $cuentas,
            'rolesPermitidos' => User::ROLES_AUTORIZADOS,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        Gate::authorize('gestionar-usuarios');

        $datos = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'lowercase', 'email', 'max:255', 'unique:usuarios,correo'],
            'password' => ['required', 'string', 'max:72', 'confirmed', Password::defaults()],
            'tipo_usuario' => ['required', 'string', Rule::in(User::ROLES_AUTORIZADOS)],
        ], [
            'tipo_usuario.in' => 'El perfil seleccionado no pertenece a los tres perfiles autorizados.',
        ]);

        // Asignación explícita de campos privilegiados (fuera de $fillable)
        $nuevo = new User;
        $nuevo->nombre_completo = trim((string) $datos['name']);
        $nuevo->correo = strtolower(trim((string) $datos['email']));
        $nuevo->password = Hash::make((string) $datos['password']);
        $nuevo->tipo_usuario = (string) $datos['tipo_usuario'];
        $nuevo->email_verified_at = now();
        $nuevo->save();

        /** @var User|null $actor */
        $actor = $request->user();
        AuditoriaAcceso::registrar(
            $actor?->id,
            'usuario.creado',
            'usuarios',
            'usuario:'.$nuevo->id.':'.$nuevo->tipo_usuario,
            'permitido'
        );

        return redirect()->route('register')->with(
            'success',
            "Cuenta creada para {$nuevo->name} con perfil {$nuevo->tipo_usuario}."
        );
    }
}
