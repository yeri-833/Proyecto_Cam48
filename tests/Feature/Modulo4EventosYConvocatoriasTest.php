<?php

namespace Tests\Feature;

use App\Models\Evento;
use App\Models\User;
use App\Services\PersonasService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class Modulo4EventosYConvocatoriasTest extends TestCase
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

    public function test_eventos_convocatorias_y_banner_proxima_actividad_en_dashboard(): void
    {
        $director = $this->crearUsuario('dir.ev@cam48.local', 'Director');
        $secretaria = $this->crearUsuario('sec.ev@cam48.local', 'Secretaria');
        $operador = $this->crearUsuario('op.ev@cam48.local', 'Operador');

        /** @var PersonasService $personas */
        $personas = app(PersonasService::class);
        $personas->crearAlumno([
            'matricula' => '001-PRI',
            'nombre' => 'Mateo',
            'apellido' => 'Primaria',
            'nivel_educativo' => 'Primaria',
            'grado' => '3',
            'grupo' => 'A',
        ], null, $director);
        $personas->crearAlumno([
            'matricula' => '002-SEC',
            'nombre' => 'Valeria',
            'apellido' => 'Secundaria',
            'nivel_educativo' => 'Secundaria',
            'grado' => '1',
            'grupo' => 'B',
        ], null, $director);
        $personas->crearTutor([
            'nombre_completo' => 'Tutor Primaria',
            'telefono' => '5511001100',
            'matricula_alumno' => '001-PRI',
        ], null, $director);
        $personas->crearTutor([
            'nombre_completo' => 'Tutor Secundaria',
            'telefono' => '5522002200',
            'matricula_alumno' => '002-SEC',
        ], null, $director);

        // Evento pasado (no debe aparecer como Próxima Actividad)
        $this->actingAs($director)->post('/eventos', [
            'nombre_evento' => 'Reunión Pasada',
            'fecha_hora' => now()->subDays(2)->format('Y-m-d H:i:s'),
            'ubicacion' => 'Patio Cívico',
        ])->assertRedirect();

        // Evento futuro cercano creado por Secretaria
        $this->flushSession();
        $this->actingAs($secretaria)->post('/eventos', [
            'nombre_evento' => 'Taller de Inclusión Familiar',
            'fecha_hora' => now()->addDays(2)->format('Y-m-d H:i:s'),
            'ubicacion' => 'Auditorio Principal',
        ])->assertRedirect();

        // Evento futuro más lejano creado por Director
        $this->flushSession();
        $this->actingAs($director)->post('/eventos', [
            'nombre_evento' => 'Cierre de Ciclo Escolar',
            'fecha_hora' => now()->addDays(10)->format('Y-m-d H:i:s'),
            'ubicacion' => 'Explanada',
        ])->assertRedirect();

        // El Dashboard muestra el próximo evento real más cercano con nombre y ubicación
        $this->actingAs($director)
            ->get('/dashboard')
            ->assertOk()
            ->assertInertia(static fn ($page) => $page
                ->where('proximoEvento.nombre_evento', 'Taller de Inclusión Familiar')
                ->where('proximoEvento.ubicacion', 'Auditorio Principal')
            );

        $evento = Evento::query()->where('nombre_evento', 'Taller de Inclusión Familiar')->firstOrFail();

        // Convocar por nivel (solo Primaria -> 1 tutor)
        $this->flushSession();
        $this->actingAs($secretaria)->post("/eventos/{$evento->id}/convocar", [
            'alcance' => 'nivel',
            'nivel_educativo' => 'Primaria',
        ])->assertRedirect();

        $this->assertDatabaseCount('evento_convocatorias', 1);

        // Convocar todos es idempotente (añade solo el faltante -> total 2, sin duplicados)
        $this->flushSession();
        $this->actingAs($director)->post("/eventos/{$evento->id}/convocar", [
            'alcance' => 'todos',
        ])->assertRedirect();

        $this->assertDatabaseCount('evento_convocatorias', 2);

        $this->flushSession();
        $this->actingAs($secretaria)
            ->getJson("/eventos/{$evento->id}/convocatorias")
            ->assertOk()
            ->assertJsonCount(2, 'convocatorias');

        // Operador recibe 403 en eventos y convocatorias
        $this->flushSession();
        $this->actingAs($operador)->get('/eventos')->assertForbidden();
        $this->actingAs($operador)->post('/eventos', [
            'nombre_evento' => 'Intento Operador',
            'fecha_hora' => now()->addDay()->format('Y-m-d H:i:s'),
        ])->assertForbidden();
        $this->actingAs($operador)->post("/eventos/{$evento->id}/convocar", [
            'alcance' => 'todos',
        ])->assertForbidden();
    }

    public function test_horario_de_evento_se_conserva_coherente_en_zona_escolar_entre_agenda_y_dashboard(): void
    {
        $director = $this->crearUsuario('dir.tz@cam48.local', 'Director');
        $fechaFutura = now('America/Mexico_City')->addDays(4)->setTime(9, 30);

        $this->actingAs($director)->post('/eventos', [
            'nombre_evento' => 'Ceremonia Matutina',
            'fecha_hora' => $fechaFutura->format('Y-m-d\TH:i'),
            'ubicacion' => 'Patio Central',
        ])->assertRedirect();

        $esperadoLegible = $fechaFutura->format('d/m/Y h:i A');

        $this->actingAs($director)
            ->get('/eventos')
            ->assertOk()
            ->assertInertia(static fn ($page) => $page
                ->where('eventos.0.nombre_evento', 'Ceremonia Matutina')
                ->where('eventos.0.fecha_legible', $esperadoLegible)
            );

        $this->actingAs($director)
            ->get('/dashboard')
            ->assertOk()
            ->assertInertia(static fn ($page) => $page
                ->where('proximoEvento.nombre_evento', 'Ceremonia Matutina')
                ->where('proximoEvento.fecha_legible', $esperadoLegible)
            );
    }
}
