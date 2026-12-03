<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * @property int $id
 * @property int $persona_id
 * @property string $identificador_institucional
 * @property string|null $rfc
 * @property string|null $categoria
 * @property string|null $funcion
 * @property string|null $plaza
 * @property string|null $grado_grupo
 * @property string|null $telegram_chat_id
 * @property bool $activo
 * @property-read Persona $persona
 * @property-read SujetoAsistencia|null $sujetoAsistencia
 */
class Personal extends Model
{
    protected $table = 'personal';

    protected $fillable = [
        'persona_id',
        'identificador_institucional',
        'rfc',
        'categoria',
        'funcion',
        'plaza',
        'grado_grupo',
        'telegram_chat_id',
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
     * @return BelongsTo<Persona, $this>
     */
    public function persona(): BelongsTo
    {
        return $this->belongsTo(Persona::class, 'persona_id');
    }

    /**
     * @return HasOne<SujetoAsistencia, $this>
     */
    public function sujetoAsistencia(): HasOne
    {
        return $this->hasOne(SujetoAsistencia::class, 'personal_id');
    }
}
