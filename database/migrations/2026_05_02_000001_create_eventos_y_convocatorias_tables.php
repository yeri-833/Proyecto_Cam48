<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('eventos', function (Blueprint $table): void {
            $table->engine = 'InnoDB';
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_unicode_ci';

            $table->id();
            $table->string('nombre_evento', 255);
            $table->text('descripcion')->nullable();
            $table->dateTime('fecha_hora');
            $table->string('ubicacion', 255)->nullable();
            $table->enum('estado', ['programado', 'realizado', 'cancelado'])->default('programado');
            $table->foreignId('creado_por_usuario_id')
                ->nullable()
                ->constrained('usuarios')
                ->nullOnDelete();
            $table->timestamps();

            $table->index(['estado', 'fecha_hora'], 'eventos_estado_fecha_idx');
        });

        Schema::create('evento_convocatorias', function (Blueprint $table): void {
            $table->engine = 'InnoDB';
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_unicode_ci';

            $table->id();
            $table->foreignId('evento_id')
                ->constrained('eventos')
                ->restrictOnDelete();
            $table->foreignId('tutor_id')
                ->constrained('tutores')
                ->restrictOnDelete();
            $table->foreignId('alumno_id')
                ->nullable()
                ->constrained('alumnos')
                ->nullOnDelete();
            $table->boolean('notificado')->default(false);
            $table->boolean('asistio')->default(false);
            $table->timestamp('asistio_en')->nullable();
            $table->timestamps();

            $table->unique(['evento_id', 'tutor_id'], 'evento_convocatorias_evento_tutor_unique');
            $table->index(['evento_id', 'asistio'], 'evento_convocatorias_asistio_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('evento_convocatorias');
        Schema::dropIfExists('eventos');
    }
};
