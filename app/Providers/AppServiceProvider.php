<?php

namespace App\Providers;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void {}

    public function boot(): void
    {
        // Detecta cargas perezosas (N+1) y atributos inválidos en desarrollo/pruebas sin afectar producción.
        Model::shouldBeStrict(! app()->isProduction());

        Password::defaults(static function (): Password {
            return Password::min(10)
                ->mixedCase()
                ->numbers()
                ->symbols();
        });

        // Capacidades exclusivas de Dirección (ver docs/SEGURIDAD_Y_ROLES.md)
        foreach ([
            'gestionar-usuarios',
            'personal.consultar',
            'personal.crear',
            'personal.actualizar',
            'personal.eliminar',
            'expedientes.consultar',
            'expedientes.gestionar',
            'asistencia.manual',
        ] as $ability) {
            Gate::define($ability, static fn (User $user): bool => $user->isDirector());
        }

        // Capacidades de Dirección y Secretaría
        foreach ([
            'dashboard.consultar',
            'alumnos.consultar',
            'alumnos.crear',
            'alumnos.actualizar',
            'tutores.consultar',
            'tutores.crear',
            'tutores.actualizar',
            'eventos.consultar',
            'eventos.crear',
            'eventos.actualizar',
            'convocatorias.consultar',
            'convocatorias.gestionar',
            'historial.consultar',
            'historial.exportar',
            'estadisticas.consultar',
            'credenciales.generar',
            'credenciales.imprimir',
            'notificaciones.consultar',
            'notificaciones.gestionar',
        ] as $ability) {
            Gate::define($ability, static fn (User $user): bool => $user->isDirector() || $user->isSecretaria());
        }

        // Capacidades de Kiosco (Dirección y Operador)
        foreach (['kiosco-access', 'asistencia.escanear'] as $ability) {
            Gate::define($ability, static fn (User $user): bool => $user->isDirector() || $user->isOperador());
        }
    }
}
