<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $sujeto_id
 * @property int|null $evento_id
 * @property string $fecha_escolar
 * @property string $hora_escolar
 * @property Carbon $instante_utc
 * @property string $zona_horaria
 * @property string $certeza_temporal
 * @property string $modo_registro
 * @property int|null $actor_usuario_id
 * @property string|null $clave_solicitud
 * @property string|null $notas
 * @property-read SujetoAsistencia $sujeto
 * @property-read Evento|null $evento
 * @property-read User|null $actor
 */
class Asistencia extends Model
{
    protected $table = 'asistencias';

    protected $fillable = [
        'sujeto_id',
        'evento_id',
        'fecha_escolar',
        'hora_escolar',
        'instante_utc',
        'zona_horaria',
        'certeza_temporal',
        'modo_registro',
        'actor_usuario_id',
        'clave_solicitud',
        'notas',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'instante_utc' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<SujetoAsistencia, $this>
     */
    public function sujeto(): BelongsTo
    {
        return $this->belongsTo(SujetoAsistencia::class, 'sujeto_id');
    }

    /**
     * @return BelongsTo<Evento, $this>
     */
    public function evento(): BelongsTo
    {
        return $this->belongsTo(Evento::class, 'evento_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_usuario_id');
    }
}
