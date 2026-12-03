<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * @property int $id
 * @property string $nombre
 * @property string $apellido
 * @property string $nombre_completo
 * @property string|null $curp
 * @property string|null $correo
 * @property string|null $telefono
 * @property string|null $foto_perfil
 * @property bool $activo
 */
class Persona extends Model
{
    protected $table = 'personas';

    protected $fillable = [
        'nombre',
        'apellido',
        'nombre_completo',
        'curp',
        'correo',
        'telefono',
        'foto_perfil',
        'activo',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'activo' => 'boolean',
        ];
    }

    /**
     * @return HasOne<Alumno, $this>
     */
    public function alumno(): HasOne
    {
        return $this->hasOne(Alumno::class, 'persona_id');
    }

    /**
     * @return HasOne<Tutor, $this>
     */
    public function tutor(): HasOne
    {
        return $this->hasOne(Tutor::class, 'persona_id');
    }

    /**
     * @return HasOne<Personal, $this>
     */
    public function personal(): HasOne
    {
        return $this->hasOne(Personal::class, 'persona_id');
    }
}
