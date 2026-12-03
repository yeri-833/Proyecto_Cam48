<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $tipo_entidad
 * @property string $motivo
 * @property array<string, mixed> $candidato_datos
 * @property int|null $persona_existente_id
 * @property string $estado
 * @property int|null $resuelto_por_usuario_id
 * @property Carbon|null $resuelto_en
 * @property string|null $notas
 */
class ConciliacionPendiente extends Model
{
    protected $table = 'conciliacion_pendientes';

    protected $fillable = [
        'tipo_entidad',
        'motivo',
        'candidato_datos',
        'persona_existente_id',
        'estado',
        'resuelto_por_usuario_id',
        'resuelto_en',
        'notas',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'candidato_datos' => 'array',
            'resuelto_en' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Persona, $this>
     */
    public function personaExistente(): BelongsTo
    {
        return $this->belongsTo(Persona::class, 'persona_existente_id');
    }
}
