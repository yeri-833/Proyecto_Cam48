<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\FirmaQr;
use App\Services\PersonasService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class Modulo3CredencialesQrTest extends TestCase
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

    public function test_credenciales_emiten_firmas_compatibles_y_aislan_personal_de_secretaria(): void
    {
        $director = $this->crearUsuario('dir.cred@cam48.local', 'Director');
        $secretaria = $this->crearUsuario('sec.cred@cam48.local', 'Secretaria');
        $operador = $this->crearUsuario('op.cred@cam48.local', 'Operador');

        /** @var PersonasService $personas */
        $personas = app(PersonasService::class);
        $personas->crearAlumno([
            'matricula' => '001-PRI',
            'nombre' => 'Mateo',
            'apellido' => 'Prueba QR',
        ], null, $director);
        $personas->crearTutor([
            'nombre_completo' => 'Elena Tutora QR',
            'telefono' => '5511223344',
            'matricula_alumno' => '001-PRI',
        ], null, $director);
        $personas->crearPersonal([
            'identificador_institucional' => '007',
            'nombre_completo' => 'Patricia Personal Privado',
            'funcion' => 'Docente',
        ], null, $director);

        /** @var FirmaQr $firmaQr */
        $firmaQr = app(FirmaQr::class);
        $firmaAlumnoEsperada = $firmaQr->firmar('001-PRI', 'Alumno');
        $firmaPersonalEsperada = $firmaQr->firmar('007', 'Docente');

        // Director recibe Alumnos, Tutores y Personal con sus firmas exactas
        $this->actingAs($director)
            ->get('/credenciales')
            ->assertOk()
            ->assertSee('001-PRI')
            ->assertSee($firmaAlumnoEsperada)
            ->assertSee('ELENA TUTORA QR')
            ->assertSee('PATRICIA PERSONAL PRIVADO')
            ->assertSee($firmaPersonalEsperada);

        // Secretaria recibe Alumnos y Tutores, pero NUNCA Personal
        $this->flushSession();
        $this->actingAs($secretaria)
            ->get('/credenciales?filtro=personal')
            ->assertOk()
            ->assertSee('001-PRI')
            ->assertSee('ELENA TUTORA QR')
            ->assertDontSee('PATRICIA PERSONAL PRIVADO')
            ->assertDontSee($firmaPersonalEsperada);

        // Operador recibe 403 y anónimo recibe 302
        $this->flushSession();
        $this->actingAs($operador)->get('/credenciales')->assertForbidden();

        $this->flushSession();
        auth()->logout();
        $this->get('/credenciales')->assertRedirect('/login');
    }

    public function test_regeneracion_de_credencial_respeta_permisos_ceros_iniciales_sin_secretos_ni_pii_y_rechaza_inactivos(): void
    {
        $director = $this->crearUsuario('dir.regen@cam48.local', 'Director');
        $secretaria = $this->crearUsuario('sec.regen@cam48.local', 'Secretaria');
        $operador = $this->crearUsuario('op.regen@cam48.local', 'Operador');

        /** @var PersonasService $personas */
        $personas = app(PersonasService::class);
        $alumno = $personas->crearAlumno([
            'matricula' => '001-PRI',
            'nombre' => 'Mateo',
            'apellido' => 'Cero Inicial',
            'curp' => 'LORM150312HVZLRN01',
            'discapacidad' => 'Dato Clínico Privado',
        ], null, $director)['alumno'];

        $personas->crearPersonal([
            'identificador_institucional' => '007',
            'nombre_completo' => 'Docente Cero Siete',
            'funcion' => 'Psicología',
        ], null, $director);

        /** @var FirmaQr $firmaQr */
        $firmaQr = app(FirmaQr::class);

        // 1. Director regenera credencial de Alumno: conserva ceros iniciales, sin APP_KEY ni PII innecesaria
        $respAlumno = $this->actingAs($director)->postJson('/credenciales/regenerar', [
            'rol' => 'Alumno',
            'id' => '001-PRI',
        ]);
        $respAlumno->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('credencial.id', '001-PRI')
            ->assertJsonPath('credencial.rol', 'Alumno')
            ->assertJsonPath('credencial.signature', $firmaQr->firmar('001-PRI', 'Alumno'));

        $cuerpoAlumno = (string) $respAlumno->getContent();
        $this->assertStringNotContainsString((string) config('app.key'), $cuerpoAlumno);
        $this->assertStringNotContainsString('LORM150312HVZLRN01', $cuerpoAlumno);
        $this->assertStringNotContainsString('Dato Clínico Privado', $cuerpoAlumno);

        $this->assertDatabaseHas('auditoria', [
            'accion' => 'credencial.regenerada',
            'referencia_interna' => 'Alumno:001-PRI',
        ]);

        // 2. Director regenera Personal ('007'): emite rol legacy 'Docente' escaneable en /kiosco/procesar-qr
        $respPersonal = $this->actingAs($director)->postJson('/credenciales/regenerar', [
            'rol' => 'Personal',
            'id' => '007',
        ]);
        $respPersonal->assertOk()
            ->assertJsonPath('credencial.id', '007')
            ->assertJsonPath('credencial.rol', 'Docente')
            ->assertJsonPath('credencial.signature', $firmaQr->firmar('007', 'Docente'));

        $qrPayloadPersonal = json_encode([
            'id' => $respPersonal->json('credencial.id'),
            'rol' => $respPersonal->json('credencial.rol'),
            'signature' => $respPersonal->json('credencial.signature'),
        ], JSON_THROW_ON_ERROR);

        $this->actingAs($director)
            ->postJson('/kiosco/procesar-qr', ['qr_data' => $qrPayloadPersonal])
            ->assertOk()
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('rol', 'Personal');

        // 3. Secretaria puede regenerar Alumno pero recibe 403 al intentar regenerar Personal o Docente
        $this->flushSession();
        $this->actingAs($secretaria)
            ->postJson('/credenciales/regenerar', ['rol' => 'Alumno', 'id' => '001-PRI'])
            ->assertOk();
        $this->actingAs($secretaria)
            ->postJson('/credenciales/regenerar', ['rol' => 'Docente', 'id' => '007'])
            ->assertForbidden();
        $this->actingAs($secretaria)
            ->postJson('/credenciales/regenerar', ['rol' => 'Personal', 'id' => '007'])
            ->assertForbidden();

        // 4. Operador recibe 403 en regeneración
        $this->flushSession();
        $this->actingAs($operador)
            ->postJson('/credenciales/regenerar', ['rol' => 'Alumno', 'id' => '001-PRI'])
            ->assertForbidden();

        // 5. Alumno inactivo no puede regenerar credencial (422) ni aparece en catálogo
        $personas->actualizarAlumno($alumno, [
            'nombre' => 'Mateo',
            'apellido' => 'Cero Inicial',
            'activo' => false,
        ], null, $director);

        $this->flushSession();
        $this->actingAs($director)
            ->postJson('/credenciales/regenerar', ['rol' => 'Alumno', 'id' => '001-PRI'])
            ->assertStatus(422)
            ->assertJsonPath('ok', false);
    }
}
