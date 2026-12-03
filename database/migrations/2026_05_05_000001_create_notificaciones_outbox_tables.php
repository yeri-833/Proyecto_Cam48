<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('notificaciones', function (Blueprint $table): void {
            $table->engine = 'InnoDB';
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_unicode_ci';

            $table->id();
            $table->string('tipo_evento', 60);
            $table->string('clave_idempotencia', 128)->unique('notificaciones_idempotencia_unique');
            $table->foreignId('tutor_id')
                ->nullable()
                ->constrained('tutores')
                ->nullOnDelete();
            $table->foreignId('evento_id')
                ->nullable()
                ->constrained('eventos')
                ->nullOnDelete();
            $table->foreignId('asistencia_id')
                ->nullable()
                ->constrained('asistencias')
                ->nullOnDelete();
            $table->string('titulo', 180);
            $table->text('mensaje');
            $table->foreignId('actor_usuario_id')
                ->nullable()
                ->constrained('usuarios')
                ->nullOnDelete();
            $table->timestamps();

            $table->index(['tipo_evento', 'created_at'], 'notificaciones_tipo_fecha_idx');
        });

        Schema::create('notificacion_canales', function (Blueprint $table): void {
            $table->engine = 'InnoDB';
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_unicode_ci';

            $table->id();
            $table->foreignId('notificacion_id')
                ->constrained('notificaciones')
                ->cascadeOnDelete();
            $table->enum('canal', ['telegram', 'whatsapp']);
            $table->string('destinatario', 120);
            $table->string('clave_idempotencia', 128)->unique('notificacion_canales_idemp_unique');
            $table->enum('estado', ['pendiente', 'enviando', 'enviado', 'fallido', 'incierto_revision'])
                ->default('pendiente');
            $table->unsignedTinyInteger('intentos')->default(0);
            $table->unsignedTinyInteger('max_intentos')->default(3);
            $table->string('owner_token', 64)->nullable();
            $table->dateTime('reservado_hasta_utc', 6)->nullable();
            $table->dateTime('proximo_intento_utc', 6)->nullable();
            $table->string('ultimo_error', 500)->nullable();
            $table->unsignedSmallInteger('codigo_http')->nullable();
            $table->dateTime('enviado_en_utc', 6)->nullable();
            $table->timestamps();

            $table->index(['estado', 'proximo_intento_utc'], 'notificacion_canales_estado_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('notificacion_canales');
        Schema::dropIfExists('notificaciones');
    }
};
