<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $alumno_id
 * @property string $nombre_original
 * @property string $clave_archivo
 * @property string $tipo_mime
 * @property int $tamano_bytes
 * @property string $sha256
 * @property int|null $actor_usuario_id
 * @property Carbon|null $created_at
 * @property-read Alumno $alumno
 * @property-read User|null $actor
 */
class Expediente extends Model
{
    protected $table = 'expedientes';

    protected $fillable = [
        'alumno_id',
        'nombre_original',
        'clave_archivo',
        'tipo_mime',
        'tamano_bytes',
        'sha256',
        'actor_usuario_id',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'tamano_bytes' => 'integer',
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
     * @return BelongsTo<User, $this>
     */
    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_usuario_id');
    }
}
