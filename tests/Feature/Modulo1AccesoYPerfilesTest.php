<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class Modulo1AccesoYPerfilesTest extends TestCase
{
    use RefreshDatabase;

    private function crearUsuario(string $correo, string $rol, string $clave = 'ClavePrueba#2026'): User
    {
        $user = new User;
        $user->nombre_completo = 'Cuenta '.$rol;
        $user->correo = $correo;
        $user->password = Hash::make($clave);
        $user->tipo_usuario = $rol;
        $user->email_verified_at = now();
        $user->save();

        return $user;
    }

    public function test_rutas_protegidas_y_accion_gestionar_usuarios_exigen_autenticacion_a_anonimos(): void
    {
        $this->get('/dashboard')->assertRedirect('/login');
        $this->get('/kiosco')->assertRedirect('/login');
        $this->get('/register')->assertRedirect('/login');

        $this->post('/register', [
            'name' => 'Intento Anónimo',
            'email' => 'anonimo@cam48.local',
            'password' => 'ClavePrueba#2026',
            'password_confirmation' => 'ClavePrueba#2026',
            'tipo_usuario' => 'Secretaria',
        ])->assertRedirect('/login');

        $this->assertDatabaseMissing('usuarios', ['correo' => 'anonimo@cam48.local']);
    }

    public function test_director_inicia_sesion_ejecuta_gestionar_usuarios_y_cierra_sesion_con_revocacion(): void
    {
        $director = $this->crearUsuario('director@cam48.local', 'Director', 'Director#2026');

        $this->post('/login', [
            'email' => 'director@cam48.local',
            'password' => 'Director#2026',
        ])->assertRedirect('/dashboard');

        $this->assertAuthenticatedAs($director);

        $dash = $this->get('/dashboard');
        $dash->assertOk();
        $this->assertStringContainsString('no-store', (string) $dash->headers->get('Cache-Control'));
        $this->assertSame('nosniff', $dash->headers->get('X-Content-Type-Options'));
        $this->assertSame('SAMEORIGIN', $dash->headers->get('X-Frame-Options'));
        $this->assertStringContainsString("default-src 'self'", (string) $dash->headers->get('Content-Security-Policy'));
        $this->assertStringContainsString("object-src 'none'", (string) $dash->headers->get('Content-Security-Policy'));
        $this->assertStringContainsString('camera=(self)', (string) $dash->headers->get('Permissions-Policy'));

        // Acción de cuenta controlada por Gate gestionar-usuarios: permitida para Director
        $this->get('/register')->assertOk();

        $this->post('/register', [
            'name' => 'Nueva Secretaria Prueba',
            'email' => 'nueva.sec@cam48.local',
            'password' => 'SecNueva#2026',
            'password_confirmation' => 'SecNueva#2026',
            'tipo_usuario' => 'Secretaria',
        ])->assertRedirect('/register');

        // La cuenta se guarda en MariaDB, se audita y se conserva la sesión activa del Director
        $this->assertAuthenticatedAs($director);
        $this->assertDatabaseHas('usuarios', [
            'correo' => 'nueva.sec@cam48.local',
            'tipo_usuario' => 'Secretaria',
        ]);
        $this->assertDatabaseHas('auditoria', [
            'actor_usuario_id' => $director->id,
            'accion' => 'usuario.creado',
            'entidad' => 'usuarios',
            'resultado' => 'permitido',
        ]);

        // Tras cerrar sesión, las rutas protegidas vuelven a exigir autenticación
        $this->post('/logout')->assertRedirect('/login');
        $this->assertGuest();
        $this->get('/dashboard')->assertRedirect('/login');
        $this->get('/register')->assertRedirect('/login');
    }

    public function test_secretaria_accede_a_dashboard_pero_laravel_deniega_gestionar_usuarios_y_kiosco(): void
    {
        $secretaria = $this->crearUsuario('secretaria@cam48.local', 'Secretaria', 'Secretaria#2026');

        $this->post('/login', [
            'email' => 'secretaria@cam48.local',
            'password' => 'Secretaria#2026',
        ])->assertRedirect('/dashboard');

        $this->assertAuthenticatedAs($secretaria);
        $this->get('/dashboard')->assertOk();

        // Misma acción de cuenta: denegada con 403 en GET y POST sin alterar MariaDB
        $this->get('/register')->assertForbidden();
        $this->post('/register', [
            'name' => 'Escalación Secretaria',
            'email' => 'escalacion.sec@cam48.local',
            'password' => 'ClavePrueba#2026',
            'password_confirmation' => 'ClavePrueba#2026',
            'tipo_usuario' => 'Director',
        ])->assertForbidden();

        $this->assertDatabaseMissing('usuarios', ['correo' => 'escalacion.sec@cam48.local']);

        // Secretaria no accede al kiosco
        $this->get('/kiosco')->assertForbidden();

        // Cierre de sesión revoca el acceso
        $this->post('/logout')->assertRedirect('/login');
        $this->assertGuest();
        $this->get('/dashboard')->assertRedirect('/login');
    }

    public function test_operador_accede_solo_a_kiosco_y_laravel_deniega_dashboard_y_gestionar_usuarios(): void
    {
        $operador = $this->crearUsuario('operador@cam48.local', 'Operador', 'Operador#2026');

        $this->post('/login', [
            'email' => 'operador@cam48.local',
            'password' => 'Operador#2026',
        ])->assertRedirect('/kiosco');

        $this->assertAuthenticatedAs($operador);
        $this->get('/kiosco')->assertOk();

        // Misma acción de cuenta + dashboard: denegadas con 403 sin alterar MariaDB
        $this->get('/dashboard')->assertForbidden();
        $this->get('/register')->assertForbidden();
        $this->post('/register', [
            'name' => 'Escalación Operador',
            'email' => 'escalacion.op@cam48.local',
            'password' => 'ClavePrueba#2026',
            'password_confirmation' => 'ClavePrueba#2026',
            'tipo_usuario' => 'Director',
        ])->assertForbidden();

        $this->assertDatabaseMissing('usuarios', ['correo' => 'escalacion.op@cam48.local']);

        // Cierre de sesión revoca el acceso
        $this->post('/logout')->assertRedirect('/login');
        $this->assertGuest();
        $this->get('/kiosco')->assertRedirect('/login');
    }

    public function test_rol_retirado_y_politica_de_contrasenas_y_revocacion_de_sesion_degradada(): void
    {
        $this->crearUsuario('docente@cam48.local', 'Docente', 'Docente#2026');

        $this->post('/login', [
            'email' => 'docente@cam48.local',
            'password' => 'Docente#2026',
        ])->assertForbidden();

        $this->assertGuest();

        // Inicio fallido queda auditado
        $this->post('/login', [
            'email' => 'director@cam48.local',
            'password' => 'ClaveIncorrecta#2026',
        ])->assertSessionHasErrors('email');

        $this->assertDatabaseHas('auditoria', [
            'accion' => 'sesion.fallida',
            'resultado' => 'denegado',
        ]);

        // Director no puede crear roles retirados ni contraseñas débiles
        $director = $this->crearUsuario('director.lista@cam48.local', 'Director', 'Director#2026');
        $this->actingAs($director)
            ->post('/register', [
                'name' => 'Intento Rol Retirado',
                'email' => 'nuevo.docente@cam48.local',
                'password' => 'ClavePrueba#2026',
                'password_confirmation' => 'ClavePrueba#2026',
                'tipo_usuario' => 'Docente',
            ])
            ->assertSessionHasErrors('tipo_usuario');

        $this->actingAs($director)
            ->post('/register', [
                'name' => 'Intento Clave Débil',
                'email' => 'debil@cam48.local',
                'password' => '12345678',
                'password_confirmation' => '12345678',
                'tipo_usuario' => 'Secretaria',
            ])
            ->assertSessionHasErrors('password');

        // Si un usuario autenticado es degradado en BD a rol retirado, su sesión se revoca sin bucle 403
        $secActiva = $this->crearUsuario('sec.degradada@cam48.local', 'Secretaria', 'Secretaria#2026');
        DB::table('usuarios')->where('id', $secActiva->id)->update(['tipo_usuario' => 'Docente']);

        $this->flushSession();
        $this->actingAs($secActiva->fresh())
            ->get('/dashboard')
            ->assertForbidden();

        $this->assertGuest();
        $this->get('/login')->assertOk();
    }

    public function test_confirmacion_motor_mariadb_innodb_en_pruebas(): void
    {
        $this->assertSame('mariadb', DB::connection()->getDriverName());
        $row = DB::selectOne('SELECT @@port AS port, DATABASE() AS db');
        $this->assertSame(3310, (int) $row->port);
        $this->assertSame('familylock_v149_test', (string) $row->db);
    }

    public function test_recuperacion_de_contrasena_funciona_con_correo_simulado_en_usuarios_correo(): void
    {
        Notification::fake();

        $secretaria = $this->crearUsuario('recuperar@cam48.local', 'Secretaria', 'Secretaria#2026');

        $this->get('/forgot-password')->assertOk();

        $this->post('/forgot-password', ['email' => 'recuperar@cam48.local'])
            ->assertSessionHas('status');

        $tokenCapturado = null;
        Notification::assertSentTo($secretaria, ResetPassword::class, static function (ResetPassword $notification) use (&$tokenCapturado): bool {
            $tokenCapturado = $notification->token;

            return true;
        });

        $this->assertNotNull($tokenCapturado);

        $this->get('/reset-password/'.$tokenCapturado.'?email=recuperar@cam48.local')->assertOk();

        $this->post('/reset-password', [
            'token' => $tokenCapturado,
            'email' => 'recuperar@cam48.local',
            'password' => 'NuevaClave#2026',
            'password_confirmation' => 'NuevaClave#2026',
        ])->assertRedirect('/login');

        $this->post('/login', [
            'email' => 'recuperar@cam48.local',
            'password' => 'NuevaClave#2026',
        ])->assertRedirect('/dashboard');

        $this->assertAuthenticatedAs($secretaria);
    }

    public function test_politicas_de_privacidad_accesibles_para_visitantes_y_perfiles_autenticados(): void
    {
        $this->get('/privacidad')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Legal/Privacidad')
                ->where('autenticado', false)
                ->where('rutaRetorno', route('login'))
            );

        $director = $this->crearUsuario('priv.director@cam48.local', 'Director', 'Director#2026');
        $this->actingAs($director)
            ->get('/privacidad')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Legal/Privacidad')
                ->where('autenticado', true)
                ->where('rutaRetorno', route('dashboard'))
            );

        $this->flushSession();
        $secretaria = $this->crearUsuario('priv.secretaria@cam48.local', 'Secretaria', 'Secretaria#2026');
        $this->actingAs($secretaria)
            ->get('/privacidad')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Legal/Privacidad')
                ->where('autenticado', true)
                ->where('rutaRetorno', route('dashboard'))
            );

        $this->flushSession();
        $operador = $this->crearUsuario('priv.operador@cam48.local', 'Operador', 'Operador#2026');
        $this->actingAs($operador)
            ->get('/privacidad')
            ->assertForbidden();
    }
}
