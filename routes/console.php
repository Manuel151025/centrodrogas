<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

/*
 * El maestro del INVIMA se actualiza cada mes (HU-03.5, RF03-06): descarga el
 * listado de vigentes y lo manda a la cola. Lo que cambie de estado o deje de
 * figurar le llega al regente como aviso en el panel. En producción hace
 * falta el cron de `schedule:run` y un worker de la cola (runbook).
 */
Schedule::command('catalogo:importar-maestro')
    ->monthlyOn(5, '02:00')
    ->timezone('America/Bogota')
    ->withoutOverlapping()
    ->onOneServer()
    ->onFailure(fn () => Log::error('La importación programada del maestro INVIMA no pudo empezar (descarga o droguería): revise el log.'));

/*
 * Una lista de productos subida y olvidada como borrador no se queda en el
 * servidor: al día siguiente se cancela y se borra su archivo (HU-05.1).
 */
Schedule::command('catalogo:limpiar-importaciones')
    ->dailyAt('03:30')
    ->timezone('America/Bogota')
    ->withoutOverlapping()
    ->onOneServer();
