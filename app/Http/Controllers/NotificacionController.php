<?php

namespace App\Http\Controllers;

use App\Models\NotificacionCanal;
use App\Models\Tutor;
use App\Models\User;
use App\Services\BandejaNotificaciones;
use App\Services\RegistroAsistencias;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class NotificacionController extends Controller
{
    public function __construct(private readonly BandejaNotificaciones $bandeja) {}

    public function index(Request $request): Response
    {
        Gate::authorize('notificaciones.consultar');

        $estadoFiltro = (string) $request->query('estado', 'todos');
        if (! in_array($estadoFiltro, ['todos', 'pendiente', 'enviado', 'fallido', 'incierto_revision'], true)) {
            $estadoFiltro = 'todos';
        }

        $conteos = NotificacionCanal::query()
            ->selectRaw('estado, COUNT(*) as total')
            ->groupBy('estado')
            ->pluck('total', 'estado');

        $canales = NotificacionCanal::query()
            ->with(['notificacion.tutor.persona'])
            ->when($estadoFiltro !== 'todos', static fn ($q) => $q->where('estado', $estadoFiltro))
            ->orderByDesc('id')
            ->paginate(20)
            ->withQueryString()
            ->through(static fn (NotificacionCanal $c): array => [
                'id' => $c->id,
                'canal' => $c->canal,
                'destinatario' => $c->destinatario,
                'estado' => $c->estado,
                'intentos' => $c->intentos,
                'max_intentos' => $c->max_intentos,
                'codigo_http' => $c->codigo_http,
                'ultimo_error' => $c->ultimo_error,
                'titulo' => $c->notificacion->titulo,
                'mensaje' => $c->notificacion->mensaje,
                'tipo_evento' => $c->notificacion->tipo_evento,
                'tutor_nombre' => $c->notificacion->tutor?->persona->nombre_completo ?? 'Destinatario directo',
                'creado_en' => $c->notificacion->created_at?->copy()->setTimezone(RegistroAsistencias::ZONA_ESCOLAR)->format('d/m/Y h:i A') ?? '',
            ]);

        $tutores = Tutor::query()
            ->where('activo', true)
            ->with('persona')
            ->get()
            ->map(static fn (Tutor $t): array => [
                'id' => $t->id,
                'nombre_completo' => $t->persona->nombre_completo,
                'telegram_chat_id' => $t->telegram_chat_id,
                'whatsapp_telefono' => $t->whatsapp_telefono ?? $t->persona->telefono,
            ])
            ->sortBy('nombre_completo')
            ->values()
            ->all();

        return Inertia::render('Notificaciones/Index', [
            'canales' => $canales,
            'tutores' => $tutores,
            'estadoFiltro' => $estadoFiltro,
            'modoSimulado' => ! (bool) config('notificaciones.enviar_real', false),
            'resumen' => [
                'pendiente' => (int) ($conteos['pendiente'] ?? 0),
                'enviado' => (int) ($conteos['enviado'] ?? 0),
                'fallido' => (int) ($conteos['fallido'] ?? 0),
                'incierto_revision' => (int) ($conteos['incierto_revision'] ?? 0),
            ],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        Gate::authorize('notificaciones.gestionar');

        $validated = $request->validate([
            'tutor_id' => ['required', 'integer', 'exists:tutores,id'],
            'canal' => ['required', 'string', Rule::in(['telegram', 'whatsapp'])],
            'titulo' => ['required', 'string', 'max:180'],
            'mensaje' => ['required', 'string', 'max:1500'],
            'clave_idempotencia' => ['nullable', 'string', 'max:128'],
        ]);

        $tutor = Tutor::query()->with('persona')->findOrFail($validated['tutor_id']);
        $destinatario = $validated['canal'] === 'telegram'
            ? (string) ($tutor->telegram_chat_id ?? '')
            : (string) ($tutor->whatsapp_telefono ?? $tutor->persona->telefono ?? '');

        if (trim($destinatario) === '') {
            return redirect()->back()->withErrors([
                'canal' => 'El tutor seleccionado no tiene configurado un destinatario para ese canal.',
            ]);
        }

        $clave = ! empty($validated['clave_idempotencia'])
            ? trim((string) $validated['clave_idempotencia'])
            : 'aviso:'.Str::uuid()->toString();

        /** @var User|null $actor */
        $actor = $request->user();

        $res = $this->bandeja->encolar(
            tipoEvento: 'aviso_manual',
            claveIdempotencia: $clave,
            titulo: $validated['titulo'],
            mensaje: $validated['mensaje'],
            canales: [['canal' => $validated['canal'], 'destinatario' => $destinatario]],
            tutorId: $tutor->id,
            actor: $actor,
        );

        $msg = $res['creada']
            ? 'Notificación registrada en bandeja de salida (modo simulado seguro en desarrollo).'
            : 'Esta clave de notificación ya había sido registrada (deduplicación aplicada).';

        return redirect()->back()->with('success', $msg);
    }

    public function resolver(Request $request, NotificacionCanal $canal): RedirectResponse|JsonResponse
    {
        Gate::authorize('notificaciones.gestionar');

        if ($canal->estado !== 'incierto_revision') {
            $mensaje = 'Solo se pueden resolver canales en estado de revisión humana.';
            if ($request->expectsJson() && ! $request->header('X-Inertia')) {
                return response()->json(['message' => $mensaje], 409);
            }

            return redirect()->back()->with('error', $mensaje);
        }

        $validated = $request->validate([
            'decision' => ['required', 'string', Rule::in(['confirmado_enviado', 'reintentar_manual', 'marcar_fallido'])],
        ]);

        /** @var User $actor */
        $actor = $request->user();

        $this->bandeja->resolverRevisionHumana($canal, $validated['decision'], $actor);

        return redirect()->back()->with('success', 'Resolución humana registrada en la bandeja de notificaciones.');
    }

    public function procesarPendientes(): RedirectResponse
    {
        Gate::authorize('notificaciones.gestionar');

        $ahoraUtc = CarbonImmutable::now('UTC')->format('Y-m-d H:i:s.u');

        $pendientesIds = NotificacionCanal::query()
            ->where('estado', 'pendiente')
            ->whereColumn('intentos', '<', 'max_intentos')
            ->where(static function ($q) use ($ahoraUtc): void {
                $q->whereNull('proximo_intento_utc')
                    ->orWhere('proximo_intento_utc', '<=', $ahoraUtc);
            })
            ->orderBy('id')
            ->limit(25)
            ->pluck('id');

        $procesados = 0;
        foreach ($pendientesIds as $id) {
            $this->bandeja->procesarCanal((int) $id);
            $procesados++;
        }

        return redirect()->back()->with(
            'success',
            $procesados > 0
                ? "Bandeja procesada: {$procesados} canal(es) pendiente(s) atendido(s). Los registros en revisión humana no se modifican automáticamente."
                : 'No hay canales pendientes listos para procesar.'
        );
    }
}
