<?php

use App\Support\Formato;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

/*
| Maquinaria: revisión diaria de mantenimientos preventivos (también se evalúan al registrar uso).
*/
Schedule::command('krea:revisar-mantenimientos')
    ->dailyAt('06:00')
    ->timezone(Formato::zonaHoraria())
    ->withoutOverlapping()
    ->onOneServer();

/*
| Reportes: elimina las exportaciones vencidas del disco privado.
*/
Schedule::command('krea:depurar-exportaciones')
    ->hourly()
    ->withoutOverlapping()
    ->onOneServer();
