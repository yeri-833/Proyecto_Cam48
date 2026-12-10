<?php

namespace App\Models;

use Carbon\Carbon;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

/**
 * Modelo de cuenta institucional sobre la tabla `usuarios`.
 *
 * Los campos de privilegio y estado de autenticación (`tipo_usuario`, `email_verified_at`,
 * `remember_token`) quedan fuera de `$fillable` para prevenir escalación por asignación masiva.
 *
 * @property int $id
 * @property string $nombre_completo
 * @property string $correo
 * @property string $password
 * @property string $tipo_usuario
 * @property string|null $telefono
 * @property Carbon|null $email_verified_at
 * @property string|null $remember_token
 * @property Carbon|null $fecha_registro
 * @property Carbon|null $updated_at
 * @property-read string $email
 * @property-read string $name
 * @property-read string $role
 */
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    protected $table = 'usuarios';

    public const CREATED_AT = 'fecha_registro';

    public const UPDATED_AT = 'updated_at';

    /** @var list<string> */
    public const ROLES_AUTORIZADOS = ['Director', 'Secretaria', 'Operador'];

    /** @var list<string> */
    protected $fillable = [
        'nombre_completo',
        'correo',
        'password',
        'telefono',
    ];

    /** @var array<string, mixed> */
    protected $attributes = [
        'remember_token' => null,
    ];

    /** @var list<string> */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
        ];
    }

    public function getEmailAttribute(): string
    {
        return (string) ($this->attributes['correo'] ?? '');
    }

    public function setEmailAttribute(string $value): void
    {
        $this->attributes['correo'] = $value;
    }

    public function getNameAttribute(): string
    {
        return (string) ($this->attributes['nombre_completo'] ?? '');
    }

    public function setNameAttribute(string $value): void
    {
        $this->attributes['nombre_completo'] = $value;
    }

    public function getRoleAttribute(): string
    {
        return (string) ($this->attributes['tipo_usuario'] ?? '');
    }

    public function setRoleAttribute(string $value): void
    {
        $this->attributes['tipo_usuario'] = $value;
    }

    public function canonicalRole(): ?string
    {
        return match (strtolower(trim($this->role))) {
            'director', 'directivo' => 'Director',
            'secretaria', 'secretario' => 'Secretaria',
            'operador' => 'Operador',
            default => null,
        };
    }

    public function isDirector(): bool
    {
        return $this->canonicalRole() === 'Director';
    }

    public function isSecretaria(): bool
    {
        return $this->canonicalRole() === 'Secretaria';
    }

    public function isOperador(): bool
    {
        return $this->canonicalRole() === 'Operador';
    }

    public function getEmailForPasswordReset(): string
    {
        return $this->email;
    }

    public function routeNotificationForMail(): string
    {
        return $this->email;
    }

    /**
     * @return Factory<User>
     */
    protected static function newFactory(): Factory
    {
        return UserFactory::new();
    }
}
