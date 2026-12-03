<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $tipo_evento
 * @property string $clave_idempotencia
 * @property int|null $tutor_id
 * @property int|null $evento_id
 * @property int|null $asistencia_id
 * @property string $titulo
 * @property string $mensaje
 * @property int|null $actor_usuario_id
 * @property Carbon|null $created_at
 * @property-read Tutor|null $tutor
 */
class Notificacion extends Model
{
    protected $table = 'notificaciones';

    protected $fillable = [
        'tipo_evento',
        'clave_idempotencia',
        'tutor_id',
        'evento_id',
        'asistencia_id',
        'titulo',
        'mensaje',
        'actor_usuario_id',
    ];

    /**
     * @return BelongsTo<Tutor, $this>
     */
    public function tutor(): BelongsTo
    {
        return $this->belongsTo(Tutor::class, 'tutor_id');
    }

    /**
     * @return HasMany<NotificacionCanal, $this>
     */
    public function canales(): HasMany
    {
        return $this->hasMany(NotificacionCanal::class, 'notificacion_id');
    }
}
