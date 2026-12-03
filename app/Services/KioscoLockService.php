<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;
use RuntimeException;
use Symfony\Component\HttpFoundation\Cookie as SymfonyCookie;

class KioscoLockService
{
    public const COOKIE_NAME = 'familylock_kiosco_lock';

    public const SESSION_KEY = 'kiosco_bloqueado';

    public function estaBloqueado(Request $request, User $user): bool
    {
        if ($request->hasSession() && $request->session()->get(self::SESSION_KEY) === true) {
            return true;
        }

        $cookieVal = $request->cookie(self::COOKIE_NAME);
        if (is_string($cookieVal) && $this->validarTokenCookie($cookieVal, $user->id)) {
            if ($request->hasSession()) {
                $request->session()->put(self::SESSION_KEY, true);
            }

            return true;
        }

        return false;
    }

    public function activarBloqueo(Request $request, User $user): SymfonyCookie
    {
        if ($request->hasSession()) {
            $request->session()->put(self::SESSION_KEY, true);
            $request->session()->put('kiosco_bloqueado_en', now()->toIso8601String());
        }

        // Revocar remember_token impide evadir el bloqueo al reiniciar el navegador
        $user->forceFill(['remember_token' => null])->save();

        AuditoriaAcceso::registrar(
            actorUsuarioId: $user->id,
            accion: 'kiosco.bloqueado',
            entidad: 'kiosco',
            referenciaInterna: 'usuario:'.$user->id,
        );

        return Cookie::make(
            name: self::COOKIE_NAME,
            value: $this->firmarTokenCookie($user->id),
            minutes: 60 * 12,
            path: '/',
            domain: null,
            secure: $request->isSecure(),
            httpOnly: true,
            raw: false,
            sameSite: 'lax',
        );
    }

    public function levantarBloqueo(Request $request, User $user, ?int $autorizadoPorId = null): SymfonyCookie
    {
        if ($request->hasSession()) {
            $request->session()->forget([self::SESSION_KEY, 'kiosco_bloqueado_en']);
        }

        AuditoriaAcceso::registrar(
            actorUsuarioId: $autorizadoPorId ?? $user->id,
            accion: 'kiosco.desbloqueado',
            entidad: 'kiosco',
            referenciaInterna: 'usuario:'.$user->id,
        );

        return Cookie::forget(self::COOKIE_NAME, '/');
    }

    private function firmarTokenCookie(int $userId): string
    {
        $clave = (string) config('app.key');
        if ($clave === '') {
            throw new RuntimeException('APP_KEY no configurada para firmar el bloqueo de kiosco.');
        }

        $hmac = hash_hmac('sha256', 'kiosco-lock:'.$userId, $clave);

        return $userId.'|'.$hmac;
    }

    private function validarTokenCookie(string $valor, int $userId): bool
    {
        $esperado = $this->firmarTokenCookie($userId);

        return hash_equals($esperado, $valor);
    }
}
