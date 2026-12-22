<?php

use App\Http\Controllers\Admin\Produccion\ComponenteRecetaController;
use App\Http\Controllers\Admin\Produccion\CosteoController;
use App\Http\Controllers\Admin\Produccion\OperacionRecetaController;
use App\Http\Controllers\Admin\Produccion\RecetaController;
use App\Http\Controllers\Admin\Produccion\TarifaCosteoController;
use App\Http\Controllers\Admin\Produccion\VersionRecetaController;
use Illuminate\Support\Facades\Route;

/*
| Módulo «produccion» del ERP. Se carga dentro del grupo `admin.` (auth, verified, erp) de routes/admin.php.
| Cada ruta se autoriza además con su permiso o policy.
| Este bloque cubre recetas, tarifas y costeo; las órdenes de producción las agregará un bloque posterior.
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
});
