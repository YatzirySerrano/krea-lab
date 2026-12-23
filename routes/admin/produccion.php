<?php

use App\Http\Controllers\Admin\Produccion\CicloOrdenProduccionController;
use App\Http\Controllers\Admin\Produccion\ComponenteRecetaController;
use App\Http\Controllers\Admin\Produccion\CosteoController;
use App\Http\Controllers\Admin\Produccion\OperacionRecetaController;
use App\Http\Controllers\Admin\Produccion\OrdenProduccionController;
use App\Http\Controllers\Admin\Produccion\RecetaController;
use App\Http\Controllers\Admin\Produccion\TableroProduccionController;
use App\Http\Controllers\Admin\Produccion\TarifaCosteoController;
use App\Http\Controllers\Admin\Produccion\TiempoOrdenProduccionController;
use App\Http\Controllers\Admin\Produccion\VersionRecetaController;
use Illuminate\Support\Facades\Route;

/*
| Módulo «produccion» del ERP. Se carga dentro del grupo `admin.` (auth, verified, erp) de routes/admin.php.
| Cada ruta se autoriza además con su permiso o policy.
| Recetas, tarifas, costeo, órdenes de producción (ciclo, tiempos, hoja de taller), tablero y pantalla de taller.
*/

Route::prefix('produccion')->name('produccion.')->group(function () {
    Route::resource('recetas', RecetaController::class)
        ->only(['index', 'create', 'store', 'show', 'update'])
        ->parameters(['recetas' => 'receta']);

    Route::post('recetas/{receta}/versiones', [VersionRecetaController::class, 'store'])->name('versiones.store');
    Route::get('versiones/{version}', [VersionRecetaController::class, 'show'])->name('versiones.show');
    Route::put('versiones/{version}', [VersionRecetaController::class, 'update'])->name('versiones.update');
    Route::delete('versiones/{version}', [VersionRecetaController::class, 'destroy'])->name('versiones.destroy');
    Route::post('versiones/{version}/activar', [VersionRecetaController::class, 'activar'])->name('versiones.activar');
    Route::post('versiones/{version}/retirar', [VersionRecetaController::class, 'retirar'])->name('versiones.retirar');

    Route::post('versiones/{version}/componentes', [ComponenteRecetaController::class, 'store'])->name('componentes.store');
    Route::put('versiones/{version}/componentes/{componente}', [ComponenteRecetaController::class, 'update'])->name('componentes.update');
    Route::delete('versiones/{version}/componentes/{componente}', [ComponenteRecetaController::class, 'destroy'])->name('componentes.destroy');

    Route::post('versiones/{version}/operaciones', [OperacionRecetaController::class, 'store'])->name('operaciones.store');
    Route::put('versiones/{version}/operaciones/{operacion}', [OperacionRecetaController::class, 'update'])->name('operaciones.update');
    Route::delete('versiones/{version}/operaciones/{operacion}', [OperacionRecetaController::class, 'destroy'])->name('operaciones.destroy');

    Route::get('tarifas', [TarifaCosteoController::class, 'index'])->name('tarifas.index');
    Route::post('tarifas', [TarifaCosteoController::class, 'store'])->name('tarifas.store');

    Route::get('costeo', [CosteoController::class, 'index'])->name('costeo.index');
    Route::get('costeo/{receta}', [CosteoController::class, 'show'])->name('costeo.show');

    Route::get('tablero', [TableroProduccionController::class, 'index'])->name('tablero');
    Route::get('taller', [TableroProduccionController::class, 'taller'])->name('taller');

    Route::resource('ordenes', OrdenProduccionController::class)
        ->only(['index', 'create', 'store', 'show'])
        ->parameters(['ordenes' => 'orden']);
    Route::get('ordenes/{orden}/hoja-trabajo', [OrdenProduccionController::class, 'hojaTrabajo'])->name('ordenes.hoja');
    Route::post('lineas-pedido/{linea}/orden', [OrdenProduccionController::class, 'desdeLinea'])->name('ordenes.desde_linea');

    Route::controller(CicloOrdenProduccionController::class)->prefix('ordenes/{orden}')->name('ordenes.')->group(function () {
        Route::post('planificar', 'planificar')->name('planificar');
        Route::post('liberar', 'liberar')->name('liberar');
        Route::post('maquina', 'asignarMaquina')->name('maquina');
        Route::post('iniciar', 'iniciar')->name('iniciar');
        Route::post('pausar', 'pausar')->name('pausar');
        Route::post('reanudar', 'reanudar')->name('reanudar');
        Route::post('consumo-real', 'consumoReal')->name('consumo');
        Route::post('control-calidad', 'controlCalidad')->name('calidad');
        Route::post('terminar', 'terminar')->name('terminar');
        Route::post('cancelar', 'cancelar')->name('cancelar');
        Route::post('dividir', 'dividir')->name('dividir');
        Route::post('retrabajo', 'retrabajo')->name('retrabajo');
    });

    Route::post('ordenes/{orden}/tiempos', [TiempoOrdenProduccionController::class, 'store'])->name('tiempos.store');
    Route::post('ordenes/{orden}/tiempos/{tiempo}/anular', [TiempoOrdenProduccionController::class, 'anular'])->name('tiempos.anular');
});
