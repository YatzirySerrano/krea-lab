<?php

use App\Http\Controllers\Admin\Inventario\AjusteInventarioController;
use App\Http\Controllers\Admin\Inventario\AlmacenController;
use App\Http\Controllers\Admin\Inventario\BuscarArticulosController;
use App\Http\Controllers\Admin\Inventario\ExistenciaController;
use App\Http\Controllers\Admin\Inventario\MaterialController;
use App\Http\Controllers\Admin\Inventario\MovimientoController;
use App\Http\Controllers\Admin\Inventario\TransferenciaInventarioController;
use Illuminate\Support\Facades\Route;

/*
| Rutas del módulo «inventario» del ERP. Se cargan dentro del grupo /admin (auth, verified, erp) con prefijo de nombre admin.
| Cada acción vuelve a autorizarse con su permiso en el controlador o Form Request.
*/

Route::prefix('inventario')->name('inventario.')->group(function () {
    Route::resource('almacenes', AlmacenController::class)
        ->only(['index', 'store', 'update', 'destroy'])
        ->parameters(['almacenes' => 'almacen']);

    Route::resource('materiales', MaterialController::class)
        ->parameters(['materiales' => 'material']);

    Route::get('existencias', ExistenciaController::class)->name('existencias.index');

    Route::get('movimientos', [MovimientoController::class, 'index'])->name('movimientos.index');
    Route::get('movimientos/ajuste', [AjusteInventarioController::class, 'create'])->name('ajustes.create');
    Route::post('movimientos/ajuste', [AjusteInventarioController::class, 'store'])->name('ajustes.store');
    Route::get('movimientos/transferencia', [TransferenciaInventarioController::class, 'create'])->name('transferencias.create');
    Route::post('movimientos/transferencia', [TransferenciaInventarioController::class, 'store'])->name('transferencias.store');

    Route::get('articulos/buscar', BuscarArticulosController::class)->name('articulos.buscar');
});
