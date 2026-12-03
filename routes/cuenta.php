<?php

use Illuminate\Support\Facades\Route;

/*
| Portal del cliente. Cada recurso se filtra por el usuario autenticado (nunca por ids de la URL sin policy).
*/
Route::middleware(['auth', 'verified'])
    ->prefix('cuenta')
    ->name('cuenta.')
    ->group(function () {
        Route::inertia('/', 'cuenta/Inicio')->name('inicio');
    });
