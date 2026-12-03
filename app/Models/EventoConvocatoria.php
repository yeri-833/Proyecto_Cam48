<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $evento_id
 * @property int $tutor_id
 * @property int|null $alumno_id
 * @property bool $notificado
 * @property bool $asistio
 * @property Carbon|null $asistio_en
 * @property-read Evento $evento
 * @property-read Tutor $tutor
 * @property-read Alumno|null $alumno
 */
class EventoConvocatoria extends Model
{
    protected $table = 'evento_convocatorias';

    protected $fillable = [
        'evento_id',
        'tutor_id',
        'alumno_id',
        'notificado',
        'asistio',
        'asistio_en',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'notificado' => 'boolean',
            'asistio' => 'boolean',
            'asistio_en' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Evento, $this>
     */
    public function evento(): BelongsTo
    {
        return $this->belongsTo(Evento::class, 'evento_id');
    }

    /**
     * @return BelongsTo<Tutor, $this>
     */
    public function tutor(): BelongsTo
    {
        return $this->belongsTo(Tutor::class, 'tutor_id');
    }

    /**
     * @return BelongsTo<Alumno, $this>
     */
    public function alumno(): BelongsTo
    {
        return $this->belongsTo(Alumno::class, 'alumno_id');
    }
}
