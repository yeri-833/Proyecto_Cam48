<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $notificacion_id
 * @property string $canal
 * @property string $destinatario
 * @property string $clave_idempotencia
 * @property string $estado
 * @property int $intentos
 * @property int $max_intentos
 * @property string|null $owner_token
 * @property Carbon|null $reservado_hasta_utc
 * @property Carbon|null $proximo_intento_utc
 * @property string|null $ultimo_error
 * @property int|null $codigo_http
 * @property Carbon|null $enviado_en_utc
 * @property-read Notificacion $notificacion
 */
class NotificacionCanal extends Model
{
    protected $table = 'notificacion_canales';

    protected $fillable = [
        'notificacion_id',
        'canal',
        'destinatario',
        'clave_idempotencia',
        'estado',
        'intentos',
        'max_intentos',
        'owner_token',
        'reservado_hasta_utc',
        'proximo_intento_utc',
        'ultimo_error',
        'codigo_http',
        'enviado_en_utc',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'intentos' => 'integer',
            'max_intentos' => 'integer',
            'codigo_http' => 'integer',
            'reservado_hasta_utc' => 'datetime',
            'proximo_intento_utc' => 'datetime',
            'enviado_en_utc' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Notificacion, $this>
     */
    public function notificacion(): BelongsTo
    {
        return $this->belongsTo(Notificacion::class, 'notificacion_id');
    }
}
