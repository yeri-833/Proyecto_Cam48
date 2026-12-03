<?php

namespace Database\Factories;

use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    protected static ?string $password = null;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'nombre_completo' => fake()->name(),
            'correo' => fake()->unique()->safeEmail(),
            'email_verified_at' => now(),
            'password' => static::$password ??= Hash::make('ClavePrueba#2026'),
            'tipo_usuario' => 'Secretaria',
            'remember_token' => Str::random(10),
        ];
    }

    public function director(): static
    {
        return $this->state(fn (): array => ['tipo_usuario' => 'Director']);
    }

    public function secretaria(): static
    {
        return $this->state(fn (): array => ['tipo_usuario' => 'Secretaria']);
    }

    public function operador(): static
    {
        return $this->state(fn (): array => ['tipo_usuario' => 'Operador']);
    }

    public function conRol(string $rol): static
    {
        return $this->state(fn (): array => ['tipo_usuario' => $rol]);
    }
}
