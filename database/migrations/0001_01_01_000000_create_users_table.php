<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('usuarios', function (Blueprint $table): void {
            $table->engine = 'InnoDB';
            $table->id();
            $table->string('nombre_completo');
            $table->string('correo')->unique();
            $table->string('password');
            $table->string('tipo_usuario', 50);
            $table->string('telefono', 30)->nullable();
            $table->dateTime('email_verified_at', 6)->nullable();
            $table->rememberToken();
            $table->dateTime('fecha_registro', 6)->nullable();
            $table->dateTime('updated_at', 6)->nullable();
        });

        Schema::create('password_reset_tokens', function (Blueprint $table): void {
            $table->engine = 'InnoDB';
            $table->string('email')->primary();
            $table->string('token');
            $table->dateTime('created_at', 6)->nullable();
        });

        Schema::create('sessions', function (Blueprint $table): void {
            $table->engine = 'InnoDB';
            $table->string('id')->primary();
            $table->foreignId('user_id')->nullable()->index();
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->longText('payload');
            $table->integer('last_activity')->index();
        });

        Schema::create('auditoria', function (Blueprint $table): void {
            $table->engine = 'InnoDB';
            $table->id();
            $table->foreignId('actor_usuario_id')->nullable()->constrained('usuarios')->nullOnDelete();
            $table->string('accion', 100);
            $table->string('entidad', 80);
            $table->string('referencia_interna', 191)->nullable();
            $table->string('resultado', 30)->default('permitido');
            $table->dateTime('ocurrio_en_utc', 6);
            $table->index(['entidad', 'ocurrio_en_utc'], 'idx_auditoria_entidad_fecha');
            $table->index(['actor_usuario_id', 'ocurrio_en_utc'], 'idx_auditoria_actor_fecha');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('auditoria');
        Schema::dropIfExists('sessions');
        Schema::dropIfExists('password_reset_tokens');
        Schema::dropIfExists('usuarios');
    }
};
