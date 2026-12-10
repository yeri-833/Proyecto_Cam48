<?php

namespace Tests\Feature;

use App\Models\Alumno;
use App\Models\ConciliacionPendiente;
use App\Models\Personal;
use App\Models\SujetoAsistencia;
use App\Models\Tutor;
use App\Models\User;
use App\Services\FotoPrivadaService;
use App\Services\PersonasService;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class Modulo2PersonasYVinculosTest extends TestCase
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

    public function test_preserva_ceros_a_la_izquierda_en_matriculas_e_identificadores_de_personal(): void
    {
        $director = $this->crearUsuario('dir.ceros@cam48.local', 'Director');

        // 001 y 1 deben coexistir como matrículas distintas en utf8mb4_nopad_bin
        $this->actingAs($director)->post('/alumnos', [
            'matricula' => '001',
            'nombre' => 'Ana',
            'apellido' => 'Cero Uno',
            'sexo' => 'F',
            'nivel_educativo' => 'Primaria',
            'grado' => '1',
            'grupo' => 'A',
        ])->assertRedirect();

        $this->actingAs($director)->post('/alumnos', [
            'matricula' => '1',
            'nombre' => 'Luis',
            'apellido' => 'Uno Simple',
            'sexo' => 'M',
            'nivel_educativo' => 'Primaria',
            'grado' => '2',
            'grupo' => 'B',
        ])->assertRedirect();

        $alumno001 = Alumno::query()->with('persona', 'sujetoAsistencia')->where('matricula', '001')->first();
        $alumno1 = Alumno::query()->with('persona', 'sujetoAsistencia')->where('matricula', '1')->first();

        $this->assertNotNull($alumno001);
        $this->assertNotNull($alumno1);
        $this->assertNotSame($alumno001->id, $alumno1->id);
        $this->assertSame('001', $alumno001->matricula);
        $this->assertSame('1', $alumno1->matricula);
        $this->assertSame('001', $alumno001->sujetoAsistencia?->identificador_qr);
        $this->assertSame('1', $alumno1->sujetoAsistencia?->identificador_qr);

        // Actualizar 001 no toca a 1
        $this->actingAs($director)->put('/alumnos/001', [
            'nombre' => 'Ana Editada',
            'apellido' => 'Cero Uno',
            'sexo' => 'F',
            'nivel_educativo' => 'Primaria',
            'grado' => '1',
            'grupo' => 'A',
        ])->assertRedirect();

        $this->assertSame('ANA EDITADA', $alumno001->fresh('persona')->persona->nombre);
        $this->assertSame('LUIS', $alumno1->fresh('persona')->persona->nombre);

        // Personal 007 y 7 también coexisten intactos
        $this->actingAs($director)->post('/personal', [
            'identificador_institucional' => '007',
            'nombre_completo' => 'Docente Cero Siete',
            'funcion' => 'Maestra',
        ])->assertRedirect();

        $this->actingAs($director)->post('/personal', [
            'identificador_institucional' => '7',
            'nombre_completo' => 'Docente Siete',
            'funcion' => 'Psicología',
        ])->assertRedirect();

        $this->assertSame(2, Personal::query()->count());
        $this->assertDatabaseHas('sujetos_asistencia', ['tipo_sujeto' => 'Personal', 'identificador_qr' => '007']);
        $this->assertDatabaseHas('sujetos_asistencia', ['tipo_sujeto' => 'Personal', 'identificador_qr' => '7']);
    }

    public function test_dashboard_busca_pagina_y_aplica_permisos_por_perfil_en_alumnos_y_personal(): void
    {
        $director = $this->crearUsuario('dir.padron@cam48.local', 'Director');
        $secretaria = $this->crearUsuario('sec.padron@cam48.local', 'Secretaria');
        $operador = $this->crearUsuario('op.padron@cam48.local', 'Operador');

        // Secretaria puede dar de alta y consultar alumnos en dashboard
        $this->actingAs($secretaria)->post('/alumnos', [
            'matricula' => '004-PRI',
            'nombre' => 'Diego',
            'apellido' => 'Salazar Ruiz',
            'sexo' => 'M',
            'nivel_educativo' => 'Primaria',
        ])->assertRedirect();

        $this->actingAs($secretaria)
            ->get('/dashboard?busqueda=004-PRI')
            ->assertOk()
            ->assertSee('004-PRI')
            ->assertSee('DIEGO SALAZAR RUIZ');

        // Secretaria NO puede acceder a Personal (solo Dirección)
        $this->actingAs($secretaria)->get('/personal')->assertForbidden();
        $this->actingAs($secretaria)->post('/personal', [
            'identificador_institucional' => '099',
            'nombre_completo' => 'No Autorizado',
        ])->assertForbidden();

        // Operador recibe 403 en alumnos, tutores y personal
        $this->flushSession();
        $this->actingAs($operador)->post('/alumnos', [
            'matricula' => '005-PRI',
            'nombre' => 'Bloqueado',
            'apellido' => 'Operador',
        ])->assertForbidden();
        $this->actingAs($operador)->get('/tutores')->assertForbidden();
        $this->actingAs($operador)->get('/personal')->assertForbidden();

        // Director sí accede a Personal
        $this->flushSession();
        $this->actingAs($director)->get('/personal')->assertOk();
    }

    public function test_fotografias_privadas_se_guardan_en_disco_local_y_exigen_autorizacion_por_perfil(): void
    {
        Storage::fake('local');
        Storage::fake('public');

        $director = $this->crearUsuario('dir.foto@cam48.local', 'Director');
        $secretaria = $this->crearUsuario('sec.foto@cam48.local', 'Secretaria');
        $operador = $this->crearUsuario('op.foto@cam48.local', 'Operador');

        $fotoAlumno = UploadedFile::fake()->image('alumno.png', 16, 16);
        $fotoPersonal = UploadedFile::fake()->image('personal.png', 16, 16);

        $this->actingAs($director)->post('/alumnos', [
            'matricula' => '008-PRI',
            'nombre' => 'Sofía',
            'apellido' => 'Foto Privada',
            'foto_perfil' => $fotoAlumno,
        ])->assertRedirect();

        $alumno = Alumno::query()->with('persona')->where('matricula', '008-PRI')->firstOrFail();
        $rutaAlumno = $alumno->persona->foto_perfil;
        $this->assertNotNull($rutaAlumno);
        Storage::disk('local')->assertExists($rutaAlumno);
        $this->assertSame([], Storage::disk('public')->allFiles());

        // Director y Secretaria ven foto de alumno con no-store/nosniff
        $respDir = $this->actingAs($director)->get('/fotos/alumno/008-PRI');
        $respDir->assertOk();
        $this->assertStringContainsString('no-store', (string) $respDir->headers->get('Cache-Control'));
        $this->assertSame('nosniff', $respDir->headers->get('X-Content-Type-Options'));

        $this->flushSession();
        $this->actingAs($secretaria)->get('/fotos/alumno/008-PRI')->assertOk();

        // Operador -> 403; Anónimo -> 302
        $this->flushSession();
        $this->actingAs($operador)->get('/fotos/alumno/008-PRI')->assertForbidden();
        $this->flushSession();
        auth()->logout();
        $this->get('/fotos/alumno/008-PRI')->assertRedirect('/login');

        // Foto de personal: solo Director (Secretaria recibe 403)
        $this->actingAs($director)->post('/personal', [
            'identificador_institucional' => '021',
            'nombre_completo' => 'Personal Privado',
            'foto_perfil' => $fotoPersonal,
        ])->assertRedirect();

        $personal = Personal::query()->where('identificador_institucional', '021')->firstOrFail();
        $this->actingAs($director)->get("/fotos/personal/{$personal->id}")->assertOk();

        $this->flushSession();
        $this->actingAs($secretaria)->get("/fotos/personal/{$personal->id}")->assertForbidden();
    }

    public function test_vinculos_familiares_multiples_historial_contactos_secundarios_y_conciliacion_ambigua(): void
    {
        $director = $this->crearUsuario('dir.vinculos@cam48.local', 'Director');

        $this->actingAs($director)->post('/alumnos', [
            'matricula' => '030-PRI',
            'nombre' => 'Carlos',
            'apellido' => 'Mendoza Díaz',
        ])->assertRedirect();

        $this->actingAs($director)->post('/alumnos', [
            'matricula' => '031-PRE',
            'nombre' => 'Lucía',
            'apellido' => 'Mendoza Díaz',
        ])->assertRedirect();

        // Alta de tutor con alumno inicial y contacto secundario
        $this->actingAs($director)->post('/tutores', [
            'nombre_completo' => 'Marta Díaz López',
            'telefono' => '5522334455',
            'correo' => 'marta@ejemplo.local',
            'parentesco' => 'Madre',
            'matricula_alumno' => '030-PRI',
            'contacto_secundario_nombre' => 'Pedro Mendoza',
            'contacto_secundario_parentesco' => 'Tío',
            'contacto_secundario_telefono' => '5599887766',
        ])->assertRedirect();

        $tutor = Tutor::query()->firstOrFail();

        // Vincular segundo hermano
        $this->actingAs($director)->post("/tutores/{$tutor->id}/vincular-alumno", [
            'matricula_alumno' => '031-PRE',
            'parentesco' => 'Madre',
            'es_tutor_principal' => true,
        ])->assertRedirect();

        $this->assertSame(2, DB::table('alumno_tutor')->where('tutor_id', $tutor->id)->where('activo', true)->count());
        $this->assertSame(2, DB::table('alumno_tutor_historial')->where('tutor_id', $tutor->id)->count());
        $this->assertDatabaseHas('tutor_contactos_secundarios', [
            'tutor_id' => $tutor->id,
            'nombre' => 'PEDRO MENDOZA',
        ]);

        // Desvincular conserva historial
        $this->actingAs($director)->delete("/tutores/{$tutor->id}/desvincular-alumno/031-PRE")->assertRedirect();
        $this->assertDatabaseHas('alumno_tutor_historial', [
            'tutor_id' => $tutor->id,
            'accion' => 'desvinculado',
        ]);

        // Coincidencia ambigua (mismo teléfono, sin CURP) NO fusiona silenciosamente y crea conciliación pendiente
        $this->actingAs($director)->post('/tutores', [
            'nombre_completo' => 'Martha Diaz L.',
            'telefono' => '5522334455',
            'parentesco' => 'Madre',
        ])->assertRedirect();

        $this->assertSame(2, Tutor::query()->count());
        $pendiente = ConciliacionPendiente::query()->where('estado', 'pendiente')->first();
        $this->assertNotNull($pendiente);
        $this->assertSame('Tutor', $pendiente->tipo_entidad);
        $this->assertSame('telefono_compartido', $pendiente->motivo);
    }

    public function test_sujetos_asistencia_exige_exactamente_una_entidad_en_mariadb(): void
    {
        $this->expectException(QueryException::class);

        SujetoAsistencia::query()->create([
            'tipo_sujeto' => 'Alumno',
            'identificador_qr' => 'INVALIDO-SIN-FK',
            'alumno_id' => null,
            'tutor_id' => null,
            'personal_id' => null,
            'activo' => true,
        ]);
    }

    public function test_alumnos_evita_duplicados_consulta_ficha_cambia_estado_sin_fusionar_ambiguos_y_mantiene_coherencia(): void
    {
        $director = $this->crearUsuario('dir.al.full@cam48.local', 'Director');
        $secretaria = $this->crearUsuario('sec.al.full@cam48.local', 'Secretaria');
        $operador = $this->crearUsuario('op.al.full@cam48.local', 'Operador');

        // 1. Alta con ceros iniciales y rechazo estricto de matrícula duplicada
        $this->actingAs($director)->post('/alumnos', [
            'matricula' => '001-DUP',
            'nombre' => 'Mateo',
            'apellido' => 'Campos Solis',
            'sexo' => 'M',
            'nivel_educativo' => 'Primaria',
            'grado' => '2',
            'grupo' => 'A',
        ])->assertRedirect();

        $this->actingAs($director)->post('/alumnos', [
            'matricula' => '001-DUP',
            'nombre' => 'Otro',
            'apellido' => 'Duplicado',
        ])->assertSessionHasErrors('matricula');

        // 2. Coincidencia ambigua de nombre en nuevo alumno NO fusiona personas y registra conciliación pendiente
        $this->actingAs($director)->post('/alumnos', [
            'matricula' => '002-AMB',
            'nombre' => 'Mateo',
            'apellido' => 'Campos Solis',
            'sexo' => 'M',
        ])->assertRedirect();

        $this->assertSame(2, Alumno::query()->count());
        $this->assertDatabaseHas('conciliacion_pendientes', [
            'tipo_entidad' => 'Alumno',
            'motivo' => 'nombre_similar',
            'estado' => 'pendiente',
        ]);

        // 3. Vincular tutor y registrar asistencia hoy para 001-DUP
        $this->actingAs($director)->post('/tutores', [
            'nombre_completo' => 'Laura Solis',
            'telefono' => '5512340001',
            'parentesco' => 'Madre',
            'matricula_alumno' => '001-DUP',
            'es_tutor_principal' => true,
        ])->assertRedirect();

        $this->actingAs($director)->postJson('/asistencias/manual', [
            'tipo_sujeto' => 'Alumno',
            'identificador_qr' => '001-DUP',
        ])->assertOk();

        // 4. Consulta directa de ficha GET /alumnos/001-DUP: Director ve expedientes_count; Secretaria recibe null; Operador 403
        $this->actingAs($director)
            ->getJson('/alumnos/001-DUP')
            ->assertOk()
            ->assertJsonPath('alumno.matricula', '001-DUP')
            ->assertJsonPath('alumno.activo', true)
            ->assertJsonPath('alumno.asistio_hoy', true)
            ->assertJsonPath('alumno.expedientes_count', 0)
            ->assertJsonPath('alumno.tutores.0.nombre_completo', 'LAURA SOLIS');

        $this->flushSession();
        $this->actingAs($secretaria)
            ->getJson('/alumnos/001-DUP')
            ->assertOk()
            ->assertJsonPath('alumno.matricula', '001-DUP')
            ->assertJsonPath('alumno.expedientes_count', null);

        $this->flushSession();
        $this->actingAs($operador)->getJson('/alumnos/001-DUP')->assertForbidden();

        // 5. Cambiar estado a inactivo actualiza filtros en Dashboard y mantiene coherencia con Estadísticas
        $this->flushSession();
        $this->actingAs($director)->put('/alumnos/001-DUP', [
            'nombre' => 'Mateo',
            'apellido' => 'Campos Solis',
            'activo' => false,
        ])->assertRedirect();

        $this->actingAs($director)
            ->get('/dashboard?estado=inactivos')
            ->assertOk()
            ->assertInertia(static fn ($page) => $page
                ->where('filtros.estado', 'inactivos')
                ->where('stats.totalAlumnos', 1)
                ->where('stats.asistenciasHoy', 0)
                ->has('alumnos.data', 1)
                ->where('alumnos.data.0.matricula', '001-DUP')
                ->where('alumnos.data.0.activo', false)
            );

        $this->actingAs($director)
            ->get('/estadisticas')
            ->assertOk()
            ->assertInertia(static fn ($page) => $page
                ->where('kpis.totalAlumnos', 1)
                ->where('kpis.asistenciasHoy', 0)
                ->where('kpis.promedioAsistenciaHoy', 0)
            );
    }

    public function test_dashboard_filtra_por_nivel_asistencia_sin_tutor_y_aisla_personal_en_ultimos_accesos(): void
    {
        $director = $this->crearUsuario('dir.dash.util@cam48.local', 'Director');
        $secretaria = $this->crearUsuario('sec.dash.util@cam48.local', 'Secretaria');

        /** @var PersonasService $personas */
        $personas = app(PersonasService::class);
        $personas->crearAlumno([
            'matricula' => '010-PRI',
            'nombre' => 'Sofía',
            'apellido' => 'Primaria',
            'nivel_educativo' => 'Primaria',
        ], null, $director);
        $personas->crearAlumno([
            'matricula' => '020-SEC',
            'nombre' => 'Diego',
            'apellido' => 'Secundaria',
            'nivel_educativo' => 'Secundaria',
        ], null, $director);
        $personas->crearTutor([
            'nombre_completo' => 'Marta Primaria',
            'telefono' => '5510002000',
            'matricula_alumno' => '010-PRI',
        ], null, $director);
        $personas->crearPersonal([
            'identificador_institucional' => '009',
            'nombre_completo' => 'Docente Privado',
        ], null, $director);

        // Registrar asistencia hoy para 010-PRI (Alumno) y 009 (Personal)
        $this->actingAs($director)->postJson('/asistencias/manual', [
            'tipo_sujeto' => 'Alumno',
            'identificador_qr' => '010-PRI',
        ])->assertOk();
        $this->actingAs($director)->postJson('/asistencias/manual', [
            'tipo_sujeto' => 'Personal',
            'identificador_qr' => '009',
        ])->assertOk();

        // Director: alertas muestran 1 alumno sin tutor, tendencia 50%, y ultimosAccesosHoy incluye Personal (2)
        $this->actingAs($director)
            ->get('/dashboard')
            ->assertOk()
            ->assertInertia(static fn ($page) => $page
                ->where('alertasOperativas.alumnos_sin_tutor', 1)
                ->where('tendenciaAsistencia.porcentaje_hoy', 50)
                ->has('ultimosAccesosHoy', 2)
                ->has('nivelesDisponibles', 2)
            );

        // Filtros por nivel, presentes, pendientes y sin_tutor
        $this->actingAs($director)
            ->get('/dashboard?nivel=Secundaria')
            ->assertOk()
            ->assertInertia(static fn ($page) => $page
                ->has('alumnos.data', 1)
                ->where('alumnos.data.0.matricula', '020-SEC')
            );

        $this->actingAs($director)
            ->get('/dashboard?asistencia=presentes')
            ->assertOk()
            ->assertInertia(static fn ($page) => $page
                ->has('alumnos.data', 1)
                ->where('alumnos.data.0.matricula', '010-PRI')
            );

        $this->actingAs($director)
            ->get('/dashboard?asistencia=pendientes')
            ->assertOk()
            ->assertInertia(static fn ($page) => $page
                ->has('alumnos.data', 1)
                ->where('alumnos.data.0.matricula', '020-SEC')
            );

        $this->actingAs($director)
            ->get('/dashboard?asistencia=sin_tutor')
            ->assertOk()
            ->assertInertia(static fn ($page) => $page
                ->has('alumnos.data', 1)
                ->where('alumnos.data.0.matricula', '020-SEC')
            );

        // Secretaría NO ve el acceso de Personal en ultimosAccesosHoy (solo 1 registro de Alumno)
        $this->flushSession();
        $this->actingAs($secretaria)
            ->get('/dashboard')
            ->assertOk()
            ->assertInertia(static fn ($page) => $page
                ->has('ultimosAccesosHoy', 1)
                ->where('ultimosAccesosHoy.0.rol', 'Alumno')
            );
    }

    public function test_foto_privada_elimina_metadatos_exif_y_redimensiona_imagenes_grandes(): void
    {
        Storage::fake('local');

        $gd = imagecreatetruecolor(1200, 900);
        $this->assertNotFalse($gd);
        $azul = imagecolorallocate($gd, 14, 165, 233);
        $this->assertNotFalse($azul);
        imagefill($gd, 0, 0, $azul);

        ob_start();
        imagejpeg($gd, null, 90);
        $jpegOriginal = (string) ob_get_clean();
        imagedestroy($gd);

        // Inyectar segmento JPEG COM simulando metadatos sensibles/GPS tras el marcador SOI (FFD8)
        $payloadSensible = 'GPS_CAM48_PRIVADO_EXIF_LAT_18_00';
        $segmentoCom = "\xFF\xFE".pack('n', strlen($payloadSensible) + 2).$payloadSensible;
        $jpegConMetadatos = substr($jpegOriginal, 0, 2).$segmentoCom.substr($jpegOriginal, 2);

        $this->assertStringContainsString($payloadSensible, $jpegConMetadatos);

        $tmpPath = tempnam(sys_get_temp_dir(), 'cam48_foto_');
        $this->assertNotFalse($tmpPath);
        file_put_contents($tmpPath, $jpegConMetadatos);

        try {
            $archivo = new UploadedFile($tmpPath, 'camara_movil.jpg', 'image/jpeg', null, true);
            /** @var FotoPrivadaService $servicio */
            $servicio = app(FotoPrivadaService::class);
            $rutaRelativa = $servicio->guardar($archivo, 'alumnos');

            Storage::disk('local')->assertExists($rutaRelativa);
            $contenidoGuardado = Storage::disk('local')->get($rutaRelativa);
            $this->assertIsString($contenidoGuardado);
            $this->assertStringNotContainsString($payloadSensible, $contenidoGuardado);

            $info = getimagesizefromstring($contenidoGuardado);
            $this->assertIsArray($info);
            $this->assertSame(800, $info[0]);
            $this->assertSame(600, $info[1]);
        } finally {
            @unlink($tmpPath);
        }
    }
}
