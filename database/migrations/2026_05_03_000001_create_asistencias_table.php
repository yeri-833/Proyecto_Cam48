<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('asistencias', function (Blueprint $table): void {
            $table->engine = 'InnoDB';
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_unicode_ci';

            $table->id();
            $table->foreignId('sujeto_id')
                ->constrained('sujetos_asistencia')
                ->restrictOnDelete();
            $table->foreignId('evento_id')
                ->nullable()
                ->constrained('eventos')
                ->nullOnDelete();
            $table->date('fecha_escolar');
            $table->time('hora_escolar');
            $table->dateTime('instante_utc', 6);
            $table->string('zona_horaria', 64)->default('America/Mexico_City');
            $table->enum('certeza_temporal', ['exacta', 'estimada_migracion'])->default('exacta');
            $table->enum('modo_registro', ['QR', 'MANUAL', 'USB'])->default('QR');
            $table->foreignId('actor_usuario_id')
                ->nullable()
                ->constrained('usuarios')
                ->nullOnDelete();
            $table->string('clave_solicitud', 64)->nullable()->unique('asistencias_clave_solicitud_unique');
            $table->string('notas', 255)->nullable();
            $table->timestamps();

            $table->index(['sujeto_id', 'fecha_escolar', 'instante_utc'], 'asistencias_cooldown_idx');
            $table->index(['fecha_escolar', 'hora_escolar', 'id'], 'asistencias_historial_idx');
            $table->index(['evento_id', 'sujeto_id'], 'asistencias_evento_sujeto_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('asistencias');
    }
};
