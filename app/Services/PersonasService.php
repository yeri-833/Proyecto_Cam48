<?php

namespace App\Services;

use App\Models\Alumno;
use App\Models\AlumnoTutorHistorial;
use App\Models\ConciliacionPendiente;
use App\Models\Persona;
use App\Models\Personal;
use App\Models\SujetoAsistencia;
use App\Models\Tutor;
use App\Models\TutorContactoSecundario;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

class PersonasService
{
    public function __construct(
        private readonly FotoPrivadaService $fotos,
    ) {}

    /**
     * Evalúa coincidencias ambiguas sin fusionar personas automáticamente.
     *
     * @param  array<string, mixed>  $candidato
     */
    public function registrarConciliacionSiAmbiguo(
        string $tipoEntidad,
        string $nombreCompleto,
        ?string $curp,
        ?string $telefono,
        array $candidato,
        ?int $excluirPersonaId = null,
    ): ?ConciliacionPendiente {
        $nombreNormalizado = $this->normalizarTexto($nombreCompleto);
        $curpNormalizada = $curp !== null && trim($curp) !== '' ? strtoupper(trim($curp)) : null;
        $telefonoNormalizado = $telefono !== null && trim($telefono) !== '' ? preg_replace('/\D+/', '', $telefono) : null;

        $personaSimilar = Persona::query()
            ->when($excluirPersonaId !== null, static fn ($q) => $q->where('id', '!=', $excluirPersonaId))
            ->where(function ($q) use ($nombreNormalizado, $telefonoNormalizado): void {
                $q->whereRaw('UPPER(TRIM(nombre_completo)) = ?', [$nombreNormalizado]);
                if ($telefonoNormalizado !== null && strlen($telefonoNormalizado) >= 7) {
                    $q->orWhereRaw("REPLACE(REPLACE(REPLACE(COALESCE(telefono, ''), ' ', ''), '-', ''), '+', '') = ?", [$telefonoNormalizado]);
                }
            })
            ->first();

        if ($personaSimilar === null) {
            return null;
        }

        if ($curpNormalizada !== null && $personaSimilar->curp === $curpNormalizada) {
            return null;
        }

        $motivo = $this->normalizarTexto($personaSimilar->nombre_completo) === $nombreNormalizado
            ? 'nombre_similar'
            : 'telefono_compartido';

        return ConciliacionPendiente::query()->create([
            'tipo_entidad' => $tipoEntidad,
            'motivo' => $motivo,
            'candidato_datos' => $candidato,
            'persona_existente_id' => $personaSimilar->id,
            'estado' => 'pendiente',
        ]);
    }

