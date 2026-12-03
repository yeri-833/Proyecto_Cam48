<?php

namespace App\Providers;

use App\Models\User;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void {}

    public function boot(): void
    {
        Password::defaults(static function (): Password {
            return Password::min(10)
                ->mixedCase()
                ->numbers()
                ->symbols();
        });

        // Capacidades exclusivas de Dirección (respaldadas por docs/security/v149-access-matrix.md)
        foreach ([
            'admin-access',
            'gestionar-usuarios',
            'gestionar-permisos',
            'gestionar-configuracion',
            'gestionar-respaldos',
            'eliminar-registros',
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
        foreach (['kiosco-access', 'asistencia.escanear', 'asistencias.escanear'] as $ability) {
            Gate::define($ability, static fn (User $user): bool => $user->isDirector() || $user->isOperador());
        }

        Gate::define('asistencias.registrar', static fn (User $user): bool => $user->canonicalRole() !== null);
    }
}
