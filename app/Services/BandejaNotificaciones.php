<?php

namespace App\Services;

use App\Jobs\ProcesarNotificacionCanalJob;
use App\Models\Notificacion;
use App\Models\NotificacionCanal;
use App\Models\User;
use App\Services\Proveedores\ClienteMensajeriaExterna;
use App\Services\Proveedores\ResultadoEnvio;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

class BandejaNotificaciones
{
    public function __construct(private readonly ClienteMensajeriaExterna $cliente) {}

    /**
     * Encola en el outbox transaccional de forma idempotente (sin duplicados por clave).
     *
     * @param  array<int, array{canal: string, destinatario: string}>  $canales
     * @return array{notificacion: Notificacion, creada: bool, canales_ids: array<int, int>}
     */
    public function encolar(
        string $tipoEvento,
        string $claveIdempotencia,
        string $titulo,
        string $mensaje,
        array $canales,
        ?int $tutorId = null,
        ?int $eventoId = null,
        ?int $asistenciaId = null,
        ?User $actor = null,
        bool $despacharJob = true,
    ): array {
        $resultado = DB::transaction(function () use (
            $tipoEvento,
            $claveIdempotencia,
            $titulo,
            $mensaje,
            $canales,
            $tutorId,
            $eventoId,
            $asistenciaId,
            $actor,
        ): array {
            $existente = Notificacion::query()
                ->with('canales')
                ->where('clave_idempotencia', $claveIdempotencia)
                ->first();

            if ($existente !== null) {
                return [
                    'notificacion' => $existente,
                    'creada' => false,
                    'canales_ids' => [],
                ];
            }

            $notificacion = Notificacion::query()->create([
                'tipo_evento' => $tipoEvento,
                'clave_idempotencia' => $claveIdempotencia,
                'tutor_id' => $tutorId,
                'evento_id' => $eventoId,
                'asistencia_id' => $asistenciaId,
                'titulo' => mb_substr(trim($titulo), 0, 180),
                'mensaje' => trim($mensaje),
                'actor_usuario_id' => $actor?->id,
            ]);

            $canalesNuevos = [];
            foreach ($canales as $destino) {
                $canalTipo = $destino['canal'];
                $destinatario = trim($destino['destinatario']);
                if ($destinatario === '' || ! in_array($canalTipo, ['telegram', 'whatsapp'], true)) {
                    continue;
                }

                $claveCanal = hash('sha256', "{$claveIdempotencia}:{$canalTipo}:{$destinatario}");
                $canal = NotificacionCanal::query()->firstOrCreate(
                    ['clave_idempotencia' => $claveCanal],
                    [
                        'notificacion_id' => $notificacion->id,
                        'canal' => $canalTipo,
                        'destinatario' => $destinatario,
                        'estado' => 'pendiente',
                        'intentos' => 0,
                        'max_intentos' => 3,
                    ],
                );

                if ($canal->wasRecentlyCreated) {
                    $canalesNuevos[] = $canal->id;
                }
            }

            AuditoriaAcceso::registrar(
                actorUsuarioId: $actor?->id,
                accion: 'notificacion.encolada',
                entidad: 'notificaciones',
                referenciaInterna: "notificacion:{$notificacion->id}:canales:".count($canalesNuevos),
            );

            return [
                'notificacion' => $notificacion->load('canales'),
                'creada' => true,
                'canales_ids' => $canalesNuevos,
            ];
        });

        if ($despacharJob) {
            foreach ($resultado['canales_ids'] as $canalId) {
                ProcesarNotificacionCanalJob::dispatch($canalId)->afterCommit();
            }
        }

        return $resultado;
    }

    /**
     * Reclama de forma atómica un canal en estado `pendiente` y ejecuta el envío.
     * Nunca reenvía canales `enviado`, `fallido` ni `incierto_revision`.
     */
    public function procesarCanal(int $canalId): ?NotificacionCanal
    {
        $ownerToken = bin2hex(random_bytes(16));
        $ahoraUtc = CarbonImmutable::now('UTC');
        $expiraUtc = $ahoraUtc->addMinutes(2);

        $reclamado = NotificacionCanal::query()
            ->where('id', $canalId)
            ->where('estado', 'pendiente')
            ->whereColumn('intentos', '<', 'max_intentos')
            ->update([
                'estado' => 'enviando',
                'owner_token' => $ownerToken,
                'reservado_hasta_utc' => $expiraUtc->format('Y-m-d H:i:s.u'),
                'intentos' => DB::raw('intentos + 1'),
                'updated_at' => now(),
            ]);

        if ($reclamado !== 1) {
            return NotificacionCanal::query()->find($canalId);
        }

        $canal = NotificacionCanal::query()
            ->with('notificacion')
            ->where('id', $canalId)
            ->where('owner_token', $ownerToken)
            ->first();

        if ($canal === null) {
            return null;
        }

        $resultado = $this->cliente->enviar(
            canal: $canal->canal,
            destinatario: $canal->destinatario,
            titulo: $canal->notificacion->titulo,
            mensaje: $canal->notificacion->mensaje,
        );

        $finUtc = CarbonImmutable::now('UTC');

        if ($resultado->tipo === ResultadoEnvio::ENVIADO) {
            $canal->update([
                'estado' => 'enviado',
                'owner_token' => null,
                'reservado_hasta_utc' => null,
                'proximo_intento_utc' => null,
                'codigo_http' => $resultado->codigoHttp,
                'ultimo_error' => null,
                'enviado_en_utc' => $finUtc->format('Y-m-d H:i:s.u'),
            ]);
        } elseif ($resultado->tipo === ResultadoEnvio::INCIERTO) {
            // Resultado incierto tras transmisión: detener reintentos automáticos y escalar a revisión humana
            $canal->update([
                'estado' => 'incierto_revision',
                'owner_token' => null,
                'reservado_hasta_utc' => null,
                'proximo_intento_utc' => null,
                'codigo_http' => $resultado->codigoHttp,
                'ultimo_error' => mb_substr((string) $resultado->detalle, 0, 500),
            ]);
        } elseif ($resultado->tipo === ResultadoEnvio::FALLIDO_REINTENTABLE && $canal->intentos < $canal->max_intentos) {
            $minutosEspera = (int) pow(2, $canal->intentos);
            $canal->update([
                'estado' => 'pendiente',
                'owner_token' => null,
                'reservado_hasta_utc' => null,
                'proximo_intento_utc' => $finUtc->addMinutes($minutosEspera)->format('Y-m-d H:i:s.u'),
                'codigo_http' => $resultado->codigoHttp,
                'ultimo_error' => mb_substr((string) $resultado->detalle, 0, 500),
            ]);
        } else {
            $canal->update([
                'estado' => 'fallido',
                'owner_token' => null,
                'reservado_hasta_utc' => null,
                'proximo_intento_utc' => null,
                'codigo_http' => $resultado->codigoHttp,
                'ultimo_error' => mb_substr((string) $resultado->detalle, 0, 500),
            ]);
        }

        return $canal->fresh();
    }

