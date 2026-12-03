<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $tutor_id
 * @property string $nombre
 * @property string $parentesco
 * @property string $telefono
 * @property bool $autorizado_recoger
 */
class TutorContactoSecundario extends Model
{
    protected $table = 'tutor_contactos_secundarios';

    protected $fillable = [
        'tutor_id',
        'nombre',
        'parentesco',
        'telefono',
        'autorizado_recoger',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'autorizado_recoger' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<Tutor, $this>
     */
    public function tutor(): BelongsTo
    {
        return $this->belongsTo(Tutor::class, 'tutor_id');
    }
}
