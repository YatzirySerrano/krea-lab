<?php

use App\Http\Controllers\Admin\Tienda\CarritoController;
use App\Http\Controllers\Admin\Tienda\EnvioController;
use App\Http\Controllers\Admin\Tienda\MetodoEnvioController;
use App\Http\Controllers\Admin\Tienda\PagosEnLineaController;
use App\Http\Controllers\Admin\Tienda\PasarelaController;
use Illuminate\Support\Facades\Route;

/*
| Rutas del módulo de tienda en línea (pasarela, envíos, carritos) del ERP. Se cargan dentro del grupo /admin (auth, verified, erp) con prefijo de nombre admin.
| Cada acción se autoriza además con su permiso `tienda.*` (o `finanzas.reembolsos.autorizar`).
*/

Route::prefix('tienda')->name('tienda.')->group(function () {
    Route::get('pasarela', [PasarelaController::class, 'edit'])->name('pasarela.edit');
    Route::put('pasarela', [PasarelaController::class, 'update'])->middleware('password.confirm')->name('pasarela.update');

    Route::resource('metodos-envio', MetodoEnvioController::class)
        ->parameters(['metodos-envio' => 'metodo'])
        ->except(['show', 'destroy']);

    Route::get('envios', [EnvioController::class, 'index'])->name('envios.index');
    Route::patch('envios/{envio}', [EnvioController::class, 'update'])->name('envios.update');

    Route::get('carritos', [CarritoController::class, 'index'])->name('carritos.index');

    Route::get('intentos-pago', [PagosEnLineaController::class, 'intentos'])->name('intentos.index');
    Route::post('intentos-pago/{intento}/reembolsos', [PagosEnLineaController::class, 'reembolsar'])->name('intentos.reembolsar');
    Route::post('intentos-pago/{intento}/reembolsos/completar', [PagosEnLineaController::class, 'completarReembolso'])->name('intentos.reembolsos.completar');

    Route::get('eventos-pasarela', [PagosEnLineaController::class, 'eventos'])->name('eventos.index');
    Route::post('eventos-pasarela/{evento}/reintentar', [PagosEnLineaController::class, 'reintentar'])->name('eventos.reintentar');
});
