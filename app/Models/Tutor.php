<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * @property int $id
 * @property int $persona_id
 * @property string $parentesco_predeterminado
 * @property string|null $telegram_chat_id
 * @property string|null $whatsapp_telefono
 * @property bool $activo
 * @property-read Persona $persona
 * @property-read SujetoAsistencia|null $sujetoAsistencia
 */
class Tutor extends Model
{
    protected $table = 'tutores';

    protected $fillable = [
        'persona_id',
        'parentesco_predeterminado',
        'telegram_chat_id',
        'whatsapp_telefono',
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
     * @return BelongsToMany<Alumno, $this>
     */
    public function alumnos(): BelongsToMany
    {
        return $this->belongsToMany(Alumno::class, 'alumno_tutor', 'tutor_id', 'alumno_id')
            ->withPivot(['parentesco', 'es_tutor_principal', 'autorizado_recoger', 'activo'])
            ->withTimestamps();
    }

    /**
     * @return HasMany<TutorContactoSecundario, $this>
     */
    public function contactosSecundarios(): HasMany
    {
        return $this->hasMany(TutorContactoSecundario::class, 'tutor_id');
    }

    /**
     * @return HasOne<SujetoAsistencia, $this>
     */
    public function sujetoAsistencia(): HasOne
    {
        return $this->hasOne(SujetoAsistencia::class, 'tutor_id');
    }
}