    /**
     * @param  array<string, mixed>  $datos
     * @return array{alumno: Alumno, conciliacion: ConciliacionPendiente|null}
     */
    public function crearAlumno(array $datos, ?UploadedFile $foto = null, ?User $actor = null): array
    {
        $matricula = trim((string) $datos['matricula']);
        $nombre = mb_strtoupper(trim((string) $datos['nombre']));
        $apellido = mb_strtoupper(trim((string) $datos['apellido']));
        $nombreCompleto = trim($nombre.' '.$apellido);
        $curp = isset($datos['curp']) && trim((string) $datos['curp']) !== ''
            ? strtoupper(trim((string) $datos['curp']))
            : null;

        return DB::transaction(function () use ($datos, $foto, $actor, $matricula, $nombre, $apellido, $nombreCompleto, $curp): array {
            $conciliacion = $this->registrarConciliacionSiAmbiguo(
                tipoEntidad: 'Alumno',
                nombreCompleto: $nombreCompleto,
                curp: $curp,
                telefono: null,
                candidato: [
                    'matricula' => $matricula,
                    'nombre_completo' => $nombreCompleto,
                    'curp' => $curp,
                ],
            );

            $rutaFoto = $foto !== null ? $this->fotos->guardar($foto, 'alumnos') : null;

            $persona = Persona::query()->create([
                'nombre' => $nombre,
                'apellido' => $apellido,
                'nombre_completo' => $nombreCompleto,
                'curp' => $curp,
                'foto_perfil' => $rutaFoto,
                'activo' => true,
            ]);

            $alumno = Alumno::query()->create([
                'persona_id' => $persona->id,
                'matricula' => $matricula,
                'sexo' => ($datos['sexo'] ?? 'M') === 'F' ? 'F' : 'M',
                'fecha_nacimiento' => ! empty($datos['fecha_nacimiento']) ? $datos['fecha_nacimiento'] : null,
                'edad' => isset($datos['edad']) && $datos['edad'] !== '' ? (int) $datos['edad'] : null,
                'nivel_educativo' => ! empty($datos['nivel_educativo']) ? trim((string) $datos['nivel_educativo']) : null,
                'grado' => ! empty($datos['grado']) ? trim((string) $datos['grado']) : null,
                'grupo' => ! empty($datos['grupo']) ? mb_strtoupper(trim((string) $datos['grupo'])) : null,
                'discapacidad' => ! empty($datos['discapacidad']) ? trim((string) $datos['discapacidad']) : null,
                'comentarios' => ! empty($datos['comentarios']) ? trim((string) $datos['comentarios']) : null,
                'activo' => true,
            ]);

            SujetoAsistencia::query()->create([
                'tipo_sujeto' => 'Alumno',
                'identificador_qr' => $alumno->matricula,
                'alumno_id' => $alumno->id,
                'activo' => true,
            ]);

            AuditoriaAcceso::registrar(
                actorUsuarioId: $actor?->id,
                accion: 'alumno.creado',
                entidad: 'alumnos',
                referenciaInterna: "matricula:{$alumno->matricula}",
            );

            return [
                'alumno' => $alumno->load(['persona', 'sujetoAsistencia']),
                'conciliacion' => $conciliacion,
            ];
        });
    }

    /**
     * @param  array<string, mixed>  $datos
     */
    public function actualizarAlumno(Alumno $alumno, array $datos, ?UploadedFile $foto = null, ?User $actor = null): Alumno
    {
        return DB::transaction(function () use ($alumno, $datos, $foto, $actor): Alumno {
            $persona = $alumno->persona;

            $nombre = mb_strtoupper(trim((string) $datos['nombre']));
            $apellido = mb_strtoupper(trim((string) $datos['apellido']));
            $nombreCompleto = trim($nombre.' '.$apellido);

            $datosPersona = [
                'nombre' => $nombre,
                'apellido' => $apellido,
                'nombre_completo' => $nombreCompleto,
            ];

            if (array_key_exists('curp', $datos)) {
                $curpValor = trim((string) ($datos['curp'] ?? ''));
                if ($curpValor !== '') {
                    $datosPersona['curp'] = strtoupper($curpValor);
                } elseif (! empty($datos['borrar_curp'])) {
                    $datosPersona['curp'] = null;
                }
            }

            if ($foto !== null) {
                $datosPersona['foto_perfil'] = $this->fotos->guardar($foto, 'alumnos', $persona->foto_perfil);
            }

            $persona->update($datosPersona);

            $datosAlumno = [
                'sexo' => ($datos['sexo'] ?? $alumno->sexo) === 'F' ? 'F' : 'M',
                'nivel_educativo' => array_key_exists('nivel_educativo', $datos)
                    ? (trim((string) ($datos['nivel_educativo'] ?? '')) ?: null)
                    : $alumno->nivel_educativo,
                'grado' => array_key_exists('grado', $datos)
                    ? (trim((string) ($datos['grado'] ?? '')) ?: null)
                    : $alumno->grado,
                'grupo' => array_key_exists('grupo', $datos)
                    ? (trim((string) ($datos['grupo'] ?? '')) !== '' ? mb_strtoupper(trim((string) $datos['grupo'])) : null)
                    : $alumno->grupo,
            ];

            if (array_key_exists('fecha_nacimiento', $datos) && ! empty($datos['fecha_nacimiento'])) {
                $datosAlumno['fecha_nacimiento'] = $datos['fecha_nacimiento'];
            } elseif (! empty($datos['borrar_fecha_nacimiento'])) {
                $datosAlumno['fecha_nacimiento'] = null;
            }

            if (array_key_exists('edad', $datos) && $datos['edad'] !== null && $datos['edad'] !== '') {
                $datosAlumno['edad'] = (int) $datos['edad'];
            } elseif (! empty($datos['borrar_edad'])) {
                $datosAlumno['edad'] = null;
            }

            if (array_key_exists('discapacidad', $datos) && trim((string) ($datos['discapacidad'] ?? '')) !== '') {
                $datosAlumno['discapacidad'] = trim((string) $datos['discapacidad']);
            } elseif (! empty($datos['borrar_discapacidad'])) {
                $datosAlumno['discapacidad'] = null;
            }

            if (array_key_exists('comentarios', $datos) && trim((string) ($datos['comentarios'] ?? '')) !== '') {
                $datosAlumno['comentarios'] = trim((string) $datos['comentarios']);
            } elseif (! empty($datos['borrar_comentarios'])) {
                $datosAlumno['comentarios'] = null;
            }

            if (array_key_exists('activo', $datos) && $datos['activo'] !== null) {
                $datosAlumno['activo'] = (bool) $datos['activo'];
            }

            $alumno->update($datosAlumno);

            if ($alumno->sujetoAsistencia !== null) {
                $alumno->sujetoAsistencia->update(['activo' => $alumno->activo]);
            }

            AuditoriaAcceso::registrar(
                actorUsuarioId: $actor?->id,
                accion: 'alumno.actualizado',
                entidad: 'alumnos',
                referenciaInterna: "matricula:{$alumno->matricula}",
            );

            return $alumno->fresh(['persona', 'tutores.persona', 'sujetoAsistencia']) ?? $alumno;
        });
    }

