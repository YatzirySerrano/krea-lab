<?php

use App\Http\Controllers\Admin\Inventario\AjusteInventarioController;
use App\Http\Controllers\Admin\Inventario\AlmacenController;
use App\Http\Controllers\Admin\Inventario\BuscarArticulosController;
use App\Http\Controllers\Admin\Inventario\ConteoFisicoController;
use App\Http\Controllers\Admin\Inventario\ExistenciaController;
use App\Http\Controllers\Admin\Inventario\ExistenciasArticuloController;
use App\Http\Controllers\Admin\Inventario\LoteInventarioController;
use App\Http\Controllers\Admin\Inventario\MaterialController;
use App\Http\Controllers\Admin\Inventario\MovimientoController;
use App\Http\Controllers\Admin\Inventario\TransferenciaInventarioController;
use App\Http\Controllers\Admin\Inventario\UbicacionAlmacenController;
use Illuminate\Support\Facades\Route;

/*
| Rutas del módulo «inventario» del ERP. Se cargan dentro del grupo /admin (auth, verified, erp) con prefijo de nombre admin.
| Cada acción vuelve a autorizarse con su permiso en el controlador o Form Request.
*/

Route::prefix('inventario')->name('inventario.')->group(function () {
    Route::resource('almacenes', AlmacenController::class)
        ->only(['index', 'store', 'update', 'destroy'])
        ->parameters(['almacenes' => 'almacen']);

    // La pertenencia de la ubicación al almacén se verifica en el controlador.
    Route::get('almacenes/{almacen}/ubicaciones', [UbicacionAlmacenController::class, 'index'])->name('almacenes.ubicaciones.index');
    Route::post('almacenes/{almacen}/ubicaciones', [UbicacionAlmacenController::class, 'store'])->name('almacenes.ubicaciones.store');
    Route::put('almacenes/{almacen}/ubicaciones/{ubicacion}', [UbicacionAlmacenController::class, 'update'])->name('almacenes.ubicaciones.update');
    Route::delete('almacenes/{almacen}/ubicaciones/{ubicacion}', [UbicacionAlmacenController::class, 'destroy'])->name('almacenes.ubicaciones.destroy');

    Route::resource('materiales', MaterialController::class)
        ->parameters(['materiales' => 'material']);

    Route::get('existencias', ExistenciaController::class)->name('existencias.index');

    Route::get('lotes', [LoteInventarioController::class, 'index'])->name('lotes.index');
    Route::post('lotes', [LoteInventarioController::class, 'store'])->name('lotes.store');
    Route::put('lotes/{lote}', [LoteInventarioController::class, 'update'])->name('lotes.update');

    Route::get('movimientos', [MovimientoController::class, 'index'])->name('movimientos.index');
    Route::get('movimientos/ajuste', [AjusteInventarioController::class, 'create'])->name('ajustes.create');
    Route::post('movimientos/ajuste', [AjusteInventarioController::class, 'store'])->name('ajustes.store');
    Route::get('movimientos/transferencia', [TransferenciaInventarioController::class, 'create'])->name('transferencias.create');
    Route::post('movimientos/transferencia', [TransferenciaInventarioController::class, 'store'])->name('transferencias.store');

    Route::get('conteos', [ConteoFisicoController::class, 'index'])->name('conteos.index');
    Route::post('conteos', [ConteoFisicoController::class, 'store'])->name('conteos.store');
    Route::get('conteos/{conteo}', [ConteoFisicoController::class, 'show'])->name('conteos.show');
    Route::get('conteos/{conteo}/hoja', [ConteoFisicoController::class, 'hoja'])->name('conteos.hoja');
    Route::post('conteos/{conteo}/iniciar', [ConteoFisicoController::class, 'iniciar'])->name('conteos.iniciar');
    Route::put('conteos/{conteo}/captura', [ConteoFisicoController::class, 'capturar'])->name('conteos.capturar');
    Route::post('conteos/{conteo}/lineas', [ConteoFisicoController::class, 'agregarLinea'])->name('conteos.lineas.store');
    Route::post('conteos/{conteo}/cerrar', [ConteoFisicoController::class, 'cerrar'])->name('conteos.cerrar');
    Route::post('conteos/{conteo}/cancelar', [ConteoFisicoController::class, 'cancelar'])->name('conteos.cancelar');

    Route::get('articulos/buscar', BuscarArticulosController::class)->name('articulos.buscar');
    Route::get('articulos/{articulo}/existencias', ExistenciasArticuloController::class)->name('articulos.existencias');
});
