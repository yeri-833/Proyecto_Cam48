<?php

namespace App\Jobs;

use App\Services\BandejaNotificaciones;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class ProcesarNotificacionCanalJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public function __construct(public readonly int $canalId) {}

    public function handle(BandejaNotificaciones $bandeja): void
    {
        $bandeja->procesarCanal($this->canalId);
    }
}
