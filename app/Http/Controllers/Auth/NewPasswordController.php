<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\AuditoriaAcceso;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password as PasswordRule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class NewPasswordController extends Controller
{
    public function create(Request $request): Response
    {
        return Inertia::render('Auth/ResetPassword', [
            'email' => (string) $request->query('email', ''),
            'token' => (string) $request->route('token'),
        ]);
    }

    /**
     * @throws ValidationException
     */
    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'token' => ['required', 'string'],
            'email' => ['required', 'string', 'email', 'max:255'],
            'password' => ['required', 'string', 'max:72', 'confirmed', PasswordRule::defaults()],
        ]);

        $correo = strtolower(trim((string) $validated['email']));

        $status = Password::reset(
            [
                'correo' => $correo,
                'password' => (string) $validated['password'],
                'token' => (string) $validated['token'],
            ],
            function (User $user, string $password): void {
                $user->password = Hash::make($password);
                $user->remember_token = Str::random(60);
                $user->save();

                AuditoriaAcceso::registrar(
                    $user->id,
                    'contrasena.restablecida',
                    'usuarios',
                    'usuario:'.$user->id,
                    'permitido'
                );

                event(new PasswordReset($user));
            }
        );

        if ($status === Password::PASSWORD_RESET) {
            return redirect()->route('login')->with('status', trans($status));
        }

        throw ValidationException::withMessages([
            'email' => [trans($status)],
        ]);
    }
}
