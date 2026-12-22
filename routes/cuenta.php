<?php

use Illuminate\Support\Facades\Route;

/*
| Portal del cliente. Cada recurso se filtra por el usuario autenticado (nunca por ids de la URL sin policy).
| Un archivo por módulo en routes/cuenta/ (cada módulo es dueño del suyo).
*/
Route::middleware(['auth', 'verified'])
    ->prefix('cuenta')
    ->name('cuenta.')
    ->group(function () {
        Route::inertia('/', 'cuenta/Inicio')->name('inicio');

        foreach (['compras', 'posventa'] as $modulo) {
            require __DIR__."/cuenta/{$modulo}.php";
        }
    });
