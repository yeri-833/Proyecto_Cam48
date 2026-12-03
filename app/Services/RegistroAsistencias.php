<?php

namespace App\Services;

use App\Models\Asistencia;
use App\Models\Evento;
use App\Models\EventoConvocatoria;
use App\Models\SujetoAsistencia;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class RegistroAsistencias
{
    public const ZONA_ESCOLAR = 'America/Mexico_City';

    public const SEGUNDOS_ENFRIAMIENTO = 300;

    private const VENTANA_PREVIA_EVENTO_MIN = 90;

    private const VENTANA_POSTERIOR_EVENTO_MIN = 180;

    private const MARGEN_DESEMPATE_EVENTO_SEG = 900;

    public function __construct(private readonly FirmaQr $firmaQr) {}

    /**
     * @return array{ok: bool, estado: string, codigo?: string, msg: string, asistencia?: Asistencia, persona?: string, rol?: string, hora?: string, evento_id?: int|null, evento_nombre?: string|null, asignacion_automatica_evento?: bool}
     */
    public function registrarDesdeQr(
        mixed $qrData,
        ?int $eventoId = null,
        ?User $actor = null,
        ?string $claveSolicitud = null,
        ?CarbonImmutable $instanteUtc = null,
        string $modo = 'QR',
    ): array {
        $verificado = $this->firmaQr->parsearYVerificar($qrData);

        if (! $verificado['ok']) {
            AuditoriaAcceso::registrar(
                actorUsuarioId: $actor?->id,
                accion: 'asistencia.qr_rechazado',
                entidad: 'asistencias',
                referenciaInterna: $verificado['error'] ?? 'firma_invalida',
                resultado: 'denegado',
            );

            return [
                'ok' => false,
                'estado' => 'error',
                'codigo' => 'qr_invalido',
                'msg' => $verificado['error'] ?? 'Código QR inválido.',
            ];
        }

        $tipoSujeto = (string) ($verificado['tipo_sujeto'] ?? '');
        $identificador = (string) ($verificado['id'] ?? '');

        $sujeto = SujetoAsistencia::query()
            ->with(['alumno.persona', 'tutor.persona', 'personal.persona'])
            ->where('tipo_sujeto', $tipoSujeto)
            ->where('identificador_qr', $identificador)
            ->first();

        if ($sujeto === null) {
            return [
                'ok' => false,
                'estado' => 'error',
                'codigo' => 'no_encontrado',
                'msg' => 'La credencial firmada no corresponde a ninguna persona registrada.',
                'persona' => 'ID: '.$identificador,
            ];
        }

        if (! $sujeto->estaEntidadActiva()) {
            return [
                'ok' => false,
                'estado' => 'error',
                'codigo' => 'inactivo',
                'msg' => 'La persona se encuentra inactiva o dada de baja.',
                'persona' => $sujeto->nombreMostrar(),
                'rol' => $sujeto->tipo_sujeto,
            ];
        }

        $modoSeguro = in_array($modo, ['QR', 'USB'], true) ? $modo : 'QR';

        return $this->registrarPorSujeto(
            sujeto: $sujeto,
            modoRegistro: $modoSeguro,
            eventoId: $eventoId,
            actor: $actor,
            notas: null,
            claveSolicitud: $claveSolicitud,
            instanteUtc: $instanteUtc,
        );
    }

    /**
     * @return array{ok: bool, estado: string, codigo?: string, msg: string, asistencia?: Asistencia, persona?: string, rol?: string, hora?: string, evento_id?: int|null, evento_nombre?: string|null, asignacion_automatica_evento?: bool}
     */
    public function registrarManual(
        SujetoAsistencia $sujeto,
        ?int $eventoId = null,
        ?User $actor = null,
        ?string $notas = null,
        ?string $claveSolicitud = null,
        ?CarbonImmutable $instanteUtc = null,
    ): array {
        $sujeto->loadMissing(['alumno.persona', 'tutor.persona', 'personal.persona']);

        if (! $sujeto->estaEntidadActiva()) {
            return [
                'ok' => false,
                'estado' => 'error',
                'codigo' => 'inactivo',
                'msg' => 'No se puede registrar asistencia de una persona inactiva.',
                'persona' => $sujeto->nombreMostrar(),
                'rol' => $sujeto->tipo_sujeto,
            ];
        }

        return $this->registrarPorSujeto(
            sujeto: $sujeto,
            modoRegistro: 'MANUAL',
            eventoId: $eventoId,
            actor: $actor,
            notas: $notas,
            claveSolicitud: $claveSolicitud,
            instanteUtc: $instanteUtc,
        );
    }

    /**
     * Ruta única de escritura serializada con GET_LOCK de MariaDB + transacción InnoDB.
     * Si el sujeto es Tutor y no se envió evento_id manual, detecta automáticamente
     * la junta/evento correspondiente del día escolar a partir de sus convocatorias vigentes.
     *
     * @return array{ok: bool, estado: string, codigo?: string, msg: string, asistencia?: Asistencia, persona?: string, rol?: string, hora?: string, evento_id?: int|null, evento_nombre?: string|null, asignacion_automatica_evento?: bool}
     */
    private function registrarPorSujeto(
        SujetoAsistencia $sujeto,
        string $modoRegistro,
        ?int $eventoId,
        ?User $actor,
        ?string $notas,
        ?string $claveSolicitud,
        ?CarbonImmutable $instanteUtc,
    ): array {
        $ahoraUtc = ($instanteUtc ?? CarbonImmutable::now('UTC'))->setTimezone('UTC');
        $ahoraEscolar = $ahoraUtc->setTimezone(self::ZONA_ESCOLAR);
        $fechaEscolar = $ahoraEscolar->toDateString();
        $horaEscolar = $ahoraEscolar->format('H:i:s');

        $baseDatos = (string) (DB::connection()->getDatabaseName() ?: 'default');
        $nombreLock = substr(hash('sha256', "familylock:asistencia:{$baseDatos}:{$sujeto->id}:{$fechaEscolar}"), 0, 56);
        $lockAdquirido = $this->adquirirLockMariaDb($nombreLock, 5);

        try {
            return DB::transaction(function () use (
                $sujeto,
                $modoRegistro,
                $eventoId,
                $actor,
                $notas,
                $claveSolicitud,
                $ahoraUtc,
                $ahoraEscolar,
                $fechaEscolar,
                $horaEscolar,
            ): array {
                // 1. Idempotencia por clave_solicitud
                if ($claveSolicitud !== null && $claveSolicitud !== '') {
                    $existentePorClave = Asistencia::query()
                        ->with('evento')
                        ->where('clave_solicitud', $claveSolicitud)
                        ->first();

                    if ($existentePorClave !== null) {
                        return [
                            'ok' => false,
                            'estado' => 'duplicado',
                            'msg' => 'Esta solicitud de asistencia ya había sido procesada.',
                            'asistencia' => $existentePorClave,
                            'persona' => $sujeto->nombreMostrar(),
                            'rol' => $sujeto->tipo_sujeto,
                            'hora' => $existentePorClave->hora_escolar,
                            'evento_id' => $existentePorClave->evento_id,
                            'evento_nombre' => $existentePorClave->evento?->nombre_evento,
                            'asignacion_automatica_evento' => false,
                        ];
                    }
                }

                // 2. Bloqueo pesimista sobre el sujeto para serializar dentro de InnoDB
                $sujetoBloqueado = SujetoAsistencia::query()
                    ->with(['alumno', 'tutor', 'personal'])
                    ->whereKey($sujeto->id)
                    ->lockForUpdate()
                    ->first();

                if ($sujetoBloqueado === null || ! $sujetoBloqueado->estaEntidadActiva()) {
                    return [
                        'ok' => false,
                        'estado' => 'error',
                        'codigo' => 'inactivo',
                        'msg' => 'La persona se encuentra inactiva o dada de baja.',
                        'persona' => $sujeto->nombreMostrar(),
                        'rol' => $sujeto->tipo_sujeto,
                    ];
                }

                // 3. Regla de enfriamiento de 5 minutos dentro del mismo día escolar
                $ultimaDelDia = Asistencia::query()
                    ->with('evento')
                    ->where('sujeto_id', $sujeto->id)
                    ->where('fecha_escolar', $fechaEscolar)
                    ->orderByDesc('instante_utc')
                    ->orderByDesc('id')
                    ->first();

                if ($ultimaDelDia !== null) {
                    $ultimaUtc = CarbonImmutable::parse((string) $ultimaDelDia->getRawOriginal('instante_utc'), 'UTC');
                    $diferenciaSegundos = $ultimaUtc->diffInSeconds($ahoraUtc, false);

                    if ($diferenciaSegundos >= 0 && $diferenciaSegundos < self::SEGUNDOS_ENFRIAMIENTO) {
                        return [
                            'ok' => false,
                            'estado' => 'duplicado',
                            'msg' => 'Asistencia ya registrada recientemente (enfriamiento activo de 5 minutos).',
                            'asistencia' => $ultimaDelDia,
                            'persona' => $sujeto->nombreMostrar(),
                            'rol' => $sujeto->tipo_sujeto,
                            'hora' => $ultimaDelDia->hora_escolar,
                            'evento_id' => $ultimaDelDia->evento_id,
                            'evento_nombre' => $ultimaDelDia->evento?->nombre_evento,
                            'asignacion_automatica_evento' => false,
                        ];
                    }
                }

                // 4. Resolución automática de junta/evento para Tutores sin intervención manual
                $eventoResuelto = null;
                $asignacionAutomatica = false;

                if ($eventoId !== null) {
                    $eventoResuelto = Evento::query()->find($eventoId);
                } elseif ($sujeto->tipo_sujeto === 'Tutor' && $sujeto->tutor_id !== null) {
                    $eventoResuelto = $this->resolverEventoAutomaticoTutor($sujeto->tutor_id, $fechaEscolar, $ahoraUtc);
                    if ($eventoResuelto !== null) {
                        $eventoId = $eventoResuelto->id;
                        $asignacionAutomatica = true;
                    }
                }

                // 5. Registro único autoritativo
                $asistencia = Asistencia::query()->create([
                    'sujeto_id' => $sujeto->id,
                    'evento_id' => $eventoId,
                    'fecha_escolar' => $fechaEscolar,
                    'hora_escolar' => $horaEscolar,
                    'instante_utc' => $ahoraUtc->format('Y-m-d H:i:s.u'),
                    'zona_horaria' => self::ZONA_ESCOLAR,
                    'certeza_temporal' => 'exacta',
                    'modo_registro' => $modoRegistro,
                    'actor_usuario_id' => $actor?->id,
                    'clave_solicitud' => ($claveSolicitud !== null && $claveSolicitud !== '') ? $claveSolicitud : null,
                    'notas' => $notas !== null && trim($notas) !== '' ? trim($notas) : null,
                ]);

                // 6. Si corresponde a un evento y el sujeto es Tutor, marcar convocatoria como asistida (preservando hora inicial)
                if ($eventoId !== null && $sujeto->tipo_sujeto === 'Tutor' && $sujeto->tutor_id !== null) {
                    EventoConvocatoria::query()
                        ->where('evento_id', $eventoId)
                        ->where('tutor_id', $sujeto->tutor_id)
                        ->where('asistio', false)
                        ->update([
                            'asistio' => true,
                            'asistio_en' => $ahoraUtc->format('Y-m-d H:i:s'),
                        ]);
                }

                $referenciaAuditoria = "{$modoRegistro}:{$sujeto->tipo_sujeto}:{$sujeto->identificador_qr}";
                if ($eventoId !== null) {
                    $referenciaAuditoria .= $asignacionAutomatica ? ":auto_ev:{$eventoId}" : ":ev:{$eventoId}";
                }

                AuditoriaAcceso::registrar(
                    actorUsuarioId: $actor?->id,
                    accion: 'asistencia.registrada',
                    entidad: 'asistencias',
                    referenciaInterna: $referenciaAuditoria,
                );

                $eventoNombre = $eventoResuelto?->nombre_evento;
                if ($eventoNombre !== null) {
                    $mensaje = $asignacionAutomatica
                        ? "Asistencia registrada automáticamente en la junta: {$eventoNombre}."
                        : "Asistencia registrada en: {$eventoNombre}.";
                } else {
                    $mensaje = 'Asistencia registrada correctamente.';
                }

                return [
                    'ok' => true,
                    'estado' => 'registrada',
                    'msg' => $mensaje,
                    'asistencia' => $asistencia,
                    'persona' => $sujeto->nombreMostrar(),
                    'rol' => $sujeto->tipo_sujeto,
                    'hora' => $ahoraEscolar->format('h:i:s A'),
                    'evento_id' => $eventoId,
                    'evento_nombre' => $eventoNombre,
                    'asignacion_automatica_evento' => $asignacionAutomatica,
                ];
            });
        } finally {
            if ($lockAdquirido) {
                $this->liberarLockMariaDb($nombreLock);
            }
        }
    }

    /**
     * Determina automáticamente a qué junta del día escolar corresponde el escaneo QR de un tutor:
     * 1) Prioriza convocatorias explícitas del tutor en eventos no cancelados del día escolar.
     * 2) Si tiene múltiples juntas convocadas el mismo día, desempata por pendientes sin asistir
     *    y por ventana horaria activa (-90 min / +180 min) sin adivinar empates exactos.
     * 3) Si no tiene convocatoria explícita, aplica a un evento abierto del día (sin convocatorias
     *    explícitas) solo si resulta único o único dentro de la ventana horaria activa.
     */
    private function resolverEventoAutomaticoTutor(int $tutorId, string $fechaEscolar, CarbonImmutable $ahoraUtc): ?Evento
    {
        $inicioDiaUtc = CarbonImmutable::parse($fechaEscolar, self::ZONA_ESCOLAR)->startOfDay()->utc();
        $finDiaUtc = CarbonImmutable::parse($fechaEscolar, self::ZONA_ESCOLAR)->endOfDay()->utc();

        /** @var Collection<int, Evento> $eventosHoy */
        $eventosHoy = Evento::query()
            ->where('estado', '!=', 'cancelado')
            ->whereBetween('fecha_hora', [$inicioDiaUtc, $finDiaUtc])
            ->withCount('convocatorias')
            ->orderBy('fecha_hora')
            ->get();

        if ($eventosHoy->isEmpty()) {
            return null;
        }

        /** @var Collection<int, EventoConvocatoria> $convocatoriasTutor */
        $convocatoriasTutor = EventoConvocatoria::query()
            ->where('tutor_id', $tutorId)
            ->whereIn('evento_id', $eventosHoy->pluck('id'))
            ->get()
            ->keyBy('evento_id');

        /** @var Collection<int, Evento> $convocadosHoy */
        $convocadosHoy = $eventosHoy
            ->filter(static fn (Evento $ev): bool => $convocatoriasTutor->has($ev->id))
            ->values();

        if ($convocadosHoy->count() === 1) {
            return $convocadosHoy->first();
        }

        if ($convocadosHoy->count() > 1) {
            $pendientes = $convocadosHoy
                ->filter(static function (Evento $ev) use ($convocatoriasTutor): bool {
                    $conv = $convocatoriasTutor->get($ev->id);

                    return $conv !== null && ! $conv->asistio;
                })
                ->values();

            $candidatos = $pendientes->isNotEmpty() ? $pendientes : $convocadosHoy;
            if ($candidatos->count() === 1) {
                return $candidatos->first();
            }

            return $this->seleccionarEventoPorVentanaHoraria($candidatos, $ahoraUtc);
        }

        // Fallback seguro: evento abierto general del día (sin lista cerrada de convocatorias)
        $eventosAbiertos = $eventosHoy
            ->filter(static fn (Evento $ev): bool => (int) ($ev->getAttribute('convocatorias_count') ?? 0) === 0)
            ->values();

        if ($eventosAbiertos->count() === 1) {
            return $eventosAbiertos->first();
        }

        if ($eventosAbiertos->count() > 1) {
            return $this->seleccionarEventoPorVentanaHoraria($eventosAbiertos, $ahoraUtc);
        }

        return null;
    }

    /**
     * @param  Collection<int, Evento>  $candidatos
     */
    private function seleccionarEventoPorVentanaHoraria(Collection $candidatos, CarbonImmutable $ahoraUtc): ?Evento
    {
        $enVentana = $candidatos
            ->filter(static function (Evento $ev) use ($ahoraUtc): bool {
                $inicioUtc = CarbonImmutable::instance($ev->fecha_hora)->setTimezone('UTC');
                $desde = $inicioUtc->subMinutes(self::VENTANA_PREVIA_EVENTO_MIN);
                $hasta = $inicioUtc->addMinutes(self::VENTANA_POSTERIOR_EVENTO_MIN);

                return $ahoraUtc->betweenIncluded($desde, $hasta);
            })
            ->values();

        if ($enVentana->count() === 1) {
            return $enVentana->first();
        }

        if ($enVentana->count() > 1) {
            $ordenados = $enVentana
                ->map(static function (Evento $ev) use ($ahoraUtc): array {
                    $inicioUtc = CarbonImmutable::instance($ev->fecha_hora)->setTimezone('UTC');

                    return [
                        'evento' => $ev,
                        'distancia' => abs($inicioUtc->diffInSeconds($ahoraUtc)),
                    ];
                })
                ->sortBy('distancia')
                ->values();

            $primero = $ordenados->get(0);
            $segundo = $ordenados->get(1);

            if (
                $primero !== null
                && $segundo !== null
                && ($segundo['distancia'] - $primero['distancia']) >= self::MARGEN_DESEMPATE_EVENTO_SEG
            ) {
                return $primero['evento'];
            }
        }

        return null;
    }

    private function adquirirLockMariaDb(string $nombreLock, int $timeoutSegundos): bool
    {
        if (! in_array(DB::connection()->getDriverName(), ['mysql', 'mariadb'], true)) {
            return false;
        }

        $row = DB::selectOne('SELECT GET_LOCK(?, ?) AS adquirido', [$nombreLock, $timeoutSegundos]);
        $adquirido = (int) ($row->adquirido ?? 0) === 1;

        if (! $adquirido) {
            throw new RuntimeException('Tiempo de espera agotado al serializar el registro de asistencia.');
        }

        return true;
    }

    private function liberarLockMariaDb(string $nombreLock): void
    {
        if (! in_array(DB::connection()->getDriverName(), ['mysql', 'mariadb'], true)) {
            return;
        }

        DB::selectOne('SELECT RELEASE_LOCK(?) AS liberado', [$nombreLock]);
    }
}