    /**
     * @param  array<string, mixed>  $datos
     * @return array{tutor: Tutor, conciliacion: ConciliacionPendiente|null}
     */
    public function crearTutor(array $datos, ?UploadedFile $foto = null, ?User $actor = null): array
    {
        $nombreCompleto = mb_strtoupper(trim((string) $datos['nombre_completo']));
        $partes = preg_split('/\s+/', $nombreCompleto, 2) ?: [$nombreCompleto];
        $nombre = $partes[0];
        $apellido = $partes[1] ?? '';
        $telefono = trim((string) ($datos['telefono'] ?? ''));

        return DB::transaction(function () use ($datos, $foto, $actor, $nombre, $apellido, $nombreCompleto, $telefono): array {
            $conciliacion = $this->registrarConciliacionSiAmbiguo(
                tipoEntidad: 'Tutor',
                nombreCompleto: $nombreCompleto,
                curp: null,
                telefono: $telefono !== '' ? $telefono : null,
                candidato: [
                    'nombre_completo' => $nombreCompleto,
                    'telefono' => $telefono,
                    'correo' => $datos['correo'] ?? null,
                ],
            );

            $rutaFoto = $foto !== null ? $this->fotos->guardar($foto, 'tutores') : null;

            $persona = Persona::query()->create([
                'nombre' => $nombre,
                'apellido' => $apellido,
                'nombre_completo' => $nombreCompleto,
                'correo' => ! empty($datos['correo']) ? strtolower(trim((string) $datos['correo'])) : null,
                'telefono' => $telefono !== '' ? $telefono : null,
                'foto_perfil' => $rutaFoto,
                'activo' => true,
            ]);

            $tutor = Tutor::query()->create([
                'persona_id' => $persona->id,
                'parentesco_predeterminado' => ! empty($datos['parentesco']) ? trim((string) $datos['parentesco']) : 'Tutor',
                'telegram_chat_id' => ! empty($datos['telegram_chat_id']) ? trim((string) $datos['telegram_chat_id']) : null,
                'whatsapp_telefono' => ! empty($datos['whatsapp_telefono']) ? trim((string) $datos['whatsapp_telefono']) : ($telefono !== '' ? $telefono : null),
                'activo' => true,
            ]);

            SujetoAsistencia::query()->create([
                'tipo_sujeto' => 'Tutor',
                'identificador_qr' => (string) $tutor->id,
                'tutor_id' => $tutor->id,
                'activo' => true,
            ]);

            if (! empty($datos['matricula_alumno'])) {
                $alumno = Alumno::query()->where('matricula', trim((string) $datos['matricula_alumno']))->first();
                if ($alumno !== null) {
                    $this->vincularTutorAlumno(
                        alumno: $alumno,
                        tutor: $tutor,
                        parentesco: $tutor->parentesco_predeterminado,
                        esPrincipal: (bool) ($datos['es_tutor_principal'] ?? true),
                        autorizadoRecoger: (bool) ($datos['autorizado_recoger'] ?? true),
                        actor: $actor,
                        motivo: 'Alta inicial de tutor',
                    );
                }
            }

            if (! empty($datos['contacto_secundario_nombre']) && ! empty($datos['contacto_secundario_telefono'])) {
                TutorContactoSecundario::query()->create([
                    'tutor_id' => $tutor->id,
                    'nombre' => mb_strtoupper(trim((string) $datos['contacto_secundario_nombre'])),
                    'parentesco' => ! empty($datos['contacto_secundario_parentesco'])
                        ? trim((string) $datos['contacto_secundario_parentesco'])
                        : 'Contacto alterno',
                    'telefono' => trim((string) $datos['contacto_secundario_telefono']),
                    'autorizado_recoger' => (bool) ($datos['contacto_secundario_autorizado'] ?? false),
                ]);
            }

            AuditoriaAcceso::registrar(
                actorUsuarioId: $actor?->id,
                accion: 'tutor.creado',
                entidad: 'tutores',
                referenciaInterna: "tutor:{$tutor->id}",
            );

            return [
                'tutor' => $tutor->load(['persona', 'alumnos.persona', 'contactosSecundarios', 'sujetoAsistencia']),
                'conciliacion' => $conciliacion,
            ];
        });
    }

