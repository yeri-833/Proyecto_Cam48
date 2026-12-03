<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $nombre_evento
 * @property string|null $descripcion
 * @property Carbon $fecha_hora
 * @property string|null $ubicacion
 * @property string $estado
 * @property int|null $creado_por_usuario_id
 * @property-read int|null $convocados_count
 * @property-read int|null $asistentes_count
 */
class Evento extends Model
{
    protected $table = 'eventos';

    protected $fillable = [
        'nombre_evento',
        'descripcion',
        'fecha_hora',
        'ubicacion',
        'estado',
        'creado_por_usuario_id',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'fecha_hora' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creador(): BelongsTo
    {
        return $this->belongsTo(User::class, 'creado_por_usuario_id');
    }

    /**
     * @return HasMany<EventoConvocatoria, $this>
     */
    public function convocatorias(): HasMany
    {
        return $this->hasMany(EventoConvocatoria::class, 'evento_id');
    }
}
