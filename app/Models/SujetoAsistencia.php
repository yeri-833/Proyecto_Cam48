<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property string $tipo_sujeto
 * @property string $identificador_qr
 * @property int|null $alumno_id
 * @property int|null $tutor_id
 * @property int|null $personal_id
 * @property bool $activo
 * @property-read Alumno|null $alumno
 * @property-read Tutor|null $tutor
 * @property-read Personal|null $personal
 */
class SujetoAsistencia extends Model
{
    protected $table = 'sujetos_asistencia';

    protected $fillable = [
        'tipo_sujeto',
        'identificador_qr',
        'alumno_id',
        'tutor_id',
        'personal_id',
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
     * @return BelongsTo<Alumno, $this>
     */
    public function alumno(): BelongsTo
    {
        return $this->belongsTo(Alumno::class, 'alumno_id');
    }

    /**
     * @return BelongsTo<Tutor, $this>
     */
    public function tutor(): BelongsTo
    {
        return $this->belongsTo(Tutor::class, 'tutor_id');
    }

    /**
     * @return BelongsTo<Personal, $this>
     */
    public function personal(): BelongsTo
    {
        return $this->belongsTo(Personal::class, 'personal_id');
    }

    public function nombreMostrar(): string
    {
        return match ($this->tipo_sujeto) {
            'Alumno' => $this->alumno?->persona->nombre_completo ?? $this->identificador_qr,
            'Tutor' => $this->tutor?->persona->nombre_completo ?? $this->identificador_qr,
            'Personal' => $this->personal?->persona->nombre_completo ?? $this->identificador_qr,
            default => $this->identificador_qr,
        };
    }

    public function rolQrLegacy(): string
    {
        return $this->tipo_sujeto === 'Personal' ? 'Docente' : $this->tipo_sujeto;
    }

    public function estaEntidadActiva(): bool
    {
        if (! $this->activo) {
            return false;
        }

        return match ($this->tipo_sujeto) {
            'Alumno' => $this->alumno !== null && $this->alumno->activo,
            'Tutor' => $this->tutor !== null && $this->tutor->activo,
            'Personal' => $this->personal !== null && $this->personal->activo,
            default => false,
        };
    }
}
