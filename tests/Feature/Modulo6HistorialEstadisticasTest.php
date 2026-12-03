<?php

namespace Tests\Feature;

use App\Models\Asistencia;
use App\Models\Evento;
use App\Models\EventoConvocatoria;
use App\Models\SujetoAsistencia;
use App\Models\User;
use App\Services\FamiliaService;
use App\Services\FirmaQr;
use App\Services\PersonasService;
use App\Services\RegistroAsistencias;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class Modulo6HistorialEstadisticasTest extends TestCase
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

    private function insertarAsistencia(
        SujetoAsistencia $sujeto,
        CarbonImmutable $instanteLocal,
        ?Evento $evento = null,
        ?User $actor = null,
    ): Asistencia {
        return Asistencia::query()->create([
            'sujeto_id' => $sujeto->id,
            'evento_id' => $evento?->id,
            'fecha_escolar' => $instanteLocal->toDateString(),
            'hora_escolar' => $instanteLocal->format('H:i:s'),
            'instante_utc' => $instanteLocal->utc()->format('Y-m-d H:i:s.u'),
            'zona_horaria' => RegistroAsistencias::ZONA_ESCOLAR,
            'certeza_temporal' => 'exacta',
            'modo_registro' => 'QR',
            'actor_usuario_id' => $actor?->id,
        ]);
    }

    public function test_traza_asistencia_en_historial_estadisticas_csv_y_aisla_personal_de_secretaria(): void
    {
        $director = $this->crearUsuario('dir.hist@cam48.local', 'Director');
        $secretaria = $this->crearUsuario('sec.hist@cam48.local', 'Secretaria');
        $operador = $this->crearUsuario('op.hist@cam48.local', 'Operador');

        /** @var PersonasService $personas */
        $personas = app(PersonasService::class);
        $personas->crearAlumno([
            'matricula' => '009-PRI',
            'nombre' => '=CMD',
            'apellido' => 'Formula Segura',
        ], null, $director);
        $personas->crearPersonal([
            'identificador_institucional' => '007',
            'nombre_completo' => 'Personal Confidencial',
            'funcion' => 'Psicología',
        ], null, $director);

        /** @var FirmaQr $firmaQr */
        $firmaQr = app(FirmaQr::class);
        $qrAlumno = json_encode($firmaQr->payloadCredencial('009-PRI', 'Alumno'), JSON_THROW_ON_ERROR);
        $qrPersonal = json_encode($firmaQr->payloadCredencial('007', 'Docente'), JSON_THROW_ON_ERROR);

        // Registrar 1 asistencia de Alumno y 1 de Personal
        $this->actingAs($director)->postJson('/kiosco/procesar-qr', ['qr_data' => $qrAlumno])->assertOk();
        $this->actingAs($director)->postJson('/kiosco/procesar-qr', ['qr_data' => $qrPersonal])->assertOk();

        $fechaHoy = CarbonImmutable::now(RegistroAsistencias::ZONA_ESCOLAR)->toDateString();

        // 1. Director ve ambos registros (Alumno + Personal) en Historial y Estadísticas
        $this->actingAs($director)
            ->get("/historial?fecha={$fechaHoy}")
            ->assertOk()
            ->assertInertia(static fn ($page) => $page
                ->where('estadisticas.total', 2)
                ->where('estadisticas.Alumno', 1)
                ->where('estadisticas.Personal', 1)
                ->where('puedeVerPersonal', true)
            );

        $this->actingAs($director)
            ->get('/estadisticas')
            ->assertOk()
            ->assertInertia(static fn ($page) => $page
                ->where('kpis.totalRegistros', 2)
                ->where('kpis.asistenciasHoy', 1)
                ->where('kpis.diasActivos', 1)
                ->where('kpis.promedioAsistenciaHoy', 100)
                ->has('graficaRoles', 2)
                ->where('graficaRoles.0.tipo', 'Alumnos')
                ->where('graficaRoles.0.total', 1)
                ->where('graficaRoles.1.tipo', 'Personal')
                ->where('graficaRoles.1.total', 1)
            );

        // 2. Secretaria ve SOLO Alumno en Historial y Estadísticas (ni conteos, ni gráficas, ni CSV muestran Personal)
        $this->flushSession();
        $this->actingAs($secretaria)
            ->get("/historial?fecha={$fechaHoy}&rol=Personal")
            ->assertOk()
            ->assertInertia(static fn ($page) => $page
                ->where('estadisticas.total', 1)
                ->where('estadisticas.Alumno', 1)
                ->where('estadisticas.Personal', 0)
                ->where('registros.total', 0)
                ->where('puedeVerPersonal', false)
            );

        $this->actingAs($secretaria)
            ->get('/estadisticas')
            ->assertOk()
            ->assertInertia(static fn ($page) => $page
                ->where('kpis.totalRegistros', 1)
                ->where('puedeVerPersonal', false)
                ->has('graficaRoles', 1)
                ->where('graficaRoles.0.tipo', 'Alumnos')
                ->where('graficaRoles.0.total', 1)
                ->where('graficaDias.0.total', 1)
            );

        // 3. Exportación CSV de Secretaria excluye Personal y neutraliza inyección de fórmulas (=CMD -> '=CMD)
        $csvResp = $this->actingAs($secretaria)->get("/historial/exportar-csv?fecha={$fechaHoy}");
        $csvResp->assertOk();
        $contenidoCsv = $csvResp->streamedContent();
        $this->assertStringContainsString('009-PRI', $contenidoCsv);
        $this->assertStringContainsString("'=CMD FORMULA SEGURA", $contenidoCsv);
        $this->assertStringNotContainsString('PERSONAL CONFIDENCIAL', $contenidoCsv);

        // 4. Operador recibe 403 en historial, CSV y estadísticas; invitado redirige a login
        $this->flushSession();
        $this->actingAs($operador)->get('/historial')->assertForbidden();
        $this->actingAs($operador)->get('/historial/exportar-csv')->assertForbidden();
        $this->actingAs($operador)->get('/estadisticas')->assertForbidden();

        Auth::logout();
        $this->flushSession();
        $this->get('/estadisticas')->assertRedirect('/login');
    }

    public function test_estadisticas_excluye_alumnos_inactivos_de_asistencias_hoy_graficas_y_coincide_con_dashboard(): void
    {
        $director = $this->crearUsuario('dir.inactivo@cam48.local', 'Director');

        /** @var PersonasService $personas */
        $personas = app(PersonasService::class);
        $a1 = $personas->crearAlumno(['matricula' => '050-PRI', 'nombre' => 'Activo', 'apellido' => 'Uno'], null, $director)['alumno'];
        $a2 = $personas->crearAlumno(['matricula' => '051-PRI', 'nombre' => 'Baja', 'apellido' => 'Dos'], null, $director)['alumno'];

        // Ambos registran asistencia hoy
        $this->actingAs($director)->postJson('/asistencias/manual', [
            'tipo_sujeto' => 'Alumno',
            'identificador_qr' => $a1->matricula,
        ])->assertOk();
        $this->actingAs($director)->postJson('/asistencias/manual', [
            'tipo_sujeto' => 'Alumno',
            'identificador_qr' => $a2->matricula,
        ])->assertOk();

        // Se da de baja al segundo alumno
        $personas->actualizarAlumno($a2, [
            'nombre' => 'Baja',
            'apellido' => 'Dos',
            'activo' => false,
        ], null, $director);

        // Tanto Dashboard como Estadísticas deben reportar exactamente 1 alumno activo y 1 asistencia hoy (100%, nunca 200%)
        $this->actingAs($director)
            ->get('/dashboard')
            ->assertOk()
            ->assertInertia(static fn ($page) => $page
                ->where('stats.totalAlumnos', 1)
                ->where('stats.asistenciasHoy', 1)
                ->where('stats.pendientes', 0)
            );

        $this->actingAs($director)
            ->get('/estadisticas')
            ->assertOk()
            ->assertInertia(static fn ($page) => $page
                ->where('kpis.totalAlumnos', 1)
                ->where('kpis.asistenciasHoy', 1)
                ->where('kpis.porcentajeHoy', 100)
                ->where('kpis.promedioAsistenciaHoy', 100)
                ->where('kpis.totalRegistros', 1)
                ->where('graficaRoles.0.total', 1)
                ->where('graficaDias.0.total', 1)
            );
    }

    public function test_grafica_barras_y_dona_respetan_periodos_orden_cronologico_y_aislamiento_secretaria(): void
    {
        $director = $this->crearUsuario('dir.graf@cam48.local', 'Director');
        $secretaria = $this->crearUsuario('sec.graf@cam48.local', 'Secretaria');

        /** @var PersonasService $personas */
        $personas = app(PersonasService::class);
        $alumno = $personas->crearAlumno(['matricula' => '101-PRI', 'nombre' => 'Sofia', 'apellido' => 'Luna'], null, $director)['alumno'];
        $tutor = $personas->crearTutor(['nombre_completo' => 'Marta Luna', 'telefono' => '5551112233'], null, $director)['tutor'];
        $personal = $personas->crearPersonal(['identificador_institucional' => '090', 'nombre_completo' => 'Docente Activo'], null, $director);
        $personalInactivo = $personas->crearPersonal(['identificador_institucional' => '091', 'nombre_completo' => 'Docente Baja'], null, $director);

        $personas->vincularTutorAlumno($alumno, $tutor, 'Madre', true, true, $director);

        /** @var SujetoAsistencia $sujAlumno */
        $sujAlumno = $alumno->sujetoAsistencia;
        /** @var SujetoAsistencia $sujTutor */
        $sujTutor = $tutor->sujetoAsistencia;
        /** @var SujetoAsistencia $sujPersonal */
        $sujPersonal = $personal->sujetoAsistencia;
        /** @var SujetoAsistencia $sujPersonalInactivo */
        $sujPersonalInactivo = $personalInactivo->sujetoAsistencia;

        $hoyLocal = CarbonImmutable::now(RegistroAsistencias::ZONA_ESCOLAR)->setTime(8, 30, 0);

        // Sembrar 9 jornadas distintas:
        // Días -8..-1 y 0:
        // Día -4 tiene SOLO Personal (para probar que Secretaria cuenta 8 días activos y Director 9).
        for ($offset = 8; $offset >= 0; $offset--) {
            $fecha = $hoyLocal->subDays($offset);
            if ($offset === 4) {
                $this->insertarAsistencia($sujPersonal, $fecha, null, $director);

                continue;
            }

            $this->insertarAsistencia($sujAlumno, $fecha, null, $director);
            if ($offset <= 2) {
                $this->insertarAsistencia($sujTutor, $fecha->addMinutes(15), null, $director);
            }
            if ($offset === 0) {
                $this->insertarAsistencia($sujPersonal, $fecha->addMinutes(5), null, $director);
                $this->insertarAsistencia($sujPersonalInactivo, $fecha->addMinutes(10), null, $director);
            }
        }

        // Dar de baja al segundo docente: su registro no debe aparecer en gráficas ni totales
        $personas->desactivarPersonal($personalInactivo, $director);

        // Director por defecto (7d): 7 barras en orden ascendente, 9 días activos totales, Dona con 3 roles exactos
        // Totales activos Director: Alumno=8, Personal=2 (día -4 y hoy), Tutor=3 (días -2,-1,0) => Total=13
        $this->actingAs($director)
            ->get('/estadisticas')
            ->assertOk()
            ->assertInertia(function ($page) use ($hoyLocal): void {
                $page->where('filtros.periodo', '7d')
                    ->where('kpis.diasActivos', 9)
                    ->where('kpis.totalRegistros', 13)
                    ->has('graficaDias', 7)
                    ->where('graficaDias.0.fecha', $hoyLocal->subDays(6)->toDateString())
                    ->where('graficaDias.6.fecha', $hoyLocal->toDateString())
                    ->where('graficaDias.6.total', 3)
                    ->has('graficaRoles', 3)
                    ->where('graficaRoles.0.tipo', 'Alumnos')
                    ->where('graficaRoles.0.total', 8)
                    ->where('graficaRoles.1.tipo', 'Personal')
                    ->where('graficaRoles.1.total', 2)
                    ->where('graficaRoles.2.tipo', 'Tutores')
                    ->where('graficaRoles.2.total', 3);
            });

        // Director con periodo=14d y 30d: muestra las 9 jornadas completas
        $this->actingAs($director)
            ->get('/estadisticas?periodo=14d')
            ->assertOk()
            ->assertInertia(static fn ($page) => $page
                ->where('filtros.periodo', '14d')
                ->has('graficaDias', 9)
            );

        // Parámetro inválido cae con seguridad a 7d
        $this->actingAs($director)
            ->get('/estadisticas?periodo=999x')
            ->assertOk()
            ->assertInertia(static fn ($page) => $page
                ->where('filtros.periodo', '7d')
                ->has('graficaDias', 7)
            );

        // Secretaria con periodo=14d: excluye por completo el día solo-Personal y los registros Personal
        // Totales Secretaria: Alumno=8, Tutor=3 => Total=11, 8 días activos
        $this->flushSession();
        $this->actingAs($secretaria)
            ->get('/estadisticas?periodo=14d')
            ->assertOk()
            ->assertInertia(static fn ($page) => $page
                ->where('puedeVerPersonal', false)
                ->where('kpis.diasActivos', 8)
                ->where('kpis.totalRegistros', 11)
                ->has('graficaDias', 8)
                ->where('graficaDias.7.total', 2)
                ->has('graficaRoles', 2)
                ->where('graficaRoles.0.tipo', 'Alumnos')
                ->where('graficaRoles.0.total', 8)
                ->where('graficaRoles.1.tipo', 'Tutores')
                ->where('graficaRoles.1.total', 3)
            );
    }

    public function test_ranking_top_padres_deduplica_sesiones_limita_a_20_y_excluye_inactivos(): void
    {
        $director = $this->crearUsuario('dir.rank@cam48.local', 'Director');

        /** @var PersonasService $personas */
        $personas = app(PersonasService::class);
        $hoyLocal = CarbonImmutable::now(RegistroAsistencias::ZONA_ESCOLAR)->setTime(9, 0, 0);

        $eventoUnico = Evento::query()->create([
            'nombre_evento' => 'Junta Única de Prueba',
            'fecha_hora' => $hoyLocal->subDays(2)->utc(),
            'estado' => 'programado',
            'creado_por_usuario_id' => $director->id,
        ]);

        // Tutor #1: ANA TOP con 2 alumnos (uno luego dado de baja) y 3 sesiones reales + 1 escaneo duplicado el día del evento único
        $alAnaActivo = $personas->crearAlumno(['matricula' => '201-PRI', 'nombre' => 'Leo', 'apellido' => 'Top'], null, $director)['alumno'];
        $alAnaBaja = $personas->crearAlumno(['matricula' => '202-PRI', 'nombre' => 'Ex', 'apellido' => 'Alumno'], null, $director)['alumno'];
        $tutorAna = $personas->crearTutor(['nombre_completo' => 'Ana Top', 'telefono' => '5550000001'], null, $director)['tutor'];
        $personas->vincularTutorAlumno($alAnaActivo, $tutorAna, 'Madre', true, true, $director);
        $personas->vincularTutorAlumno($alAnaBaja, $tutorAna, 'Madre', true, true, $director);
        $personas->actualizarAlumno($alAnaBaja, ['nombre' => 'Ex', 'apellido' => 'Alumno', 'activo' => false], null, $director);

        /** @var SujetoAsistencia $sujAna */
        $sujAna = $tutorAna->sujetoAsistencia;
        // Día -2: 1 registro explícito al evento único + 1 histórico sin evento_id => DEBEN unificarse en 1 sola sesión
        $this->insertarAsistencia($sujAna, $hoyLocal->subDays(2), $eventoUnico, $director);
        $this->insertarAsistencia($sujAna, $hoyLocal->subDays(2)->addMinutes(20), null, $director);
        // Día -1: 2 escaneos sin evento el mismo día => DEBEN deduplicarse en 1 sola sesión
        $this->insertarAsistencia($sujAna, $hoyLocal->subDays(1), null, $director);
        $this->insertarAsistencia($sujAna, $hoyLocal->subDays(1)->addMinutes(30), null, $director);
        // Día 0: 1 sesión más => total exacto = 3 sesiones
        $this->insertarAsistencia($sujAna, $hoyLocal, null, $director);

        // Empate en 2 sesiones para verificar desempate alfabético (BRUNO antes que CARLOS)
        $alBruno = $personas->crearAlumno(['matricula' => '203-PRI', 'nombre' => 'Hijo', 'apellido' => 'Bruno'], null, $director)['alumno'];
        $tutorBruno = $personas->crearTutor(['nombre_completo' => 'Bruno Segundo', 'telefono' => '5550000002'], null, $director)['tutor'];
        $personas->vincularTutorAlumno($alBruno, $tutorBruno, 'Padre', true, true, $director);
        /** @var SujetoAsistencia $sujBruno */
        $sujBruno = $tutorBruno->sujetoAsistencia;
        $this->insertarAsistencia($sujBruno, $hoyLocal->subDays(1), null, $director);
        $this->insertarAsistencia($sujBruno, $hoyLocal, null, $director);

        $alCarlos = $personas->crearAlumno(['matricula' => '204-PRI', 'nombre' => 'Hijo', 'apellido' => 'Carlos'], null, $director)['alumno'];
        $tutorCarlos = $personas->crearTutor(['nombre_completo' => 'Carlos Tercero', 'telefono' => '5550000003'], null, $director)['tutor'];
        $personas->vincularTutorAlumno($alCarlos, $tutorCarlos, 'Padre', true, true, $director);
        /** @var SujetoAsistencia $sujCarlos */
        $sujCarlos = $tutorCarlos->sujetoAsistencia;
        $this->insertarAsistencia($sujCarlos, $hoyLocal->subDays(1), null, $director);
        $this->insertarAsistencia($sujCarlos, $hoyLocal, null, $director);

        // 19 tutores activos adicionales (total 22 activos con asistencia => el ranking debe cortar en 20)
        for ($i = 1; $i <= 19; $i++) {
            $num = str_pad((string) $i, 2, '0', STR_PAD_LEFT);
            $al = $personas->crearAlumno(['matricula' => "3{$num}-PRI", 'nombre' => "Alumno{$num}", 'apellido' => 'Extra'], null, $director)['alumno'];
            $tut = $personas->crearTutor(['nombre_completo' => "Tutor Extra {$num}", 'telefono' => "55500010{$num}"], null, $director)['tutor'];
            $personas->vincularTutorAlumno($al, $tut, 'Tutor', true, true, $director);
            /** @var SujetoAsistencia $suj */
            $suj = $tut->sujetoAsistencia;
            $this->insertarAsistencia($suj, $hoyLocal, null, $director);
        }

        // Tutor inactivo con 5 sesiones => jamás debe aparecer en el ranking ni en tutoresInactivos
        $tutorBaja = $personas->crearTutor(['nombre_completo' => 'Zeta Inactivo', 'telefono' => '5559999999'], null, $director)['tutor'];
        /** @var SujetoAsistencia $sujBaja */
        $sujBaja = $tutorBaja->sujetoAsistencia;
        for ($d = 0; $d < 5; $d++) {
            $this->insertarAsistencia($sujBaja, $hoyLocal->subDays($d), null, $director);
        }
        $tutorBaja->update(['activo' => false]);
        $sujBaja->update(['activo' => false]);

        // Tutor activo SIN alumno vinculado => debe contarse exactamente como 1 en kpis.tutoresInactivos
        $personas->crearTutor(['nombre_completo' => 'Tutor Sin Alumno', 'telefono' => '5558888888'], null, $director);

        $this->actingAs($director)
            ->get('/estadisticas')
            ->assertOk()
            ->assertInertia(function ($page): void {
                $page->where('kpis.tutoresInactivos', 1)
                    ->has('rankingTutores', 20)
                    ->where('rankingTutores.0.nombre_tutor', 'ANA TOP')
                    ->where('rankingTutores.0.asistencias', 3)
                    ->where('rankingTutores.0.nombre_alumno', 'LEO TOP')
                    ->where('rankingTutores.1.nombre_tutor', 'BRUNO SEGUNDO')
                    ->where('rankingTutores.1.asistencias', 2)
                    ->where('rankingTutores.2.nombre_tutor', 'CARLOS TERCERO')
                    ->where('rankingTutores.2.asistencias', 2);

                $nombres = collect($page->toArray()['props']['rankingTutores'])->pluck('nombre_tutor')->all();
                $this->assertNotContains('ZETA INACTIVO', $nombres);
            });
    }

    public function test_participacion_eventos_deduplica_familias_unicas_y_protege_fechas_ambiguas(): void
    {
        $director = $this->crearUsuario('dir.fam@cam48.local', 'Director');

        /** @var PersonasService $personas */
        $personas = app(PersonasService::class);
        /** @var FamiliaService $familiaService */
        $familiaService = app(FamiliaService::class);

        // Familia A: 2 hermanos y 2 padres (componente conexo único)
        $hermano1 = $personas->crearAlumno(['matricula' => '401-PRI', 'nombre' => 'Mateo', 'apellido' => 'FamiliaA'], null, $director)['alumno'];
        $hermano2 = $personas->crearAlumno(['matricula' => '402-PRI', 'nombre' => 'Lucas', 'apellido' => 'FamiliaA'], null, $director)['alumno'];
        $madreA = $personas->crearTutor(['nombre_completo' => 'Elena Madre A', 'telefono' => '5551000001'], null, $director)['tutor'];
        $padreA = $personas->crearTutor(['nombre_completo' => 'Jorge Padre A', 'telefono' => '5551000002'], null, $director)['tutor'];
        $personas->vincularTutorAlumno($hermano1, $madreA, 'Madre', true, true, $director);
        $personas->vincularTutorAlumno($hermano2, $madreA, 'Madre', true, true, $director);
        $personas->vincularTutorAlumno($hermano2, $padreA, 'Padre', false, true, $director);

        // Familia B: 1 alumno y 1 tutor
        $alumnoB = $personas->crearAlumno(['matricula' => '403-PRI', 'nombre' => 'Valeria', 'apellido' => 'FamiliaB'], null, $director)['alumno'];
        $tutorB = $personas->crearTutor(['nombre_completo' => 'Rosa Madre B', 'telefono' => '5552000001'], null, $director)['tutor'];
        $personas->vincularTutorAlumno($alumnoB, $tutorB, 'Madre', true, true, $director);

        // Verificar directamente FamiliaService: Madre A y Padre A resuelven a la misma clave FAM:401-PRI,402-PRI
        $familiaService->limpiarCache();
        $this->assertSame('FAM:401-PRI,402-PRI', $familiaService->obtenerClaveFamilia($madreA));
        $this->assertSame('FAM:401-PRI,402-PRI', $familiaService->obtenerClaveFamilia($padreA));
        $this->assertSame('FAM:403-PRI', $familiaService->obtenerClaveFamilia($tutorB));
        $this->assertSame(2, $familiaService->contarFamiliasUnicas([$madreA, $padreA, $tutorB]));

        $fechaUnicaLocal = CarbonImmutable::now(RegistroAsistencias::ZONA_ESCOLAR)->subDays(3)->setTime(10, 0, 0);
        $fechaAmbiguaLocal = CarbonImmutable::now(RegistroAsistencias::ZONA_ESCOLAR)->subDays(1)->setTime(9, 0, 0);

        // Evento 1: único en su fecha escolar (convoca a los 3 tutores = 2 familias únicas)
        $evUnico = Evento::query()->create([
            'nombre_evento' => 'Junta Única Familias',
            'fecha_hora' => $fechaUnicaLocal->utc(),
            'estado' => 'programado',
            'creado_por_usuario_id' => $director->id,
        ]);

        // Eventos 2 y 3: DOS eventos activos en la misma fecha escolar (fecha ambigua)
        $evAmbiguoMatutino = Evento::query()->create([
            'nombre_evento' => 'Junta Matutina Ambigua',
            'fecha_hora' => $fechaAmbiguaLocal->utc(),
            'estado' => 'programado',
            'creado_por_usuario_id' => $director->id,
        ]);
        $evAmbiguoVespertino = Evento::query()->create([
            'nombre_evento' => 'Junta Vespertina Ambigua',
            'fecha_hora' => $fechaAmbiguaLocal->addHours(4)->utc(),
            'estado' => 'programado',
            'creado_por_usuario_id' => $director->id,
        ]);

        // Evento 4: cancelado (no debe aparecer en participacionEventos)
        Evento::query()->create([
            'nombre_evento' => 'Junta Cancelada',
            'fecha_hora' => $fechaAmbiguaLocal->addHours(6)->utc(),
            'estado' => 'cancelado',
            'creado_por_usuario_id' => $director->id,
        ]);

        foreach ([$evUnico, $evAmbiguoMatutino, $evAmbiguoVespertino] as $ev) {
            foreach ([$madreA, $padreA, $tutorB] as $tut) {
                EventoConvocatoria::query()->create([
                    'evento_id' => $ev->id,
                    'tutor_id' => $tut->id,
                    'estado' => 'pendiente',
                ]);
            }
        }

        /** @var SujetoAsistencia $sujMadreA */
        $sujMadreA = $madreA->sujetoAsistencia;
        /** @var SujetoAsistencia $sujPadreA */
        $sujPadreA = $padreA->sujetoAsistencia;
        /** @var SujetoAsistencia $sujTutorB */
        $sujTutorB = $tutorB->sujetoAsistencia;

        // En Evento 1 (fecha única): Madre A asiste con evento_id explícito y Padre A escanea sin evento_id el mismo día.
        // Deben contar como 2 tutores presentes pero 1 SOLA familia asistente (50% de 2 familias).
        $this->insertarAsistencia($sujMadreA, $fechaUnicaLocal, $evUnico, $director);
        $this->insertarAsistencia($sujPadreA, $fechaUnicaLocal->addMinutes(10), null, $director);

        // En fecha ambigua (Eventos 2 y 3):
        // Madre A asiste explícitamente al Matutino; Tutor B escanea sin evento_id (registro ambiguo, no se adivina).
        $this->insertarAsistencia($sujMadreA, $fechaAmbiguaLocal, $evAmbiguoMatutino, $director);
        $this->insertarAsistencia($sujTutorB, $fechaAmbiguaLocal->addHours(1), null, $director);

        $this->actingAs($director)
            ->get('/estadisticas')
            ->assertOk()
            ->assertInertia(function ($page) use ($evUnico, $evAmbiguoMatutino, $evAmbiguoVespertino): void {
                $page->has('participacionEventos', 3);

                /** @var array<int, array<string, mixed>> $eventos */
                $eventos = $page->toArray()['props']['participacionEventos'];
                $porId = collect($eventos)->keyBy('id');

                $e1 = $porId->get($evUnico->id);
                $this->assertNotNull($e1);
                $this->assertSame(2, $e1['convocados']);
                $this->assertSame(3, $e1['tutores_convocados']);
                $this->assertSame(1, $e1['asistentes']);
                $this->assertSame(2, $e1['tutores_asistentes']);
                $this->assertSame(1, $e1['asistentes_explicitos']);
                $this->assertSame(1, $e1['asistentes_historicos']);
                $this->assertFalse($e1['es_fecha_ambigua']);
                $this->assertSame(0, $e1['registros_ambiguos']);
                $this->assertSame(50, $e1['porcentaje']);

                $e2 = $porId->get($evAmbiguoMatutino->id);
                $this->assertNotNull($e2);
                $this->assertSame(2, $e2['convocados']);
                $this->assertSame(1, $e2['asistentes']);
                $this->assertSame(1, $e2['asistentes_explicitos']);
                $this->assertSame(0, $e2['asistentes_historicos']);
                $this->assertTrue($e2['es_fecha_ambigua']);
                $this->assertSame(1, $e2['registros_ambiguos']);
                $this->assertSame(50, $e2['porcentaje']);

                $e3 = $porId->get($evAmbiguoVespertino->id);
                $this->assertNotNull($e3);
                $this->assertSame(0, $e3['asistentes']);
                $this->assertTrue($e3['es_fecha_ambigua']);
                $this->assertSame(1, $e3['registros_ambiguos']);
                $this->assertSame(0, $e3['porcentaje']);
            });
    }
}
