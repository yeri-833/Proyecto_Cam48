<?php

namespace App\Http\Controllers;

use App\Models\Alumno;
use App\Models\Personal;
use App\Models\Tutor;
use App\Models\User;
use App\Services\AuditoriaAcceso;
use App\Services\FirmaQr;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class CredencialController extends Controller
{
    private const CICLO_ESCOLAR = 'Ciclo Escolar 2025-2026';

    public function __construct(private readonly FirmaQr $firmaQr) {}

    public function index(Request $request): Response
    {
        Gate::authorize('credenciales.generar');

        /** @var User $user */
        $user = $request->user();

        $filtro = (string) $request->query('filtro', 'alumnos');
        if (! in_array($filtro, ['alumnos', 'tutores', 'personal'], true)) {
            $filtro = 'alumnos';
        }
        if ($filtro === 'personal' && ! $user->can('personal.consultar')) {
            $filtro = 'alumnos';
        }

        $busqueda = trim((string) $request->query('busqueda', ''));

        $alumnos = Alumno::query()
            ->where('alumnos.activo', true)
            ->with('persona')
            ->join('personas', 'personas.id', '=', 'alumnos.persona_id')
            ->select('alumnos.*')
            ->when($busqueda !== '' && $filtro === 'alumnos', static function ($query) use ($busqueda): void {
                $query->where(function ($sub) use ($busqueda): void {
                    $sub->where('alumnos.matricula', 'LIKE', "%{$busqueda}%")
                        ->orWhere('personas.nombre_completo', 'LIKE', "%{$busqueda}%");
                });
            })
            ->orderBy('personas.apellido')
            ->orderBy('personas.nombre')
            ->get()
            ->map(fn (Alumno $a): array => $this->formatearCredencialAlumno($a))
            ->values()
            ->all();

        $tutores = Tutor::query()
            ->where('tutores.activo', true)
            ->with([
                'persona',
                'alumnos' => static fn ($q) => $q->where('alumnos.activo', true)->wherePivot('activo', true)->with('persona'),
            ])
            ->join('personas', 'personas.id', '=', 'tutores.persona_id')
            ->select('tutores.*')
            ->when($busqueda !== '' && $filtro === 'tutores', static function ($query) use ($busqueda): void {
                $query->where(function ($sub) use ($busqueda): void {
                    $sub->where('personas.nombre_completo', 'LIKE', "%{$busqueda}%")
                        ->orWhere('tutores.id', 'LIKE', "%{$busqueda}%");
                });
            })
            ->orderBy('personas.nombre_completo')
            ->get()
            ->map(fn (Tutor $t): array => $this->formatearCredencialTutor($t))
            ->values()
            ->all();

        // Aislamiento estricto: Secretaría nunca recibe credenciales de Personal
        $personal = [];
        if ($user->can('personal.consultar')) {
            $personal = Personal::query()
                ->where('personal.activo', true)
                ->with('persona')
                ->join('personas', 'personas.id', '=', 'personal.persona_id')
                ->select('personal.*')
                ->when($busqueda !== '' && $filtro === 'personal', static function ($query) use ($busqueda): void {
                    $query->where(function ($sub) use ($busqueda): void {
                        $sub->where('personal.identificador_institucional', 'LIKE', "%{$busqueda}%")
                            ->orWhere('personas.nombre_completo', 'LIKE', "%{$busqueda}%");
                    });
                })
                ->orderBy('personas.nombre_completo')
                ->get()
                ->map(fn (Personal $p): array => $this->formatearCredencialPersonal($p))
                ->values()
                ->all();
        }

        return Inertia::render('Credenciales/Index', [
            'alumnos' => $alumnos,
            'tutores' => $tutores,
            'personal' => $personal,
            'cicloEscolar' => self::CICLO_ESCOLAR,
            'puedeImprimir' => $user->can('credenciales.imprimir'),
            'puedeRegenerar' => $user->can('credenciales.generar'),
            'filtros' => [
                'filtro' => $filtro,
                'busqueda' => $busqueda,
            ],
        ]);
    }

    /**
     * Consulta o regenera en servidor la firma HMAC-SHA256 vigente de una credencial activa.
     * Nunca devuelve secretos ni datos sensibles innecesarios para la tarjeta.
     */
    public function regenerar(Request $request): JsonResponse
    {
        Gate::authorize('credenciales.generar');

        /** @var User $user */
        $user = $request->user();

        $validated = $request->validate([
            'rol' => ['required', 'string', 'in:Alumno,Tutor,Docente,Personal'],
            'id' => ['required', 'string', 'max:32'],
        ]);

        $rolSolicitado = (string) $validated['rol'];
        $identificador = trim((string) $validated['id']);

        if (in_array($rolSolicitado, ['Docente', 'Personal'], true) && ! $user->can('personal.consultar')) {
            abort(403, 'Solo Dirección puede consultar o regenerar credenciales de Personal.');
        }

        if ($rolSolicitado === 'Alumno') {
            $alumno = Alumno::query()->with('persona')->where('matricula', $identificador)->first();
            if ($alumno === null) {
                return response()->json(['ok' => false, 'msg' => 'Alumno no encontrado.'], 404);
            }
            if (! $alumno->activo) {
                return response()->json(['ok' => false, 'msg' => 'No se puede emitir credencial para un alumno inactivo.'], 422);
            }

            $credencial = $this->formatearCredencialAlumno($alumno);
        } elseif ($rolSolicitado === 'Tutor') {
            if (! ctype_digit($identificador)) {
                return response()->json(['ok' => false, 'msg' => 'Identificador de tutor no válido.'], 422);
            }
            $tutor = Tutor::query()
                ->with([
                    'persona',
                    'alumnos' => static fn ($q) => $q->where('alumnos.activo', true)->wherePivot('activo', true),
                ])
                ->whereKey((int) $identificador)
                ->first();

            if ($tutor === null) {
                return response()->json(['ok' => false, 'msg' => 'Tutor no encontrado.'], 404);
            }
            if (! $tutor->activo) {
                return response()->json(['ok' => false, 'msg' => 'No se puede emitir credencial para un tutor inactivo.'], 422);
            }

            $credencial = $this->formatearCredencialTutor($tutor);
        } else {
            $personal = Personal::query()
                ->with('persona')
                ->where('identificador_institucional', $identificador)
                ->first();

            if ($personal === null) {
                return response()->json(['ok' => false, 'msg' => 'Registro de personal no encontrado.'], 404);
            }
            if (! $personal->activo) {
                return response()->json(['ok' => false, 'msg' => 'No se puede emitir credencial para personal inactivo.'], 422);
            }

            $credencial = $this->formatearCredencialPersonal($personal);
        }

        AuditoriaAcceso::registrar(
            actorUsuarioId: $user->id,
            accion: 'credencial.regenerada',
            entidad: 'credenciales',
            referenciaInterna: "{$credencial['rol']}:{$credencial['id']}",
        );

        return response()->json([
            'ok' => true,
            'msg' => 'Credencial verificada y regenerada correctamente.',
            'credencial' => $credencial,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function formatearCredencialAlumno(Alumno $a): array
    {
        $gradoTexto = '';
        if ($a->grado !== null && trim($a->grado) !== '') {
            $gradoLimpio = trim($a->grado);
            $gradoTexto = ctype_digit($gradoLimpio) ? $gradoLimpio.'° ' : $gradoLimpio.' ';
        }

        return [
            'id' => $a->matricula,
            'nombre' => $a->persona->nombre,
            'apellido' => $a->persona->apellido,
            'nombre_completo' => $a->persona->nombre_completo,
            'subtitulo' => trim(($a->nivel_educativo ?? 'CAM #48').' '.$gradoTexto.($a->grupo ?? '')),
            'rol' => 'Alumno',
            'etiqueta_rol' => 'Alumno',
            'foto_url' => $a->persona->foto_perfil !== null ? route('fotos.alumno', $a->matricula) : null,
            'signature' => $this->firmaQr->firmar($a->matricula, 'Alumno'),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function formatearCredencialTutor(Tutor $t): array
    {
        $idQr = (string) $t->id;
        $matriculas = $t->alumnos->map(static fn (Alumno $al): string => $al->matricula)->implode(', ');

        return [
            'id' => $idQr,
            'nombre' => $t->persona->nombre_completo,
            'apellido' => '',
            'nombre_completo' => $t->persona->nombre_completo,
            'subtitulo' => $matriculas !== '' ? 'Tutor de: '.$matriculas : $t->parentesco_predeterminado,
            'rol' => 'Tutor',
            'etiqueta_rol' => 'Tutor',
            'foto_url' => $t->persona->foto_perfil !== null ? route('fotos.tutor', $t->id) : null,
            'signature' => $this->firmaQr->firmar($idQr, 'Tutor'),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function formatearCredencialPersonal(Personal $p): array
    {
        return [
            'id' => $p->identificador_institucional,
            'nombre' => $p->persona->nombre_completo,
            'apellido' => '',
            'nombre_completo' => $p->persona->nombre_completo,
            'subtitulo' => $p->funcion ?? $p->categoria ?? 'Personal CAM #48',
            // Contrato histórico v1.4.8: rol 'Docente' en QR de personal
            'rol' => 'Docente',
            'etiqueta_rol' => 'Personal',
            'foto_url' => $p->persona->foto_perfil !== null ? route('fotos.personal', $p->id) : null,
            'signature' => $this->firmaQr->firmar($p->identificador_institucional, 'Docente'),
        ];
    }
}
