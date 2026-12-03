<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Middleware\EnsureAuthorizedProfile;
use App\Http\Requests\Auth\LoginRequest;
use App\Models\User;
use App\Services\AuditoriaAcceso;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;
use Inertia\Response;

class AuthenticatedSessionController extends Controller
{
    public function create(): Response
    {
        return Inertia::render('Auth/Login', [
            'canResetPassword' => Route::has('password.request'),
            'status' => session('status'),
        ]);
    }

    public function store(LoginRequest $request): RedirectResponse
    {
        $request->authenticate();
        $request->session()->regenerate();

        /** @var User|null $user */
        $user = Auth::user();

        if ($user === null || $user->canonicalRole() === null) {
            $actorId = $user?->id;
            $rolRechazado = $user !== null ? $user->role : 'desconocido';

            // Revocar la sesión ANTES de auditar o abortar para impedir sesiones activas ante fallos de escritura
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            AuditoriaAcceso::registrar(
                $actorId,
                'sesion.rechazada_rol',
                'usuarios',
                'rol:'.$rolRechazado,
                'denegado'
            );

            abort(403, 'El rol de esta cuenta no está autorizado en FamilyLock v1.4.9.');
        }

        AuditoriaAcceso::registrar(
            $user->id,
            'sesion.iniciada',
            'usuarios',
            'usuario:'.$user->id.':'.$user->canonicalRole(),
            'permitido'
        );

        return redirect()
            ->to(EnsureAuthorizedProfile::rutaInicioPara($user))
            ->with('success', 'Sesión iniciada como '.$user->name.'.');
    }

    public function destroy(Request $request): RedirectResponse
    {
        /** @var User|null $user */
        $user = Auth::user();
        if ($user !== null) {
            AuditoriaAcceso::registrar(
                $user->id,
                'sesion.cerrada',
                'usuarios',
                'usuario:'.$user->id,
                'permitido'
            );
        }

        Auth::guard('web')->logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();
        Inertia::clearHistory();

        return redirect()
            ->route('login')
            ->with('success', 'Sesión cerrada correctamente.');
    }
}
