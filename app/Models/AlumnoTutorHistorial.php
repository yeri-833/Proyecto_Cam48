<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $alumno_id
 * @property int $tutor_id
 * @property string $accion
 * @property string|null $parentesco
 * @property bool $es_tutor_principal
 * @property int|null $actor_usuario_id
 * @property string|null $motivo
 * @property Carbon $ocurrio_en
 */
class AlumnoTutorHistorial extends Model
{
    protected $table = 'alumno_tutor_historial';

    public $timestamps = false;

    protected $fillable = [
        'alumno_id',
        'tutor_id',
        'accion',
        'parentesco',
        'es_tutor_principal',
        'actor_usuario_id',
        'motivo',
        'ocurrio_en',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'es_tutor_principal' => 'boolean',
            'ocurrio_en' => 'datetime',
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
}
