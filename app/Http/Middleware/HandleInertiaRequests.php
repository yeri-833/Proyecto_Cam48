<?php

namespace App\Http\Middleware;

use App\Models\User;
use App\Services\KioscoLockService;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    protected $rootView = 'app';

    public function __construct(private readonly KioscoLockService $kioscoLock) {}

    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        /** @var User|null $user */
        $user = $request->user();

        return [
            ...parent::share($request),
            'auth' => [
                'user' => $user !== null ? [
                    'id' => $user->id,
                    'name' => $user->name,
                    'email' => $user->email,
                    'role' => $user->canonicalRole() ?? $user->role,
                    'can' => [
                        'gestionar_usuarios' => $user->can('gestionar-usuarios'),
                        'dashboard_consultar' => $user->can('dashboard.consultar'),
                        'kiosco_access' => $user->can('kiosco-access'),
                        'asistencia_manual' => $user->can('asistencia.manual'),
                        'alumnos_consultar' => $user->can('alumnos.consultar'),
                        'alumnos_crear' => $user->can('alumnos.crear'),
                        'alumnos_actualizar' => $user->can('alumnos.actualizar'),
                        'tutores_consultar' => $user->can('tutores.consultar'),
                        'tutores_crear' => $user->can('tutores.crear'),
                        'tutores_actualizar' => $user->can('tutores.actualizar'),
                        'personal_consultar' => $user->can('personal.consultar'),
                        'personal_crear' => $user->can('personal.crear'),
                        'personal_actualizar' => $user->can('personal.actualizar'),
                        'personal_eliminar' => $user->can('personal.eliminar'),
                        'credenciales_generar' => $user->can('credenciales.generar'),
                        'eventos_consultar' => $user->can('eventos.consultar'),
                        'historial_consultar' => $user->can('historial.consultar'),
                        'estadisticas_consultar' => $user->can('estadisticas.consultar'),
                        'expedientes_consultar' => $user->can('expedientes.consultar'),
                        'notificaciones_consultar' => $user->can('notificaciones.consultar'),
                    ],
                ] : null,
            ],
            'kioscoBloqueado' => $user !== null && $this->kioscoLock->estaBloqueado($request, $user),
            'modules' => [
                'personas' => true,
                'credenciales' => true,
                'eventos' => true,
                'asistencia' => true,
                'historial' => true,
                'expedientes' => true,
                'notificaciones' => true,
            ],
            'flash' => [
                'success' => fn (): mixed => $request->session()->get('success'),
                'error' => fn (): mixed => $request->session()->get('error'),
                'status' => fn (): mixed => $request->session()->get('status'),
            ],
        ];
    }
}
