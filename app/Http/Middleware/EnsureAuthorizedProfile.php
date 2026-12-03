<?php

namespace App\Http\Middleware;

use App\Models\User;
use App\Services\AuditoriaAcceso;
use App\Services\KioscoLockService;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class EnsureAuthorizedProfile
{
    public const RUTAS_KIOSCO = [
        'kiosco.index',
        'kiosco.procesar-qr',
        'kiosco.bloquear',
        'kiosco.desbloquear',
    ];

    public function __construct(private readonly KioscoLockService $kioscoLock) {}

    public static function rutaInicioPara(User $user): string
    {
        abort_unless($user->canonicalRole() !== null, 403);

        if ($user->isOperador()) {
            return route('kiosco.index');
        }

        return route('dashboard');
    }

    public function handle(Request $request, Closure $next): Response
    {
        /** @var User|null $user */
        $user = $request->user();

        if ($user === null) {
            return $next($request);
        }

        // 1. Verificar bloqueo ECC de modo Kiosco antes de cualquier ruta (incluyendo logout y navegación atrás)
        if ($this->kioscoLock->estaBloqueado($request, $user) && ! $request->routeIs(...self::RUTAS_KIOSCO)) {
            if ($request->expectsJson() && ! $request->header('X-Inertia')) {
                return response()->json([
                    'message' => 'Terminal bloqueada en modo kiosco. Desbloquee con contraseña autorizada.',
                    'kiosco_bloqueado' => true,
                ], 423);
            }

            if (! in_array($request->method(), ['GET', 'HEAD'], true) && ! $request->header('X-Inertia')) {
                return response()->json([
                    'message' => 'Acción bloqueada mientras el modo kiosco está activo.',
                    'kiosco_bloqueado' => true,
                ], 423);
            }

            return redirect()
                ->route('kiosco.index', [], 303)
                ->with('error', 'El modo kiosco está bloqueado. Ingresa la contraseña autorizada para salir.')
                ->header('Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0');
        }

        if (! $request->routeIs('logout')) {
            if ($user->canonicalRole() === null) {
                $actorId = $user->id;
                $rolRechazado = $user->role;

                Auth::guard('web')->logout();
                if ($request->hasSession()) {
                    $request->session()->invalidate();
                    $request->session()->regenerateToken();
                }

                AuditoriaAcceso::registrar(
                    $actorId,
                    'sesion.revocada_rol',
                    'usuarios',
                    'rol:'.$rolRechazado,
                    'denegado'
                );

                abort(403, 'El perfil de esta cuenta ya no está autorizado.');
            }

            if ($user->isOperador()) {
                abort_unless(
                    $request->routeIs(...self::RUTAS_KIOSCO) || $request->routeIs('login') || $request->path() === '/',
                    403
                );
            }
        }

        return $next($request);
    }
}
