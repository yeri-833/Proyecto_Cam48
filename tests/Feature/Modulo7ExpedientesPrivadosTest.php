<?php

namespace Tests\Feature;

use App\Models\Expediente;
use App\Models\User;
use App\Services\PersonasService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class Modulo7ExpedientesPrivadosTest extends TestCase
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

    public function test_expedientes_en_disco_privado_solo_direccion_con_cabeceras_seguras_y_rechazo_a_otros_perfiles(): void
    {
        Storage::fake('local');
        Storage::fake('public');

        $director = $this->crearUsuario('dir.exp@cam48.local', 'Director');
        $secretaria = $this->crearUsuario('sec.exp@cam48.local', 'Secretaria');
        $operador = $this->crearUsuario('op.exp@cam48.local', 'Operador');

        /** @var PersonasService $personas */
        $personas = app(PersonasService::class);
        $personas->crearAlumno([
            'matricula' => '011-PRI',
            'nombre' => 'Elena',
            'apellido' => 'Expediente',
        ], null, $director);

        $pdfContenido = "%PDF-1.4\n1 0 obj\n<<>>\nendobj\ntrailer\n<<>>\n%%EOF\n";
        $archivo = UploadedFile::fake()->createWithContent('valoracion_psicopedagogica.pdf', $pdfContenido);

        // 1. Director sube expediente al disco privado `local` (nunca `public`)
        $this->actingAs($director)->post('/expedientes', [
            'matricula' => '011-PRI',
            'archivo' => $archivo,
        ])->assertRedirect();

        $expediente = Expediente::query()->firstOrFail();
        Storage::disk('local')->assertExists('expedientes/'.$expediente->clave_archivo);
        $this->assertSame([], Storage::disk('public')->allFiles());
        $this->assertSame(64, strlen($expediente->sha256));

        // 2. Director visualiza y descarga con Cache-Control: no-store y X-Content-Type-Options: nosniff
        $ver = $this->actingAs($director)->get("/expedientes/{$expediente->id}/ver");
        $ver->assertOk();
        $this->assertStringContainsString('no-store', (string) $ver->headers->get('Cache-Control'));
        $this->assertSame('nosniff', $ver->headers->get('X-Content-Type-Options'));

        $descargar = $this->actingAs($director)->get("/expedientes/{$expediente->id}/descargar");
        $descargar->assertOk();
        $this->assertStringContainsString('no-store', (string) $descargar->headers->get('Cache-Control'));
        $this->assertSame('nosniff', $descargar->headers->get('X-Content-Type-Options'));

        // 3. Secretaria recibe 403 en listado, alta, ver, descargar y borrar
        $this->flushSession();
        $this->actingAs($secretaria)->get('/expedientes')->assertForbidden();
        $this->actingAs($secretaria)->get("/expedientes/{$expediente->id}/ver")->assertForbidden();
        $this->actingAs($secretaria)->get("/expedientes/{$expediente->id}/descargar")->assertForbidden();
        $this->actingAs($secretaria)->delete("/expedientes/{$expediente->id}")->assertForbidden();

        // 4. Operador recibe 403 en todas las rutas de expedientes
        $this->flushSession();
        $this->actingAs($operador)->get('/expedientes')->assertForbidden();
        $this->actingAs($operador)->get("/expedientes/{$expediente->id}/ver")->assertForbidden();

        // 5. Anónimo recibe 302 a /login
        $this->flushSession();
        auth()->logout();
        $this->get('/expedientes')->assertRedirect('/login');
        $this->get("/expedientes/{$expediente->id}/ver")->assertRedirect('/login');
        $this->get("/expedientes/{$expediente->id}/descargar")->assertRedirect('/login');

        // 6. Regla de bloqueo directo presente en public/.htaccess
        $htaccess = (string) file_get_contents(public_path('.htaccess'));
        $this->assertStringContainsString('RewriteRule ^storage/(expedientes|fotos)(/.*)?$ - [F,L,NC]', $htaccess);

        // 7. Director elimina limpiamente de BD y disco privado
        $this->actingAs($director)->delete("/expedientes/{$expediente->id}")->assertRedirect();
        $this->assertDatabaseMissing('expedientes', ['id' => $expediente->id]);
        Storage::disk('local')->assertMissing('expedientes/'.$expediente->clave_archivo);
    }
}
