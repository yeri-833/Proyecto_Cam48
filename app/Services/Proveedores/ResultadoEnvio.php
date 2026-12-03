<?php

namespace App\Services\Proveedores;

readonly class ResultadoEnvio
{
    public const ENVIADO = 'enviado';

    public const FALLIDO_REINTENTABLE = 'fallido_reintentable';

    public const FALLIDO_PERMANENTE = 'fallido_permanente';

    public const INCIERTO = 'incierto';

    public function __construct(
        public string $tipo,
        public ?int $codigoHttp = null,
        public ?string $detalle = null,
    ) {}

    public static function enviado(int $codigoHttp = 200, ?string $detalle = null): self
    {
        return new self(self::ENVIADO, $codigoHttp, $detalle);
    }

    public static function fallidoReintentable(?int $codigoHttp, string $detalle): self
    {
        return new self(self::FALLIDO_REINTENTABLE, $codigoHttp, $detalle);
    }

    public static function fallidoPermanente(?int $codigoHttp, string $detalle): self
    {
        return new self(self::FALLIDO_PERMANENTE, $codigoHttp, $detalle);
    }

    public static function incierto(?int $codigoHttp, string $detalle): self
    {
        return new self(self::INCIERTO, $codigoHttp, $detalle);
    }
}