    public function resolverRevisionHumana(NotificacionCanal $canal, string $decision, User $actor): NotificacionCanal
    {
        if ($canal->estado !== 'incierto_revision') {
            return $canal;
        }

        if ($decision === 'confirmado_enviado') {
            $canal->update([
                'estado' => 'enviado',
                'enviado_en_utc' => CarbonImmutable::now('UTC')->format('Y-m-d H:i:s.u'),
                'ultimo_error' => 'Confirmado manualmente por '.$actor->name,
            ]);
        } elseif ($decision === 'reintentar_manual') {
            $canal->update([
                'estado' => 'pendiente',
                'max_intentos' => max($canal->max_intentos, $canal->intentos + 1),
                'proximo_intento_utc' => null,
                'ultimo_error' => 'Reintento manual autorizado por '.$actor->name,
            ]);
            ProcesarNotificacionCanalJob::dispatch($canal->id)->afterCommit();
        } else {
            $canal->update([
                'estado' => 'fallido',
                'ultimo_error' => 'Marcado como fallido tras revisión humana por '.$actor->name,
            ]);
        }

        AuditoriaAcceso::registrar(
            actorUsuarioId: $actor->id,
            accion: 'notificacion.revision_humana',
            entidad: 'notificacion_canales',
            referenciaInterna: "canal:{$canal->id}:{$decision}",
        );

        return $canal->fresh() ?? $canal;
    }

    /**
     * Libera reservas vencidas (`estado = 'enviando'` con `reservado_hasta_utc <= ahora`)
     * tras caídas de worker para evitar canales atascados indefinidamente.
     */
    public function recuperarReservasExpiradas(): int
    {
        $ahoraUtc = CarbonImmutable::now('UTC')->format('Y-m-d H:i:s.u');

        $reintentables = NotificacionCanal::query()
            ->where('estado', 'enviando')
            ->whereNotNull('reservado_hasta_utc')
            ->where('reservado_hasta_utc', '<=', $ahoraUtc)
            ->whereColumn('intentos', '<', 'max_intentos')
            ->update([
                'estado' => 'pendiente',
                'owner_token' => null,
                'reservado_hasta_utc' => null,
                'proximo_intento_utc' => $ahoraUtc,
                'ultimo_error' => 'Reserva expirada: reencolado automáticamente para reintento.',
                'updated_at' => now(),
            ]);

        $agotados = NotificacionCanal::query()
            ->where('estado', 'enviando')
            ->whereNotNull('reservado_hasta_utc')
            ->where('reservado_hasta_utc', '<=', $ahoraUtc)
            ->whereColumn('intentos', '>=', 'max_intentos')
            ->update([
                'estado' => 'fallido',
                'owner_token' => null,
                'reservado_hasta_utc' => null,
                'proximo_intento_utc' => null,
                'ultimo_error' => 'Reserva expirada tras agotar el máximo de intentos.',
                'updated_at' => now(),
            ]);

        return $reintentables + $agotados;
    }

    /**
     * Recupera reservas vencidas y procesa un lote de canales pendientes cuyo backoff ya venció.
     * Nunca modifica registros en `incierto_revision`.
     *
     * @return array{recuperados: int, procesados: int}
     */
    public function procesarPendientesLote(int $limite = 25): array
    {
        $recuperados = $this->recuperarReservasExpiradas();
        $ahoraUtc = CarbonImmutable::now('UTC')->format('Y-m-d H:i:s.u');

        $pendientesIds = NotificacionCanal::query()
            ->where('estado', 'pendiente')
            ->whereColumn('intentos', '<', 'max_intentos')
            ->where(static function ($q) use ($ahoraUtc): void {
                $q->whereNull('proximo_intento_utc')
                    ->orWhere('proximo_intento_utc', '<=', $ahoraUtc);
            })
            ->orderBy('id')
            ->limit(max(1, $limite))
            ->pluck('id');

        $procesados = 0;
        foreach ($pendientesIds as $id) {
            $this->procesarCanal((int) $id);
            $procesados++;
        }

        return [
            'recuperados' => $recuperados,
            'procesados' => $procesados,
        ];
    }
}
