<?php

use App\Services\BandejaNotificaciones;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('notificaciones:procesar-outbox {--limite=25 : Máximo de canales a procesar por ejecución}', function (BandejaNotificaciones $bandeja): void {
    $limite = max(1, (int) $this->option('limite'));
    $resumen = $bandeja->procesarPendientesLote($limite);

    $this->info(sprintf(
        'Outbox procesado: %d reserva(s) recuperada(s), %d canal(es) atendido(s).',
        $resumen['recuperados'],
        $resumen['procesados'],
    ));
})->purpose('Recupera reservas expiradas y procesa reintentos pendientes del outbox de notificaciones');

Schedule::command('notificaciones:procesar-outbox --limite=50')
    ->everyMinute()
    ->withoutOverlapping(5);
