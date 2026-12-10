<?php

namespace Tests\Feature;

use App\Models\Notificacion;
use App\Models\NotificacionCanal;
use App\Models\User;
use App\Services\BandejaNotificaciones;
use App\Services\PersonasService;
use App\Services\Proveedores\ClienteMensajeriaExterna;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class Modulo8NotificacionesOutboxTest extends TestCase
{
    use RefreshDatabase;

    private function crearUsuario(string $correo, string $rol): User
    {
        $user = new User;
        $user->nombre_completo = 'Usuario '.$rol;
        $user->correo = $correo;
        $user->password = Hash::make('ClavePrueba#2026');
        $user->tipo_usuario = $rol;
        $user->email_verified_at = now();
        $user->save();

        return $user;
    }

    public function test_outbox_entrega_normal_deduplicacion_reintento_temporal_y_revision_humana_en_incierto(): void
    {
        config([
            'notificaciones.enviar_real' => true,
            'notificaciones.telegram.base_url' => 'https://api.telegram.org',
            'notificaciones.telegram.bot_token' => 'token-sintetico-prueba',
            'notificaciones.whatsapp.base_url' => 'https://graph.facebook.com/v20.0',
            'notificaciones.whatsapp.phone_number_id' => '999000111',
            'notificaciones.whatsapp.access_token' => 'wa-token-sintetico',
        ]);

        Http::fake([
            'https://api.telegram.org/*' => Http::sequence()
                ->push(['ok' => true], 200)          // 1. Entrega normal exitosa
                ->push(['error' => 'rate'], 429)     // 2a. Fallo temporal antes de entregar
                ->push(['ok' => true], 200)          // 2b. Reintento exitoso
                ->push(['error' => 'timeout'], 504), // 3. Respuesta incierta (gateway timeout)
        ]);

        $director = $this->crearUsuario('dir.not@cam48.local', 'Director');
        /** @var BandejaNotificaciones $bandeja */
        $bandeja = app(BandejaNotificaciones::class);

        // 1. Entrega normal + deduplicación por clave_idempotencia
        $r1 = $bandeja->encolar(
            tipoEvento: 'asistencia_alumno',
            claveIdempotencia: 'asistencia:1:normal',
            titulo: 'Entrada registrada',
            mensaje: 'Tu hijo ingresó al plantel.',
            canales: [['canal' => 'telegram', 'destinatario' => '100001']],
            actor: $director,
            despacharJob: false,
        );
        $r1Dup = $bandeja->encolar(
            tipoEvento: 'asistencia_alumno',
            claveIdempotencia: 'asistencia:1:normal',
            titulo: 'Entrada registrada',
            mensaje: 'Tu hijo ingresó al plantel.',
            canales: [['canal' => 'telegram', 'destinatario' => '100001']],
            actor: $director,
            despacharJob: false,
        );

        $this->assertTrue($r1['creada']);
        $this->assertFalse($r1Dup['creada']);
        $this->assertSame(1, Notificacion::query()->count());

        $canal1 = $bandeja->procesarCanal($r1['canales_ids'][0]);
        $this->assertSame('enviado', $canal1?->estado);
        $this->assertSame(1, $canal1?->intentos);

        // Procesar de nuevo un canal ya enviado NO reenvía
        $bandeja->procesarCanal($r1['canales_ids'][0]);
        Http::assertSentCount(1);

        // 2. Fallo temporal (429) queda en pendiente y en el segundo intento llega a enviado
        $r2 = $bandeja->encolar(
            tipoEvento: 'convocatoria_evento',
            claveIdempotencia: 'evento:2:reintento',
            titulo: 'Junta escolar',
            mensaje: 'Te esperamos mañana.',
            canales: [['canal' => 'telegram', 'destinatario' => '100002']],
            actor: $director,
            despacharJob: false,
        );

        $canal2Intento1 = $bandeja->procesarCanal($r2['canales_ids'][0]);
        $this->assertSame('pendiente', $canal2Intento1?->estado);
        $this->assertSame(1, $canal2Intento1?->intentos);
        $this->assertSame(429, $canal2Intento1?->codigo_http);

        $canal2Intento2 = $bandeja->procesarCanal($r2['canales_ids'][0]);
        $this->assertSame('enviado', $canal2Intento2?->estado);
        $this->assertSame(2, $canal2Intento2?->intentos);
        Http::assertSentCount(3);

        // 3. Resultado incierto (HTTP 504) pasa a incierto_revision y NO se reenvía automáticamente
        $r3 = $bandeja->encolar(
            tipoEvento: 'aviso_manual',
            claveIdempotencia: 'aviso:3:incierto',
            titulo: 'Aviso urgente',
            mensaje: 'Verificar recepción.',
            canales: [['canal' => 'telegram', 'destinatario' => '100003']],
            actor: $director,
            despacharJob: false,
        );

        $canal3 = $bandeja->procesarCanal($r3['canales_ids'][0]);
        $this->assertSame('incierto_revision', $canal3?->estado);
        $this->assertSame(504, $canal3?->codigo_http);
        Http::assertSentCount(4);

        // Un nuevo disparo automático del worker NO reenvía el estado incierto
        $canal3Despues = $bandeja->procesarCanal($r3['canales_ids'][0]);
        $this->assertSame('incierto_revision', $canal3Despues?->estado);
        Http::assertSentCount(4);

        // 4. Resolución humana explícita vía HTTP por Director
        $this->actingAs($director)
            ->post("/notificaciones/canales/{$canal3->id}/resolver", [
                'decision' => 'confirmado_enviado',
            ])
            ->assertRedirect();

        $this->assertSame('enviado', $canal3->fresh()?->estado);
    }

    public function test_ssrf_guard_y_permisos_de_bandeja_notificaciones_en_modo_simulado(): void
    {
        /** @var ClienteMensajeriaExterna $cliente */
        $cliente = app(ClienteMensajeriaExterna::class);
        $this->assertFalse($cliente->esUrlExternaSegura('http://api.telegram.org'));
        $this->assertFalse($cliente->esUrlExternaSegura('https://127.0.0.1/api'));
        $this->assertFalse($cliente->esUrlExternaSegura('https://[::1]/api'));
        $this->assertFalse($cliente->esUrlExternaSegura('https://[::ffff:127.0.0.1]/api'));
        $this->assertFalse($cliente->esUrlExternaSegura('https://user:pass@api.telegram.org'));
        $this->assertFalse($cliente->esUrlExternaSegura('https://192.168.1.10/api'));
        $this->assertFalse($cliente->esUrlExternaSegura('https://localhost/api'));
        $this->assertTrue($cliente->esUrlExternaSegura('https://api.telegram.org'));

        $director = $this->crearUsuario('dir.not2@cam48.local', 'Director');
        $secretaria = $this->crearUsuario('sec.not2@cam48.local', 'Secretaria');
        $operador = $this->crearUsuario('op.not2@cam48.local', 'Operador');

        /** @var PersonasService $personas */
        $personas = app(PersonasService::class);
        $tutor = $personas->crearTutor([
            'nombre_completo' => 'Tutor Notificaciones',
            'telefono' => '5510102020',
            'telegram_chat_id' => '777888999',
        ], null, $director)['tutor'];

        // En modo simulado (default), Secretaria puede consultar y encolar sin tráfico externo real
        $this->actingAs($secretaria)->get('/notificaciones')->assertOk();
        $this->actingAs($secretaria)->post('/notificaciones', [
            'tutor_id' => $tutor->id,
            'canal' => 'telegram',
            'titulo' => 'Recordatorio simulado',
            'mensaje' => 'Mensaje de prueba en outbox.',
        ])->assertRedirect();

        $this->assertSame(1, NotificacionCanal::query()->where('estado', 'enviado')->count());

        // Operador recibe 403
        $this->flushSession();
        $this->actingAs($operador)->get('/notificaciones')->assertForbidden();
        $this->actingAs($operador)->post('/notificaciones', [
            'tutor_id' => $tutor->id,
            'canal' => 'telegram',
            'titulo' => 'Bloqueado',
            'mensaje' => 'Bloqueado',
        ])->assertForbidden();
    }

    public function test_resolver_rechaza_canales_no_inciertos_con_409_y_procesar_pendientes_no_toca_incierto_revision(): void
    {
        $director = $this->crearUsuario('dir.rev@cam48.local', 'Director');

        /** @var BandejaNotificaciones $bandeja */
        $bandeja = app(BandejaNotificaciones::class);

        $rPendiente = $bandeja->encolar(
            tipoEvento: 'aviso_manual',
            claveIdempotencia: 'pendiente:simulado:1',
            titulo: 'Pendiente simulado',
            mensaje: 'Debe pasar a enviado al procesar cola.',
            canales: [['canal' => 'telegram', 'destinatario' => '5550001']],
            actor: $director,
            despacharJob: false,
        );
        $rIncierto = $bandeja->encolar(
            tipoEvento: 'aviso_manual',
            claveIdempotencia: 'incierto:simulado:2',
            titulo: 'Incierto protegido',
            mensaje: 'No debe reenviarse al procesar pendientes.',
            canales: [['canal' => 'telegram', 'destinatario' => '5550002']],
            actor: $director,
            despacharJob: false,
        );

        $canalPendiente = NotificacionCanal::query()->findOrFail($rPendiente['canales_ids'][0]);
        $canalIncierto = NotificacionCanal::query()->findOrFail($rIncierto['canales_ids'][0]);
        $canalIncierto->update(['estado' => 'incierto_revision', 'intentos' => 1]);

        // Procesar pendientes atiende únicamente al canal pendiente y deja incierto_revision intacto
        $this->actingAs($director)->post('/notificaciones/procesar-pendientes')->assertRedirect();

        $this->assertSame('enviado', $canalPendiente->fresh()?->estado);
        $this->assertSame('incierto_revision', $canalIncierto->fresh()?->estado);
        $this->assertSame(1, $canalIncierto->fresh()?->intentos);

        // Intentar resolver un canal ya enviado devuelve 409 Conflict
        $this->actingAs($director)
            ->postJson("/notificaciones/canales/{$canalPendiente->id}/resolver", [
                'decision' => 'confirmado_enviado',
            ])
            ->assertStatus(409);
    }

    public function test_recupera_reservas_expiradas_y_comando_artisan_procesa_outbox_respetando_backoff(): void
    {
        $director = $this->crearUsuario('dir.sched@cam48.local', 'Director');

        /** @var BandejaNotificaciones $bandeja */
        $bandeja = app(BandejaNotificaciones::class);

        $rAtascado = $bandeja->encolar(
            tipoEvento: 'aviso_manual',
            claveIdempotencia: 'sched:atascado:1',
            titulo: 'Worker caído',
            mensaje: 'Debe liberarse y procesarse.',
            canales: [['canal' => 'telegram', 'destinatario' => '5551001']],
            actor: $director,
            despacharJob: false,
        );
        $rFuturo = $bandeja->encolar(
            tipoEvento: 'aviso_manual',
            claveIdempotencia: 'sched:futuro:2',
            titulo: 'En backoff',
            mensaje: 'Aún no vence su próximo intento.',
            canales: [['canal' => 'telegram', 'destinatario' => '5551002']],
            actor: $director,
            despacharJob: false,
        );
        $rIncierto = $bandeja->encolar(
            tipoEvento: 'aviso_manual',
            claveIdempotencia: 'sched:incierto:3',
            titulo: 'Revisión manual',
            mensaje: 'Nunca debe ser modificado por el scheduler.',
            canales: [['canal' => 'telegram', 'destinatario' => '5551003']],
            actor: $director,
            despacharJob: false,
        );

        $canalAtascado = NotificacionCanal::query()->findOrFail($rAtascado['canales_ids'][0]);
        $canalAtascado->update([
            'estado' => 'enviando',
            'reservado_hasta_utc' => now('UTC')->subMinutes(5),
        ]);

        $canalFuturo = NotificacionCanal::query()->findOrFail($rFuturo['canales_ids'][0]);
        $canalFuturo->update([
            'estado' => 'pendiente',
            'proximo_intento_utc' => now('UTC')->addMinutes(10),
        ]);

        $canalIncierto = NotificacionCanal::query()->findOrFail($rIncierto['canales_ids'][0]);
        $canalIncierto->update([
            'estado' => 'incierto_revision',
            'intentos' => 1,
        ]);

        $this->artisan('notificaciones:procesar-outbox', ['--limite' => 25])
            ->assertSuccessful();

        $this->assertSame('enviado', $canalAtascado->fresh()?->estado);
        $this->assertNull($canalAtascado->fresh()?->reservado_hasta_utc);
        $this->assertSame('pendiente', $canalFuturo->fresh()?->estado);
        $this->assertSame(0, $canalFuturo->fresh()?->intentos);
        $this->assertSame('incierto_revision', $canalIncierto->fresh()?->estado);
        $this->assertSame(1, $canalIncierto->fresh()?->intentos);
    }
}