    /**
     * @param  array<string, mixed>  $datos
     */
    public function actualizarTutor(Tutor $tutor, array $datos, ?UploadedFile $foto = null, ?User $actor = null): Tutor
    {
        return DB::transaction(function () use ($tutor, $datos, $foto, $actor): Tutor {
            $persona = $tutor->persona;
            $nombreCompleto = mb_strtoupper(trim((string) $datos['nombre_completo']));
            $partes = preg_split('/\s+/', $nombreCompleto, 2) ?: [$nombreCompleto];

            $datosPersona = [
                'nombre' => $partes[0],
                'apellido' => $partes[1] ?? '',
                'nombre_completo' => $nombreCompleto,
                'telefono' => trim((string) ($datos['telefono'] ?? '')) ?: null,
                'correo' => ! empty($datos['correo']) ? strtolower(trim((string) $datos['correo'])) : null,
            ];

            if ($foto !== null) {
                $datosPersona['foto_perfil'] = $this->fotos->guardar($foto, 'tutores', $persona->foto_perfil);
            }

            $persona->update($datosPersona);

            $tutor->update([
                'parentesco_predeterminado' => ! empty($datos['parentesco']) ? trim((string) $datos['parentesco']) : $tutor->parentesco_predeterminado,
                'telegram_chat_id' => array_key_exists('telegram_chat_id', $datos)
                    ? (trim((string) ($datos['telegram_chat_id'] ?? '')) ?: null)
                    : $tutor->telegram_chat_id,
                'whatsapp_telefono' => array_key_exists('whatsapp_telefono', $datos)
                    ? (trim((string) ($datos['whatsapp_telefono'] ?? '')) ?: null)
                    : $tutor->whatsapp_telefono,
            ]);

            AuditoriaAcceso::registrar(
                actorUsuarioId: $actor?->id,
                accion: 'tutor.actualizado',
                entidad: 'tutores',
                referenciaInterna: "tutor:{$tutor->id}",
            );

            return $tutor->fresh(['persona', 'alumnos.persona', 'contactosSecundarios']) ?? $tutor;
        });
    }

