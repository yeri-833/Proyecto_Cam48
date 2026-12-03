<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $persona_id
 * @property string $matricula
 * @property string $sexo
 * @property Carbon|null $fecha_nacimiento
 * @property int|null $edad
 * @property string|null $nivel_educativo
 * @property string|null $grado
 * @property string|null $grupo
 * @property string|null $discapacidad
 * @property string|null $comentarios
 * @property bool $activo
 * @property-read Persona $persona
 * @property-read SujetoAsistencia|null $sujetoAsistencia
 * @property-read int|null $expedientes_count
 */
class Alumno extends Model
{
    protected $table = 'alumnos';

    protected $fillable = [
        'persona_id',
        'matricula',
        'sexo',
        'fecha_nacimiento',
        'edad',
        'nivel_educativo',
        'grado',
        'grupo',
        'discapacidad',
        'comentarios',
        'activo',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'fecha_nacimiento' => 'date:Y-m-d',
            'edad' => 'integer',
            'activo' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<Persona, $this>
     */
    public function persona(): BelongsTo
    {
        return $this->belongsTo(Persona::class, 'persona_id');
    }

    /**
     * @return BelongsToMany<Tutor, $this>
     */
    public function tutores(): BelongsToMany
    {
        return $this->belongsToMany(Tutor::class, 'alumno_tutor', 'alumno_id', 'tutor_id')
            ->withPivot(['parentesco', 'es_tutor_principal', 'autorizado_recoger', 'activo'])
            ->withTimestamps();
    }

    /**
     * @return HasOne<SujetoAsistencia, $this>
     */
    public function sujetoAsistencia(): HasOne
    {
        return $this->hasOne(SujetoAsistencia::class, 'alumno_id');
    }

    /**
     * @return HasMany<Expediente, $this>
     */
    public function expedientes(): HasMany
    {
        return $this->hasMany(Expediente::class, 'alumno_id');
    }

    public function tutorPrincipalNombre(): ?string
    {
        $tutores = $this->relationLoaded('tutores')
            ? $this->tutores
            : $this->tutores()->with('persona')->get();

        /** @var Tutor|null $principal */
        $principal = $tutores->first(static fn (Tutor $tutor): bool => (bool) ($tutor->pivot->activo ?? true) && (bool) ($tutor->pivot->es_tutor_principal ?? false))
            ?? $tutores->first(static fn (Tutor $tutor): bool => (bool) ($tutor->pivot->activo ?? true));

        return $principal?->persona?->nombre_completo;
    }
}
