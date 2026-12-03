<?php

namespace Tests\Unit;

use App\Models\User;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class PerfilUsuarioTest extends TestCase
{
    /**
     * @return array<string, array{0: string, 1: ?string}>
     */
    public static function proveedorRoles(): array
    {
        return [
            'Director exacto' => ['Director', 'Director'],
            'Directivo legacy' => ['  Directivo  ', 'Director'],
            'Secretaria exacta' => ['Secretaria', 'Secretaria'],
            'Secretario legacy' => ['secretario', 'Secretaria'],
            'Operador exacto' => ['Operador', 'Operador'],
            'Docente retirado' => ['Docente', null],
            'Tutor no autorizado' => ['Tutor', null],
            'Rol desconocido' => ['SuperAdmin', null],
            'Vacío' => ['', null],
        ];
    }

    #[DataProvider('proveedorRoles')]
    public function test_canonicaliza_unicamente_los_tres_perfiles_institucionales(string $entrada, ?string $esperado): void
    {
        $user = new User;
        $user->tipo_usuario = $entrada;

        $this->assertSame($esperado, $user->canonicalRole());
        $this->assertSame($esperado === 'Director', $user->isDirector());
        $this->assertSame($esperado === 'Secretaria', $user->isSecretaria());
        $this->assertSame($esperado === 'Operador', $user->isOperador());
    }

    public function test_asignacion_masiva_no_permite_inyectar_campos_privilegiados(): void
    {
        $user = new User;
        $user->fill([
            'nombre_completo' => 'Prueba Segura',
            'correo' => 'segura@cam48.local',
            'tipo_usuario' => 'Director',
            'email_verified_at' => '2026-01-01 00:00:00',
            'remember_token' => 'token-inyectado',
        ]);

        $this->assertSame('', $user->role);
        $this->assertNull($user->canonicalRole());
        $this->assertNull($user->getAttribute('email_verified_at'));
        $this->assertNull($user->getAttribute('remember_token'));
    }
}