    public function vincularTutorAlumno(
        Alumno $alumno,
        Tutor $tutor,
        string $parentesco = 'Tutor',
        bool $esPrincipal = false,
        bool $autorizadoRecoger = true,
        ?User $actor = null,
        ?string $motivo = null,
    ): void {
        DB::transaction(function () use ($alumno, $tutor, $parentesco, $esPrincipal, $autorizadoRecoger, $actor, $motivo): void {
            // Serializar asignaciones concurrentes de tutor principal sobre el mismo alumno
            Alumno::query()->whereKey($alumno->id)->lockForUpdate()->first();

            if ($esPrincipal) {
                DB::table('alumno_tutor')
                    ->where('alumno_id', $alumno->id)
                    ->where('tutor_id', '!=', $tutor->id)
                    ->where('es_tutor_principal', true)
                    ->update(['es_tutor_principal' => false, 'updated_at' => now()]);
            }

            $existe = DB::table('alumno_tutor')
                ->where('alumno_id', $alumno->id)
                ->where('tutor_id', $tutor->id)
                ->first();

            if ($existe === null) {
                DB::table('alumno_tutor')->insert([
                    'alumno_id' => $alumno->id,
                    'tutor_id' => $tutor->id,
                    'parentesco' => $parentesco,
                    'es_tutor_principal' => $esPrincipal,
                    'autorizado_recoger' => $autorizadoRecoger,
                    'activo' => true,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
                $accion = $esPrincipal ? 'principal_asignado' : 'vinculado';
            } else {
                DB::table('alumno_tutor')
                    ->where('id', $existe->id)
                    ->update([
                        'parentesco' => $parentesco,
                        'es_tutor_principal' => $esPrincipal,
                        'autorizado_recoger' => $autorizadoRecoger,
                        'activo' => true,
                        'updated_at' => now(),
                    ]);
                $accion = $esPrincipal ? 'principal_asignado' : 'actualizado';
            }

            AlumnoTutorHistorial::query()->create([
                'alumno_id' => $alumno->id,
                'tutor_id' => $tutor->id,
                'accion' => $accion,
                'parentesco' => $parentesco,
                'es_tutor_principal' => $esPrincipal,
                'actor_usuario_id' => $actor?->id,
                'motivo' => $motivo,
                'ocurrio_en' => now(),
            ]);
        });
    }

    public function desvincularTutorAlumno(
        Alumno $alumno,
        Tutor $tutor,
        ?User $actor = null,
        ?string $motivo = null,
    ): void {
        DB::transaction(function () use ($alumno, $tutor, $actor, $motivo): void {
            DB::table('alumno_tutor')
                ->where('alumno_id', $alumno->id)
                ->where('tutor_id', $tutor->id)
                ->update([
                    'activo' => false,
                    'es_tutor_principal' => false,
                    'updated_at' => now(),
                ]);

            AlumnoTutorHistorial::query()->create([
                'alumno_id' => $alumno->id,
                'tutor_id' => $tutor->id,
                'accion' => 'desvinculado',
                'parentesco' => null,
                'es_tutor_principal' => false,
                'actor_usuario_id' => $actor?->id,
                'motivo' => $motivo ?? 'Desvinculación operativa',
                'ocurrio_en' => now(),
            ]);
        });
    }

    /**
     * @param  array<string, mixed>  $datos
     */
    public function crearPersonal(array $datos, ?UploadedFile $foto = null, ?User $actor = null): Personal
    {
        $identificador = trim((string) $datos['identificador_institucional']);
        $nombreCompleto = mb_strtoupper(trim((string) $datos['nombre_completo']));
        $partes = preg_split('/\s+/', $nombreCompleto, 2) ?: [$nombreCompleto];

        return DB::transaction(function () use ($datos, $foto, $actor, $identificador, $nombreCompleto, $partes): Personal {
            $rutaFoto = $foto !== null ? $this->fotos->guardar($foto, 'personal') : null;

            $persona = Persona::query()->create([
                'nombre' => $partes[0],
                'apellido' => $partes[1] ?? '',
                'nombre_completo' => $nombreCompleto,
                'correo' => ! empty($datos['correo']) ? strtolower(trim((string) $datos['correo'])) : null,
                'telefono' => ! empty($datos['telefono']) ? trim((string) $datos['telefono']) : null,
                'foto_perfil' => $rutaFoto,
                'activo' => true,
            ]);

            $personal = Personal::query()->create([
                'persona_id' => $persona->id,
                'identificador_institucional' => $identificador,
                'rfc' => ! empty($datos['rfc']) ? strtoupper(trim((string) $datos['rfc'])) : null,
                'categoria' => ! empty($datos['categoria']) ? trim((string) $datos['categoria']) : null,
                'funcion' => ! empty($datos['funcion']) ? trim((string) $datos['funcion']) : null,
                'plaza' => ! empty($datos['plaza']) ? trim((string) $datos['plaza']) : null,
                'grado_grupo' => ! empty($datos['grado_grupo']) ? trim((string) $datos['grado_grupo']) : null,
                'telegram_chat_id' => ! empty($datos['telegram_chat_id']) ? trim((string) $datos['telegram_chat_id']) : null,
                'activo' => true,
            ]);

            SujetoAsistencia::query()->create([
                'tipo_sujeto' => 'Personal',
                'identificador_qr' => $personal->identificador_institucional,
                'personal_id' => $personal->id,
                'activo' => true,
            ]);

            AuditoriaAcceso::registrar(
                actorUsuarioId: $actor?->id,
                accion: 'personal.creado',
                entidad: 'personal',
                referenciaInterna: "id:{$personal->identificador_institucional}",
            );

            return $personal->load(['persona', 'sujetoAsistencia']);
        });
    }

    /**
     * @param  array<string, mixed>  $datos
     */
    public function actualizarPersonal(Personal $personal, array $datos, ?UploadedFile $foto = null, ?User $actor = null): Personal
    {
        return DB::transaction(function () use ($personal, $datos, $foto, $actor): Personal {
            $persona = $personal->persona;
            $nombreCompleto = mb_strtoupper(trim((string) $datos['nombre_completo']));
            $partes = preg_split('/\s+/', $nombreCompleto, 2) ?: [$nombreCompleto];

            $datosPersona = [
                'nombre' => $partes[0],
                'apellido' => $partes[1] ?? '',
                'nombre_completo' => $nombreCompleto,
                'correo' => ! empty($datos['correo']) ? strtolower(trim((string) $datos['correo'])) : null,
                'telefono' => ! empty($datos['telefono']) ? trim((string) $datos['telefono']) : null,
            ];

            if ($foto !== null) {
                $datosPersona['foto_perfil'] = $this->fotos->guardar($foto, 'personal', $persona->foto_perfil);
            }

            $persona->update($datosPersona);

            $personal->update([
                'rfc' => ! empty($datos['rfc']) ? strtoupper(trim((string) $datos['rfc'])) : null,
                'categoria' => ! empty($datos['categoria']) ? trim((string) $datos['categoria']) : null,
                'funcion' => ! empty($datos['funcion']) ? trim((string) $datos['funcion']) : null,
                'plaza' => ! empty($datos['plaza']) ? trim((string) $datos['plaza']) : null,
                'grado_grupo' => ! empty($datos['grado_grupo']) ? trim((string) $datos['grado_grupo']) : null,
                'telegram_chat_id' => ! empty($datos['telegram_chat_id']) ? trim((string) $datos['telegram_chat_id']) : null,
            ]);

            AuditoriaAcceso::registrar(
                actorUsuarioId: $actor?->id,
                accion: 'personal.actualizado',
                entidad: 'personal',
                referenciaInterna: "id:{$personal->identificador_institucional}",
            );

            return $personal->fresh(['persona', 'sujetoAsistencia']) ?? $personal;
        });
    }

    public function desactivarPersonal(Personal $personal, ?User $actor = null): void
    {
        DB::transaction(function () use ($personal, $actor): void {
            $personal->update(['activo' => false]);
            if ($personal->sujetoAsistencia !== null) {
                $personal->sujetoAsistencia->update(['activo' => false]);
            }

            AuditoriaAcceso::registrar(
                actorUsuarioId: $actor?->id,
                accion: 'personal.desactivado',
                entidad: 'personal',
                referenciaInterna: "id:{$personal->identificador_institucional}",
            );
        });
    }

    private function normalizarTexto(string $texto): string
    {
        $colapsado = preg_replace('/\s+/', ' ', trim($texto)) ?? trim($texto);

        return mb_strtoupper($colapsado);
    }
}
