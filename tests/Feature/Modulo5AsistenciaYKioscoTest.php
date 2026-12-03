<?php

namespace Tests\Feature;

use App\Models\Asistencia;
use App\Models\Evento;
use App\Models\EventoConvocatoria;
use App\Models\SujetoAsistencia;
use App\Models\User;
use App\Services\FirmaQr;
use App\Services\KioscoLockService;
use App\Services\PersonasService;
use App\Services\RegistroAsistencias;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class Modulo5AsistenciaYKioscoTest extends TestCase
{
    use RefreshDatabase;

    private function crearUsuario(string $correo, string $rol, string $clave = 'ClavePrueba#2026'): User
    {
        $user = new User;
        $user->nombre_completo = 'Usuario '.$rol;
        $user->correo = $correo;
        $user->password = Hash::make($clave);
        $user->tipo_usuario = $rol;
        $user->email_verified_at = now();
        $user->save();

        return $user;
    }

    public function test_servicio_unico_qr_y_manual_aplica_enfriamiento_5_min_cambio_de_dia_escolar_y_kpis_reales(): void
    {
        $director = $this->crearUsuario('dir.asist@cam48.local', 'Director', 'Director#2026');
        $operador = $this->crearUsuario('op.asist@cam48.local', 'Operador', 'Operador#2026');

        /** @var PersonasService $personas */
        $personas = app(PersonasService::class);
        $personas->crearAlumno(['matricula' => '001-PRI', 'nombre' => 'Mateo', 'apellido' => 'Uno'], null, $director);
        $personas->crearAlumno(['matricula' => '002-PRI', 'nombre' => 'Sofía', 'apellido' => 'Dos'], null, $director);

        /** @var FirmaQr $firmaQr */
        $firmaQr = app(FirmaQr::class);
        $payloadAlumno = json_encode($firmaQr->payloadCredencial('001-PRI', 'Alumno'), JSON_THROW_ON_ERROR);

        // 1. Escaneo QR por Operador registra asistencia única
        $this->actingAs($operador)
            ->postJson('/kiosco/procesar-qr', ['qr_data' => $payloadAlumno])
            ->assertOk()
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('estado', 'registrada');

        $this->assertSame(1, Asistencia::query()->count());

        // 2. Intento inmediato por vía manual (Director) sobre el mismo alumno cae en enfriamiento (0 duplicados)
        $this->flushSession();
        $this->actingAs($director)
            ->postJson('/asistencias/manual', [
                'tipo_sujeto' => 'Alumno',
                'identificador_qr' => '001-PRI',
            ])
            ->assertOk()
            ->assertJsonPath('status', 'warning')
            ->assertJsonPath('estado', 'duplicado');

        $this->assertSame(1, Asistencia::query()->count());

        // 3. Dashboard refleja KPIs reales: 2 alumnos activos, 1 asistencia hoy, 1 pendiente hoy
        $this->actingAs($director)
            ->get('/dashboard')
            ->assertOk()
            ->assertInertia(static fn ($page) => $page
                ->where('stats.totalAlumnos', 2)
                ->where('stats.asistenciasHoy', 1)
                ->where('stats.pendientes', 1)
            );

        // 4. Firma adulterada es rechazada con 422 sin escribir en asistencias
        $this->postJson('/kiosco/procesar-qr', [
            'qr_data' => json_encode(['id' => '002-PRI', 'rol' => 'Alumno', 'signature' => str_repeat('a', 64)], JSON_THROW_ON_ERROR),
        ])->assertStatus(422)->assertJsonPath('status', 'error');

        $this->assertSame(1, Asistencia::query()->count());

        // 5. Cambio de día escolar (America/Mexico_City: 23:58 vs 00:01 del día siguiente) sí permite nuevo registro
        /** @var RegistroAsistencias $servicio */
        $servicio = app(RegistroAsistencias::class);
        $sujeto2 = SujetoAsistencia::query()->where('tipo_sujeto', 'Alumno')->where('identificador_qr', '002-PRI')->firstOrFail();

        $antesMedianocheLocal = CarbonImmutable::parse('2026-10-15 23:58:00', RegistroAsistencias::ZONA_ESCOLAR)->utc();
        $despuesMedianocheLocal = CarbonImmutable::parse('2026-10-16 00:01:00', RegistroAsistencias::ZONA_ESCOLAR)->utc();

        $r1 = $servicio->registrarManual($sujeto2, null, $director, 'Noche', null, $antesMedianocheLocal);
        $r2 = $servicio->registrarManual($sujeto2, null, $director, 'Nuevo día', null, $despuesMedianocheLocal);

        $this->assertTrue($r1['ok']);
        $this->assertTrue($r2['ok']);
        $this->assertSame('2026-10-15', $r1['asistencia']->fecha_escolar);
        $this->assertSame('2026-10-16', $r2['asistencia']->fecha_escolar);
    }

    public function test_asistencia_de_tutor_en_evento_actualiza_convocatoria_y_personal_docente_qr_funciona(): void
    {
        $director = $this->crearUsuario('dir.ev.qr@cam48.local', 'Director');
        /** @var PersonasService $personas */
        $personas = app(PersonasService::class);
        $alumno = $personas->crearAlumno(['matricula' => '003-PRI', 'nombre' => 'Leo', 'apellido' => 'Evento'], null, $director)['alumno'];
        $tutor = $personas->crearTutor(['nombre_completo' => 'Rosa Evento', 'telefono' => '5511112222', 'matricula_alumno' => '003-PRI'], null, $director)['tutor'];
        $personas->crearPersonal(['identificador_institucional' => '007', 'nombre_completo' => 'Maestra Legacy'], null, $director);

        $evento = Evento::query()->create([
            'nombre_evento' => 'Junta General',
            'fecha_hora' => now()->addHour(),
            'ubicacion' => 'Patio',
            'estado' => 'programado',
        ]);
        EventoConvocatoria::query()->create([
            'evento_id' => $evento->id,
            'tutor_id' => $tutor->id,
            'alumno_id' => $alumno->id,
            'asistio' => false,
        ]);

        /** @var FirmaQr $firmaQr */
        $firmaQr = app(FirmaQr::class);
        $qrTutor = json_encode($firmaQr->payloadCredencial((string) $tutor->id, 'Tutor'), JSON_THROW_ON_ERROR);
        $qrPersonalLegacy = json_encode($firmaQr->payloadCredencial('007', 'Docente'), JSON_THROW_ON_ERROR);

        $this->actingAs($director)->postJson('/kiosco/procesar-qr', [
            'qr_data' => $qrTutor,
            'evento_id' => $evento->id,
        ])->assertOk()->assertJsonPath('status', 'success');

        $this->assertDatabaseHas('evento_convocatorias', [
            'evento_id' => $evento->id,
            'tutor_id' => $tutor->id,
            'asistio' => 1,
        ]);

        // Credencial histórica de Personal con rol 'Docente' y cero inicial '007'
        $this->actingAs($director)->postJson('/kiosco/procesar-qr', [
            'qr_data' => $qrPersonalLegacy,
        ])->assertOk()->assertJsonPath('rol', 'Personal');
    }

    public function test_bloqueo_ecc_de_kiosco_impide_salida_en_servidor_y_limita_intentos_de_desbloqueo(): void
    {
        $director = $this->crearUsuario('dir.lock@cam48.local', 'Director', 'Director#2026');
        $director->forceFill(['remember_token' => 'token-recordar-previo'])->save();

        // 1. Activar bloqueo de kiosco
        $respLock = $this->actingAs($director)->post('/kiosco/bloquear');
        $respLock->assertRedirect('/kiosco');
        $respLock->assertCookie(KioscoLockService::COOKIE_NAME);

        // remember_token fue revocado en MariaDB
        $this->assertNull($director->fresh()->remember_token);

        // 2. Navegar a Dashboard o intentar salir/logout está BLOQUEADO en servidor (303 GET / 423 JSON/POST)
        $this->actingAs($director)->get('/dashboard')->assertStatus(303)->assertRedirect('/kiosco');
        $this->actingAs($director)->get('/register')->assertStatus(303)->assertRedirect('/kiosco');
        $this->actingAs($director)->post('/logout')->assertStatus(423);
        $this->actingAs($director)->getJson('/dashboard')->assertStatus(423);

        // 3. 5 intentos fallidos de desbloqueo activan límite 429 con Retry-After
        for ($i = 1; $i <= 5; $i++) {
            $this->actingAs($director)->postJson('/kiosco/desbloquear', [
                'password' => 'ClaveIncorrecta#'.$i,
            ])->assertStatus(422);
        }

        $resp429 = $this->actingAs($director)->postJson('/kiosco/desbloquear', [
            'password' => 'Director#2026',
        ]);
        $resp429->assertStatus(429);
        $this->assertTrue($resp429->headers->has('Retry-After'));

        // 4. Con usuario distinto (o una vez limpia la ventana), contraseña válida desbloquea y restaura /dashboard
        $director2 = $this->crearUsuario('dir2.lock@cam48.local', 'Director', 'Director2#2026');
        $this->flushSession();
        $this->actingAs($director2)->post('/kiosco/bloquear')->assertRedirect('/kiosco');
        $this->actingAs($director2)->get('/dashboard')->assertStatus(303);

        $this->actingAs($director2)->post('/kiosco/desbloquear', [
            'password' => 'Director2#2026',
        ])->assertRedirect('/dashboard');

        $this->actingAs($director2)->get('/dashboard')->assertOk();
    }

    public function test_kiosco_rechaza_persona_inactiva_perfil_no_autorizado_y_valida_enfriamiento_exacto_de_5_minutos(): void
    {
        $director = $this->crearUsuario('dir.edge@cam48.local', 'Director', 'Director#2026');
        $secretaria = $this->crearUsuario('sec.edge@cam48.local', 'Secretaria', 'Secretaria#2026');
        $operador = $this->crearUsuario('op.edge@cam48.local', 'Operador', 'Operador#2026');

        /** @var PersonasService $personas */
        $personas = app(PersonasService::class);
        $alumnoInactivo = $personas->crearAlumno([
            'matricula' => '009-INA',
            'nombre' => 'Alumno',
            'apellido' => 'Inactivo',
        ], null, $director)['alumno'];

        $personas->actualizarAlumno($alumnoInactivo, [
            'nombre' => 'Alumno',
            'apellido' => 'Inactivo',
            'activo' => false,
        ], null, $director);

        $alumnoActivo = $personas->crearAlumno([
            'matricula' => '008-USB',
            'nombre' => 'Alumno',
            'apellido' => 'Lector USB',
        ], null, $director)['alumno'];

        /** @var FirmaQr $firmaQr */
        $firmaQr = app(FirmaQr::class);
        $qrInactivo = json_encode($firmaQr->payloadCredencial('009-INA', 'Alumno'), JSON_THROW_ON_ERROR);
        $qrActivo = json_encode($firmaQr->payloadCredencial('008-USB', 'Alumno'), JSON_THROW_ON_ERROR);

        // 1. Persona inactiva es rechazada con 422 y codigo=inactivo sin registrar asistencia
        $this->actingAs($operador)
            ->postJson('/kiosco/procesar-qr', ['qr_data' => $qrInactivo, 'modo' => 'USB'])
            ->assertStatus(422)
            ->assertJsonPath('status', 'error')
            ->assertJsonPath('codigo', 'inactivo');

        $this->assertSame(0, Asistencia::query()->count());

        // 2. Perfil Secretaria no tiene autorización para kiosco ni procesar QR (403)
        $this->flushSession();
        $this->actingAs($secretaria)->get('/kiosco')->assertForbidden();
        $this->actingAs($secretaria)->postJson('/kiosco/procesar-qr', ['qr_data' => $qrActivo])->assertForbidden();
        $this->actingAs($secretaria)->post('/kiosco/bloquear')->assertForbidden();
        $this->actingAs($secretaria)->post('/kiosco/desbloquear', ['password' => 'Secretaria#2026'])->assertForbidden();

        // 3. Regla exacta de 5 minutos (299s bloquea como duplicado; 300s permite nuevo registro) + modo USB
        /** @var RegistroAsistencias $servicio */
        $servicio = app(RegistroAsistencias::class);
        $baseLocal = CarbonImmutable::parse('2026-11-10 08:00:00', RegistroAsistencias::ZONA_ESCOLAR)->utc();

        $r1 = $servicio->registrarDesdeQr($qrActivo, null, $operador, null, $baseLocal, 'USB');
        $r2 = $servicio->registrarDesdeQr($qrActivo, null, $operador, null, $baseLocal->addSeconds(299), 'USB');
        $r3 = $servicio->registrarDesdeQr($qrActivo, null, $operador, null, $baseLocal->addSeconds(300), 'USB');

        $this->assertTrue($r1['ok']);
        $this->assertSame('USB', $r1['asistencia']->modo_registro);
        $this->assertFalse($r2['ok']);
        $this->assertSame('duplicado', $r2['estado']);
        $this->assertTrue($r3['ok']);
        $this->assertSame(2, Asistencia::query()->where('sujeto_id', $alumnoActivo->sujetoAsistencia?->id)->count());
    }

    public function test_asistencia_manual_es_exclusiva_de_director_y_operador_no_recibe_catalogo_manual_en_kiosco(): void
    {
        $director = $this->crearUsuario('dir.man@cam48.local', 'Director', 'Director#2026');
        $secretaria = $this->crearUsuario('sec.man@cam48.local', 'Secretaria', 'Secretaria#2026');
        $operador = $this->crearUsuario('op.man@cam48.local', 'Operador', 'Operador#2026');

        /** @var PersonasService $personas */
        $personas = app(PersonasService::class);
        $personas->crearAlumno([
            'matricula' => '001-MAN',
            'nombre' => 'Mateo',
            'apellido' => 'Manual Solo Admin',
        ], null, $director);

        /** @var FirmaQr $firmaQr */
        $firmaQr = app(FirmaQr::class);
        $qrAlumno = json_encode($firmaQr->payloadCredencial('001-MAN', 'Alumno'), JSON_THROW_ON_ERROR);

        // 1. Director sí ve permiso manual en /dashboard y /kiosco, recibe sujetosManual y puede registrar manual
        $this->actingAs($director)
            ->get('/dashboard')
            ->assertOk()
            ->assertInertia(static fn ($page) => $page->where('permisosPerfil.asistencia_manual', true));

        $this->actingAs($director)
            ->get('/kiosco')
            ->assertOk()
            ->assertInertia(static fn ($page) => $page
                ->where('esOperador', false)
                ->where('permisosPerfil.asistencia_manual', true)
                ->has('sujetosManual', 1)
                ->where('sujetosManual.0.identificador_qr', '001-MAN')
                ->where('sujetosManual.0.asistio_hoy', false)
                ->where('sujetosManual.0.en_enfriamiento', false)
                ->where('resumenHoy.alumnos_total', 1)
                ->where('resumenHoy.alumnos_presentes', 0)
                ->where('resumenHoy.alumnos_pendientes', 1)
            );

        // 2. Secretaría NO tiene permiso manual en Dashboard ni en POST /asistencias/manual (403)
        $this->flushSession();
        $this->actingAs($secretaria)
            ->get('/dashboard')
            ->assertOk()
            ->assertInertia(static fn ($page) => $page->where('permisosPerfil.asistencia_manual', false));

        $this->actingAs($secretaria)
            ->postJson('/asistencias/manual', [
                'tipo_sujeto' => 'Alumno',
                'identificador_qr' => '001-MAN',
            ])
            ->assertForbidden();

        // 3. Operador entra a /kiosco en terminal exclusiva (esOperador=true), sin catálogo manual ni lista de nombres
        $this->flushSession();
        $this->actingAs($operador)
            ->postJson('/kiosco/procesar-qr', ['qr_data' => $qrAlumno, 'modo' => 'USB'])
            ->assertOk()
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('identificador', '001-MAN')
            ->assertJsonPath('foto_url', null);

        $this->actingAs($operador)
            ->get('/kiosco')
            ->assertOk()
            ->assertInertia(static fn ($page) => $page
                ->where('esOperador', true)
                ->where('permisosPerfil.asistencia_manual', false)
                ->where('totalHoy', 1)
                ->where('resumenHoy', null)
                ->has('sujetosManual', 0)
                ->has('ultimosRegistros', 0)
            );

        $this->actingAs($operador)
            ->postJson('/asistencias/manual', [
                'tipo_sujeto' => 'Alumno',
                'identificador_qr' => '001-MAN',
            ])
            ->assertForbidden();

        // 4. Director sí ve ultimosRegistros (1) y puede invocar POST /asistencias/manual (duplicado por 5 min)
        $this->flushSession();
        $this->actingAs($director)
            ->get('/kiosco')
            ->assertOk()
            ->assertInertia(static fn ($page) => $page
                ->where('esOperador', false)
                ->where('totalHoy', 1)
                ->where('resumenHoy.alumnos_presentes', 1)
                ->where('resumenHoy.alumnos_pendientes', 0)
                ->where('sujetosManual.0.asistio_hoy', true)
                ->where('sujetosManual.0.en_enfriamiento', true)
                ->has('ultimosRegistros', 1)
            );

        $this->actingAs($director)
            ->postJson('/asistencias/manual', [
                'tipo_sujeto' => 'Alumno',
                'identificador_qr' => '001-MAN',
                'notas' => 'Respaldo administrativo',
            ])
            ->assertOk()
            ->assertJsonPath('status', 'warning')
            ->assertJsonPath('estado', 'duplicado');
    }

    public function test_escaneo_qr_de_tutor_vincula_automaticamente_la_junta_sin_seleccion_manual(): void
    {
        $director = $this->crearUsuario('dir.auto@cam48.local', 'Director', 'Director#2026');
        $operador = $this->crearUsuario('op.auto@cam48.local', 'Operador', 'Operador#2026');

        /** @var PersonasService $personas */
        $personas = app(PersonasService::class);
        $alumnoA = $personas->crearAlumno(['matricula' => '101-AUT', 'nombre' => 'Ana', 'apellido' => 'Primaria'], null, $director)['alumno'];
        $tutorA = $personas->crearTutor(['nombre_completo' => 'Elena Primaria', 'telefono' => '5511001100', 'matricula_alumno' => '101-AUT'], null, $director)['tutor'];

        $alumnoB = $personas->crearAlumno(['matricula' => '102-AUT', 'nombre' => 'Luis', 'apellido' => 'Secundaria'], null, $director)['alumno'];
        $tutorB = $personas->crearTutor(['nombre_completo' => 'Roberto Secundaria', 'telefono' => '5522002200', 'matricula_alumno' => '102-AUT'], null, $director)['tutor'];

        $tutorAbierto = $personas->crearTutor(['nombre_completo' => 'Sofía Abierta', 'telefono' => '5533003300'], null, $director)['tutor'];

        /** @var FirmaQr $firmaQr */
        $firmaQr = app(FirmaQr::class);
        $qrTutorA = json_encode($firmaQr->payloadCredencial((string) $tutorA->id, 'Tutor'), JSON_THROW_ON_ERROR);
        $qrTutorB = json_encode($firmaQr->payloadCredencial((string) $tutorB->id, 'Tutor'), JSON_THROW_ON_ERROR);
        $qrTutorAbierto = json_encode($firmaQr->payloadCredencial((string) $tutorAbierto->id, 'Tutor'), JSON_THROW_ON_ERROR);
        $qrAlumnoA = json_encode($firmaQr->payloadCredencial('101-AUT', 'Alumno'), JSON_THROW_ON_ERROR);

        $ahoraLocal = CarbonImmutable::now(RegistroAsistencias::ZONA_ESCOLAR);
        $fechaHoyUtc = $ahoraLocal->setTime(11, 0)->utc();

        // Dos juntas activas HOY para familias distintas + una junta cancelada que nunca debe autoasignarse
        $juntaPrimaria = Evento::query()->create([
            'nombre_evento' => 'Junta Primaria Automática',
            'fecha_hora' => $fechaHoyUtc,
            'ubicacion' => 'Aula 1',
            'estado' => 'programado',
        ]);
        $juntaSecundaria = Evento::query()->create([
            'nombre_evento' => 'Junta Secundaria Automática',
            'fecha_hora' => $fechaHoyUtc,
            'ubicacion' => 'Aula 2',
            'estado' => 'programado',
        ]);
        $juntaCancelada = Evento::query()->create([
            'nombre_evento' => 'Junta Cancelada Hoy',
            'fecha_hora' => $fechaHoyUtc,
            'ubicacion' => 'Patio',
            'estado' => 'cancelado',
        ]);

        EventoConvocatoria::query()->create([
            'evento_id' => $juntaPrimaria->id,
            'tutor_id' => $tutorA->id,
            'alumno_id' => $alumnoA->id,
            'asistio' => false,
        ]);
        EventoConvocatoria::query()->create([
            'evento_id' => $juntaSecundaria->id,
            'tutor_id' => $tutorB->id,
            'alumno_id' => $alumnoB->id,
            'asistio' => false,
        ]);
        EventoConvocatoria::query()->create([
            'evento_id' => $juntaCancelada->id,
            'tutor_id' => $tutorAbierto->id,
            'alumno_id' => null,
            'asistio' => false,
        ]);

        // 1. Operador ve /kiosco con eventosHoy solo lectura y SIN eventosDisponibles para selección manual
        $this->actingAs($operador)
            ->get('/kiosco')
            ->assertOk()
            ->assertInertia(static fn ($page) => $page
                ->where('esOperador', true)
                ->has('eventosHoy', 2)
                ->has('eventosDisponibles', 0)
            );

        // 2. Operador escanea QR de Tutor A SIN evento_id (e incluso si un cliente enviara evento_id alterado, el servidor lo ignora)
        $this->actingAs($operador)
            ->postJson('/kiosco/procesar-qr', [
                'qr_data' => $qrTutorA,
                'evento_id' => $juntaSecundaria->id,
                'modo' => 'USB',
            ])
            ->assertOk()
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('evento_id', $juntaPrimaria->id)
            ->assertJsonPath('evento_nombre', 'Junta Primaria Automática')
            ->assertJsonPath('asignacion_automatica_evento', true);

        $this->assertDatabaseHas('evento_convocatorias', [
            'evento_id' => $juntaPrimaria->id,
            'tutor_id' => $tutorA->id,
            'asistio' => 1,
        ]);

        // 3. Operador escanea QR de Tutor B sin evento_id => se enruta automáticamente a Junta Secundaria
        $this->actingAs($operador)
            ->postJson('/kiosco/procesar-qr', [
                'qr_data' => $qrTutorB,
                'modo' => 'QR',
            ])
            ->assertOk()
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('evento_id', $juntaSecundaria->id)
            ->assertJsonPath('evento_nombre', 'Junta Secundaria Automática')
            ->assertJsonPath('asignacion_automatica_evento', true);

        $this->assertDatabaseHas('evento_convocatorias', [
            'evento_id' => $juntaSecundaria->id,
            'tutor_id' => $tutorB->id,
            'asistio' => 1,
        ]);

        // 4. Tutor solo convocado a una junta CANCELADA hoy NO se autoasigna (evento_id = null)
        $this->actingAs($operador)
            ->postJson('/kiosco/procesar-qr', ['qr_data' => $qrTutorAbierto, 'modo' => 'USB'])
            ->assertOk()
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('evento_id', null)
            ->assertJsonPath('asignacion_automatica_evento', false);

        // 5. Un Alumno escaneando el día de juntas NUNCA se autoasigna a la junta de padres
        $this->actingAs($operador)
            ->postJson('/kiosco/procesar-qr', ['qr_data' => $qrAlumnoA, 'modo' => 'USB'])
            ->assertOk()
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('evento_id', null)
            ->assertJsonPath('asignacion_automatica_evento', false);

        // 6. Mismo tutor convocado a 2 juntas el mismo día escolar en distintos horarios (09:00 y 13:00): desempate por ventana horaria
        /** @var RegistroAsistencias $servicio */
        $servicio = app(RegistroAsistencias::class);
        $juntaManana = Evento::query()->create([
            'nombre_evento' => 'Junta Matutina 09:00',
            'fecha_hora' => CarbonImmutable::parse('2026-11-20 09:00:00', RegistroAsistencias::ZONA_ESCOLAR)->utc(),
            'estado' => 'programado',
        ]);
        $juntaTarde = Evento::query()->create([
            'nombre_evento' => 'Junta Vespertina 13:00',
            'fecha_hora' => CarbonImmutable::parse('2026-11-20 13:00:00', RegistroAsistencias::ZONA_ESCOLAR)->utc(),
            'estado' => 'programado',
        ]);
        EventoConvocatoria::query()->create(['evento_id' => $juntaManana->id, 'tutor_id' => $tutorA->id, 'asistio' => false]);
        EventoConvocatoria::query()->create(['evento_id' => $juntaTarde->id, 'tutor_id' => $tutorA->id, 'asistio' => false]);

        $scanManana = $servicio->registrarDesdeQr(
            $qrTutorA,
            null,
            $operador,
            null,
            CarbonImmutable::parse('2026-11-20 08:55:00', RegistroAsistencias::ZONA_ESCOLAR)->utc(),
            'USB',
        );
        $this->assertTrue($scanManana['ok']);
        $this->assertSame($juntaManana->id, $scanManana['evento_id']);
        $this->assertTrue($scanManana['asignacion_automatica_evento']);

        $scanTarde = $servicio->registrarDesdeQr(
            $qrTutorA,
            null,
            $operador,
            null,
            CarbonImmutable::parse('2026-11-20 12:50:00', RegistroAsistencias::ZONA_ESCOLAR)->utc(),
            'USB',
        );
        $this->assertTrue($scanTarde['ok']);
        $this->assertSame($juntaTarde->id, $scanTarde['evento_id']);
        $this->assertTrue($scanTarde['asignacion_automatica_evento']);

        $this->assertDatabaseHas('evento_convocatorias', ['evento_id' => $juntaManana->id, 'tutor_id' => $tutorA->id, 'asistio' => 1]);
        $this->assertDatabaseHas('evento_convocatorias', ['evento_id' => $juntaTarde->id, 'tutor_id' => $tutorA->id, 'asistio' => 1]);

        // 7. Evento abierto único en otra fecha (0 convocatorias explícitas) autoasigna al tutor que escanea ese día
        $juntaAbierta = Evento::query()->create([
            'nombre_evento' => 'Asamblea Abierta de Padres',
            'fecha_hora' => CarbonImmutable::parse('2026-11-25 10:00:00', RegistroAsistencias::ZONA_ESCOLAR)->utc(),
            'estado' => 'programado',
        ]);

        $scanAbierto = $servicio->registrarDesdeQr(
            $qrTutorAbierto,
            null,
            $operador,
            null,
            CarbonImmutable::parse('2026-11-25 09:50:00', RegistroAsistencias::ZONA_ESCOLAR)->utc(),
            'QR',
        );
        $this->assertTrue($scanAbierto['ok']);
        $this->assertSame($juntaAbierta->id, $scanAbierto['evento_id']);
        $this->assertTrue($scanAbierto['asignacion_automatica_evento']);
    }
}
