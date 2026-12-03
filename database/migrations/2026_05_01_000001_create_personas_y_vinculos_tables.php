<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('personas', function (Blueprint $table): void {
            $table->engine = 'InnoDB';
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_unicode_ci';

            $table->id();
            $table->string('nombre', 120);
            $table->string('apellido', 120)->default('');
            $table->string('nombre_completo', 255);
            $table->string('curp', 18)->nullable()->unique('personas_curp_unique');
            $table->string('correo', 191)->nullable();
            $table->string('telefono', 30)->nullable();
            $table->string('foto_perfil', 255)->nullable();
            $table->boolean('activo')->default(true);
            $table->timestamps();

            $table->index('nombre_completo', 'personas_nombre_completo_idx');
            $table->index('telefono', 'personas_telefono_idx');
        });

        Schema::create('alumnos', function (Blueprint $table): void {
            $table->engine = 'InnoDB';
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_unicode_ci';

            $table->id();
            $table->foreignId('persona_id')
                ->unique('alumnos_persona_unique')
                ->constrained('personas')
                ->restrictOnDelete();
            $table->string('matricula', 32)
                ->collation('utf8mb4_nopad_bin')
                ->unique('alumnos_matricula_unique');
            $table->enum('sexo', ['M', 'F'])->default('M');
            $table->date('fecha_nacimiento')->nullable();
            $table->unsignedTinyInteger('edad')->nullable();
            $table->string('nivel_educativo', 60)->nullable();
            $table->string('grado', 20)->nullable();
            $table->string('grupo', 15)->nullable();
            $table->string('discapacidad', 150)->nullable();
            $table->text('comentarios')->nullable();
            $table->boolean('activo')->default(true);
            $table->timestamps();

            $table->index(['activo', 'nivel_educativo', 'grado', 'grupo'], 'alumnos_escolar_idx');
        });

        Schema::create('tutores', function (Blueprint $table): void {
            $table->engine = 'InnoDB';
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_unicode_ci';

            $table->id();
            $table->foreignId('persona_id')
                ->unique('tutores_persona_unique')
                ->constrained('personas')
                ->restrictOnDelete();
            $table->string('parentesco_predeterminado', 60)->default('Tutor');
            $table->string('telegram_chat_id', 100)->nullable();
            $table->string('whatsapp_telefono', 30)->nullable();
            $table->boolean('activo')->default(true);
            $table->timestamps();
        });

        Schema::create('personal', function (Blueprint $table): void {
            $table->engine = 'InnoDB';
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_unicode_ci';

            $table->id();
            $table->foreignId('persona_id')
                ->unique('personal_persona_unique')
                ->constrained('personas')
                ->restrictOnDelete();
            $table->string('identificador_institucional', 32)
                ->collation('utf8mb4_nopad_bin')
                ->unique('personal_identificador_unique');
            $table->string('rfc', 50)->nullable();
            $table->string('categoria', 100)->nullable();
            $table->string('funcion', 150)->nullable();
            $table->string('plaza', 100)->nullable();
            $table->string('grado_grupo', 50)->nullable();
            $table->string('telegram_chat_id', 100)->nullable();
            $table->boolean('activo')->default(true);
            $table->timestamps();

            $table->index('activo', 'personal_activo_idx');
        });

        Schema::create('sujetos_asistencia', function (Blueprint $table): void {
            $table->engine = 'InnoDB';
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_unicode_ci';

            $table->id();
            $table->enum('tipo_sujeto', ['Alumno', 'Tutor', 'Personal']);
            $table->string('identificador_qr', 32)->collation('utf8mb4_nopad_bin');
            $table->foreignId('alumno_id')
                ->nullable()
                ->unique('sujetos_alumno_unique')
                ->constrained('alumnos')
                ->restrictOnDelete();
            $table->foreignId('tutor_id')
                ->nullable()
                ->unique('sujetos_tutor_unique')
                ->constrained('tutores')
                ->restrictOnDelete();
            $table->foreignId('personal_id')
                ->nullable()
                ->unique('sujetos_personal_unique')
                ->constrained('personal')
                ->restrictOnDelete();
            $table->boolean('activo')->default(true);
            $table->timestamps();

            $table->unique(['tipo_sujeto', 'identificador_qr'], 'sujetos_tipo_qr_unique');
        });

        if (in_array(DB::connection()->getDriverName(), ['mysql', 'mariadb'], true)) {
            DB::statement(<<<'SQL'
                ALTER TABLE sujetos_asistencia
                ADD CONSTRAINT chk_sujetos_exactamente_uno
                CHECK (((alumno_id IS NOT NULL) + (tutor_id IS NOT NULL) + (personal_id IS NOT NULL)) = 1),
                ADD CONSTRAINT chk_sujetos_tipo_coherente
                CHECK (
                    (tipo_sujeto = 'Alumno' AND alumno_id IS NOT NULL AND tutor_id IS NULL AND personal_id IS NULL)
                    OR (tipo_sujeto = 'Tutor' AND tutor_id IS NOT NULL AND alumno_id IS NULL AND personal_id IS NULL)
                    OR (tipo_sujeto = 'Personal' AND personal_id IS NOT NULL AND alumno_id IS NULL AND tutor_id IS NULL)
                )
            SQL);
        }

        Schema::create('alumno_tutor', function (Blueprint $table): void {
            $table->engine = 'InnoDB';
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_unicode_ci';

            $table->id();
            $table->foreignId('alumno_id')
                ->constrained('alumnos')
                ->restrictOnDelete();
            $table->foreignId('tutor_id')
                ->constrained('tutores')
                ->restrictOnDelete();
            $table->string('parentesco', 60)->default('Tutor');
            $table->boolean('es_tutor_principal')->default(false);
            $table->boolean('autorizado_recoger')->default(true);
            $table->boolean('activo')->default(true);
            $table->timestamps();

            $table->unique(['alumno_id', 'tutor_id'], 'alumno_tutor_unique');
            $table->index(['tutor_id', 'activo'], 'alumno_tutor_tutor_activo_idx');
        });

        Schema::create('alumno_tutor_historial', function (Blueprint $table): void {
            $table->engine = 'InnoDB';
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_unicode_ci';

            $table->id();
            $table->foreignId('alumno_id')
                ->constrained('alumnos')
                ->restrictOnDelete();
            $table->foreignId('tutor_id')
                ->constrained('tutores')
                ->restrictOnDelete();
            $table->enum('accion', ['vinculado', 'actualizado', 'desvinculado', 'principal_asignado']);
            $table->string('parentesco', 60)->nullable();
            $table->boolean('es_tutor_principal')->default(false);
            $table->foreignId('actor_usuario_id')
                ->nullable()
                ->constrained('usuarios')
                ->nullOnDelete();
            $table->string('motivo', 255)->nullable();
            $table->timestamp('ocurrio_en')->useCurrent();

            $table->index(['alumno_id', 'ocurrio_en'], 'ath_alumno_fecha_idx');
            $table->index(['tutor_id', 'ocurrio_en'], 'ath_tutor_fecha_idx');
        });

        Schema::create('tutor_contactos_secundarios', function (Blueprint $table): void {
            $table->engine = 'InnoDB';
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_unicode_ci';

            $table->id();
            $table->foreignId('tutor_id')
                ->constrained('tutores')
                ->cascadeOnDelete();
            $table->string('nombre', 150);
            $table->string('parentesco', 60)->default('Contacto alterno');
            $table->string('telefono', 30);
            $table->boolean('autorizado_recoger')->default(false);
            $table->timestamps();
        });

        Schema::create('conciliacion_pendientes', function (Blueprint $table): void {
            $table->engine = 'InnoDB';
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_unicode_ci';

            $table->id();
            $table->enum('tipo_entidad', ['Alumno', 'Tutor', 'Personal']);
            $table->string('motivo', 120);
            $table->json('candidato_datos');
            $table->foreignId('persona_existente_id')
                ->nullable()
                ->constrained('personas')
                ->nullOnDelete();
            $table->enum('estado', ['pendiente', 'resuelto_vincular', 'resuelto_crear_nuevo', 'descartado'])
                ->default('pendiente');
            $table->foreignId('resuelto_por_usuario_id')
                ->nullable()
                ->constrained('usuarios')
                ->nullOnDelete();
            $table->timestamp('resuelto_en')->nullable();
            $table->text('notas')->nullable();
            $table->timestamps();

            $table->index(['estado', 'tipo_entidad'], 'conciliacion_estado_tipo_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('conciliacion_pendientes');
        Schema::dropIfExists('tutor_contactos_secundarios');
        Schema::dropIfExists('alumno_tutor_historial');
        Schema::dropIfExists('alumno_tutor');
        Schema::dropIfExists('sujetos_asistencia');
        Schema::dropIfExists('personal');
        Schema::dropIfExists('tutores');
        Schema::dropIfExists('alumnos');
        Schema::dropIfExists('personas');
    }
};
