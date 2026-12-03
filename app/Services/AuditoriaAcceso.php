<?php

namespace App\Services;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

class AuditoriaAcceso
{
    public static function registrar(
        ?int $actorUsuarioId,
        string $accion,
        string $entidad,
        ?string $referenciaInterna = null,
        string $resultado = 'permitido'
    ): void {
        $referenciaSegura = $referenciaInterna !== null
            ? mb_substr(preg_replace('/[\r\n\t]+/', ' ', $referenciaInterna) ?? '', 0, 191, 'UTF-8')
            : null;

        DB::table('auditoria')->insert([
            'actor_usuario_id' => $actorUsuarioId,
            'accion' => mb_substr($accion, 0, 100, 'UTF-8'),
            'entidad' => mb_substr($entidad, 0, 80, 'UTF-8'),
            'referencia_interna' => $referenciaSegura,
            'resultado' => mb_substr($resultado, 0, 30, 'UTF-8'),
            'ocurrio_en_utc' => CarbonImmutable::now('UTC')->format('Y-m-d H:i:s.u'),
        ]);
    }
}
