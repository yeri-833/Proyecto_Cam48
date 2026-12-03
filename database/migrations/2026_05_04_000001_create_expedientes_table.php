<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('expedientes', function (Blueprint $table): void {
            $table->engine = 'InnoDB';
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_unicode_ci';

            $table->id();
            $table->foreignId('alumno_id')
                ->constrained('alumnos')
                ->restrictOnDelete();
            $table->string('nombre_original', 255);
            $table->string('clave_archivo', 120)->unique('expedientes_clave_archivo_unique');
            $table->string('tipo_mime', 120);
            $table->unsignedBigInteger('tamano_bytes');
            $table->char('sha256', 64);
            $table->foreignId('actor_usuario_id')
                ->nullable()
                ->constrained('usuarios')
                ->nullOnDelete();
            $table->timestamps();

            $table->index(['alumno_id', 'created_at'], 'expedientes_alumno_fecha_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('expedientes');
    }
};
