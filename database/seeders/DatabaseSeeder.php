<?php

namespace Database\Seeders;

use App\Models\Alumno;
use App\Models\Asistencia;
use App\Models\Evento;
use App\Models\EventoConvocatoria;
use App\Models\Personal;
use App\Models\SujetoAsistencia;
use App\Models\Tutor;
use App\Models\User;
use App\Services\PersonasService;
use App\Services\RegistroAsistencias;
use Carbon\CarbonImmutable;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use RuntimeException;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Siembra cuentas sintéticas (Módulo 1) y padrón sintético (Módulo 2).
     * Bloqueado en entorno `production` para impedir datos de prueba en servidores reales.
     */
    public function run(): void
    {
        if (! app()->environment(['local', 'testing'])) {
            throw new RuntimeException('DatabaseSeeder de desarrollo no puede ejecutarse en entorno production.');
        }

        $cuentas = [
            [
                'nombre_completo' => 'Laura Méndez (Dirección Demo)',
                'correo' => 'director@cam48.local',
                'password' => 'Director#2026',
                'tipo_usuario' => 'Director',
            ],
            [
                'nombre_completo' => 'Sofía Herrera (Secretaría Demo)',
                'correo' => 'secretaria@cam48.local',
                'password' => 'Secretaria#2026',
                'tipo_usuario' => 'Secretaria',
            ],
            [
                'nombre_completo' => 'Carlos Ríos (Operador Demo)',
                'correo' => 'operador@cam48.local',
                'password' => 'Operador#2026',
                'tipo_usuario' => 'Operador',
            ],
        ];

        $director = null;
        foreach ($cuentas as $cuenta) {
            $usuario = User::query()->where('correo', $cuenta['correo'])->first() ?? new User;
            $usuario->nombre_completo = $cuenta['nombre_completo'];
            $usuario->correo = $cuenta['correo'];
            $usuario->password = Hash::make($cuenta['password']);
            $usuario->tipo_usuario = $cuenta['tipo_usuario'];
            $usuario->email_verified_at = now();
            $usuario->save();

            if ($cuenta['tipo_usuario'] === 'Director') {
                $director = $usuario;
            }
        }

        /** @var PersonasService $personas */
        $personas = app(PersonasService::class);

        $alumnosDemo = [
            [
                'matricula' => '001-PRI',
                'nombre' => 'Mateo',
                'apellido' => 'López Rivera',
                'sexo' => 'M',
                'curp' => 'LORM160412HCLPR001',
                'fecha_nacimiento' => '2016-04-12',
                'edad' => 10,
                'nivel_educativo' => 'Primaria',
                'grado' => '3',
                'grupo' => 'A',
                'discapacidad' => 'Trastorno del espectro autista',
                'comentarios' => 'Alumno sintético con cero inicial en matrícula.',
            ],
            [
                'matricula' => '002-SEC',
                'nombre' => 'Valentina',
                'apellido' => 'Morales Cruz',
                'sexo' => 'F',
                'curp' => 'MOCV130825MCLCR002',
                'fecha_nacimiento' => '2013-08-25',
                'edad' => 13,
                'nivel_educativo' => 'Secundaria',
                'grado' => '1',
                'grupo' => 'B',
                'discapacidad' => 'Discapacidad motriz',
                'comentarios' => 'Registro sintético de prueba.',
            ],
            [
                'matricula' => '010-PRE',
                'nombre' => 'Santiago',
                'apellido' => 'López Rivera',
                'sexo' => 'M',
                'curp' => 'LORS210205HCLPR010',
                'fecha_nacimiento' => '2021-02-05',
                'edad' => 5,
                'nivel_educativo' => 'Preescolar',
                'grado' => '2',
                'grupo' => 'A',
                'discapacidad' => 'Lenguaje y comunicación',
                'comentarios' => 'Hermano sintético para probar vínculos múltiples.',
            ],
            [
                'matricula' => '015-LAB',
                'nombre' => 'Camila',
                'apellido' => 'Domínguez Solís',
                'sexo' => 'F',
                'curp' => 'DOSC081118MCLSR015',
                'fecha_nacimiento' => '2008-11-18',
                'edad' => 18,
                'nivel_educativo' => 'Formación Laboral',
                'grado' => 'Taller',
                'grupo' => 'A',
                'discapacidad' => 'Discapacidad intelectual',
                'comentarios' => 'Taller laboral sintético.',
            ],
        ];

        $alumnosCreados = [];
        foreach ($alumnosDemo as $datos) {
            $existente = Alumno::query()->where('matricula', $datos['matricula'])->first();
            if ($existente === null) {
                $res = $personas->crearAlumno($datos, null, $director);
                $alumnosCreados[$datos['matricula']] = $res['alumno'];
            } else {
                $alumnosCreados[$datos['matricula']] = $existente;
            }
        }

        if (Tutor::query()->count() === 0) {
            $tutor1 = $personas->crearTutor([
                'nombre_completo' => 'Elena Rivera Campos',
                'telefono' => '5510002001',
                'correo' => 'elena.rivera@ejemplo.local',
                'parentesco' => 'Madre',
                'telegram_chat_id' => '900001001',
                'matricula_alumno' => '001-PRI',
                'es_tutor_principal' => true,
                'contacto_secundario_nombre' => 'Jorge López Pérez',
                'contacto_secundario_parentesco' => 'Padre',
                'contacto_secundario_telefono' => '5510002002',
                'contacto_secundario_autorizado' => true,
            ], null, $director)['tutor'];

            if (isset($alumnosCreados['010-PRE'])) {
                $personas->vincularTutorAlumno(
                    alumno: $alumnosCreados['010-PRE'],
                    tutor: $tutor1,
                    parentesco: 'Madre',
                    esPrincipal: true,
                    autorizadoRecoger: true,
                    actor: $director,
                    motivo: 'Vínculo familiar de hermanos',
                );
            }

            $personas->crearTutor([
                'nombre_completo' => 'Roberto Morales Vega',
                'telefono' => '5510003001',
                'correo' => 'roberto.morales@ejemplo.local',
                'parentesco' => 'Padre',
                'matricula_alumno' => '002-SEC',
                'es_tutor_principal' => true,
            ], null, $director);
        }

        $personalDemo = [
            [
                'identificador_institucional' => '007',
                'nombre_completo' => 'Patricia Navarro Gómez',
                'correo' => 'patricia.navarro@cam48.local',
                'telefono' => '5510004007',
                'categoria' => 'Docente Educación Especial',
                'funcion' => 'Maestra de grupo Primaria',
                'grado_grupo' => '3A',
            ],
            [
                'identificador_institucional' => '012',
                'nombre_completo' => 'Héctor Vargas León',
                'correo' => 'hector.vargas@cam48.local',
                'telefono' => '5510004012',
                'categoria' => 'Equipo de Apoyo',
                'funcion' => 'Psicología Educativa',
                'grado_grupo' => 'General',
            ],
        ];

        foreach ($personalDemo as $item) {
            if (! Personal::query()->where('identificador_institucional', $item['identificador_institucional'])->exists()) {
                $personas->crearPersonal($item, null, $director);
            }
        }

        if (Evento::query()->count() === 0) {
            $evento = Evento::query()->create([
                'nombre_evento' => 'Junta de Seguimiento Trimestral',
                'descripcion' => 'Revisión de avances académicos y entrega de reportes de atención.',
                'fecha_hora' => now('America/Mexico_City')->addDays(3)->setTime(9, 0)->utc(),
                'ubicacion' => 'Auditorio CAM #48',
                'estado' => 'programado',
                'creado_por_usuario_id' => $director?->id,
            ]);

            foreach (Tutor::query()->where('activo', true)->with('alumnos')->get() as $tutor) {
                EventoConvocatoria::query()->firstOrCreate(
                    [
                        'evento_id' => $evento->id,
                        'tutor_id' => $tutor->id,
                    ],
                    [
                        'alumno_id' => $tutor->alumnos->first()?->id,
                        'notificado' => false,
                        'asistio' => false,
                    ],
                );
            }

            // Evento escolar reciente para visualizar comparativa de familias en Estadísticas
            $eventoReciente = Evento::query()->create([
                'nombre_evento' => 'Taller de Inclusión y Familias',
                'descripcion' => 'Sesión informativa sintética para pruebas de métricas de asistencia.',
                'fecha_hora' => now('America/Mexico_City')->subDays(2)->setTime(10, 0)->utc(),
                'ubicacion' => 'Auditorio CAM #48',
                'estado' => 'realizado',
                'creado_por_usuario_id' => $director?->id,
            ]);

            foreach (Tutor::query()->where('activo', true)->with('alumnos')->get() as $tutor) {
                EventoConvocatoria::query()->firstOrCreate(
                    [
                        'evento_id' => $eventoReciente->id,
                        'tutor_id' => $tutor->id,
                    ],
                    [
                        'alumno_id' => $tutor->alumnos->first()?->id,
                        'notificado' => true,
                        'asistio' => false,
                    ],
                );
            }

            // Junta programada para HOY para probar la detección automática por QR de padres
            $ahoraLocal = CarbonImmutable::now(RegistroAsistencias::ZONA_ESCOLAR);
            $horaJuntaHoy = $ahoraLocal->addHour();
            if ($horaJuntaHoy->toDateString() !== $ahoraLocal->toDateString()) {
                $horaJuntaHoy = $ahoraLocal->setTime(23, 30);
            }

            $eventoHoy = Evento::query()->create([
                'nombre_evento' => 'Junta Informativa de Padres',
                'descripcion' => 'Junta activa hoy con vinculación automática al escanear credencial QR del tutor.',
                'fecha_hora' => $horaJuntaHoy->utc(),
                'ubicacion' => 'Patio Central CAM #48',
                'estado' => 'programado',
                'creado_por_usuario_id' => $director?->id,
            ]);

            foreach (Tutor::query()->where('activo', true)->with('alumnos')->get() as $tutor) {
                EventoConvocatoria::query()->firstOrCreate(
                    [
                        'evento_id' => $eventoHoy->id,
                        'tutor_id' => $tutor->id,
                    ],
                    [
                        'alumno_id' => $tutor->alumnos->first()?->id,
                        'notificado' => true,
                        'asistio' => false,
                    ],
                );
            }

            // Registros sintéticos en 3 jornadas para dar vida real a gráficas y Top Padres en dev
            if (Asistencia::query()->count() === 0) {
                /** @var RegistroAsistencias $registro */
                $registro = app(RegistroAsistencias::class);
                $ahoraLocal = CarbonImmutable::now(RegistroAsistencias::ZONA_ESCOLAR);

                $sujetosAlumno = SujetoAsistencia::query()->where('tipo_sujeto', 'Alumno')->orderBy('id')->get();
                $sujetosTutor = SujetoAsistencia::query()->where('tipo_sujeto', 'Tutor')->orderBy('id')->get();
                $sujetoPersonal = SujetoAsistencia::query()->where('tipo_sujeto', 'Personal')->orderBy('id')->first();

                // Hace 2 días (jornada del Taller)
                $diaMinus2 = $ahoraLocal->subDays(2)->setTime(8, 15)->utc();
                foreach ($sujetosAlumno->take(3) as $sa) {
                    $registro->registrarManual($sa, null, $director, 'Semilla sintética', null, $diaMinus2);
                }
                if ($sujetosTutor->isNotEmpty()) {
                    $registro->registrarManual($sujetosTutor[0], $eventoReciente->id, $director, 'Asistencia a taller', null, $ahoraLocal->subDays(2)->setTime(10, 5)->utc());
                }
                if ($sujetoPersonal !== null) {
                    $registro->registrarManual($sujetoPersonal, null, $director, 'Semilla sintética', null, $diaMinus2);
                }

                // Ayer
                $diaMinus1 = $ahoraLocal->subDay()->setTime(8, 10)->utc();
                foreach ($sujetosAlumno->take(4) as $sa) {
                    $registro->registrarManual($sa, null, $director, 'Semilla sintética', null, $diaMinus1);
                }
                if ($sujetosTutor->count() >= 1) {
                    $registro->registrarManual($sujetosTutor[0], null, $director, 'Entrega escolar', null, $diaMinus1);
                }
                if ($sujetosTutor->count() >= 2) {
                    $registro->registrarManual($sujetosTutor[1], null, $director, 'Entrega escolar', null, $diaMinus1);
                }

                // Hoy (1 alumno presente para reflejar 25% y 3 pendientes en Dashboard y Estadísticas)
                if ($sujetosAlumno->isNotEmpty()) {
                    $registro->registrarManual($sujetosAlumno[0], null, $director, 'Pase de lista del día', null, $ahoraLocal->setTime(8, 5)->utc());
                }
            }
        }
    }
}
