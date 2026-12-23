<?php

use App\Http\Controllers\Admin\Posventa\DevolucionController;
use App\Http\Controllers\Admin\Posventa\EvidenciaPosventaController;
use App\Http\Controllers\Admin\Posventa\PoliticaPosventaController;
use App\Http\Controllers\Admin\Posventa\ReclamacionGarantiaController;
use Illuminate\Support\Facades\Route;

/*
| Rutas del módulo de posventa (devoluciones, garantías) del ERP. Se cargan dentro del grupo /admin (auth, verified, erp) con prefijo de nombre admin.
| Cada acción se autoriza además con su policy (permiso + estado).
*/

Route::prefix('posventa')->name('posventa.')->group(function () {
    Route::get('devoluciones', [DevolucionController::class, 'index'])->name('devoluciones.index');
    Route::get('devoluciones/crear', [DevolucionController::class, 'create'])->name('devoluciones.create');
    Route::post('devoluciones', [DevolucionController::class, 'store'])->name('devoluciones.store');
    Route::get('devoluciones/{devolucion}', [DevolucionController::class, 'show'])->name('devoluciones.show');
    Route::post('devoluciones/{devolucion}/aprobar', [DevolucionController::class, 'aprobar'])->name('devoluciones.aprobar');
    Route::post('devoluciones/{devolucion}/rechazar', [DevolucionController::class, 'rechazar'])->name('devoluciones.rechazar');
    Route::post('devoluciones/{devolucion}/recibir', [DevolucionController::class, 'recibir'])->name('devoluciones.recibir');
    Route::post('devoluciones/{devolucion}/resolver', [DevolucionController::class, 'resolver'])->name('devoluciones.resolver');
    Route::post('devoluciones/{devolucion}/cancelar', [DevolucionController::class, 'cancelar'])->name('devoluciones.cancelar');
    Route::post('devoluciones/{devolucion}/evidencias', [DevolucionController::class, 'evidencias'])->name('devoluciones.evidencias');

    Route::get('garantias', [ReclamacionGarantiaController::class, 'index'])->name('garantias.index');
    Route::get('garantias/crear', [ReclamacionGarantiaController::class, 'create'])->name('garantias.create');
    Route::post('garantias', [ReclamacionGarantiaController::class, 'store'])->name('garantias.store');
    Route::get('garantias/{reclamacion}', [ReclamacionGarantiaController::class, 'show'])->name('garantias.show');
    Route::post('garantias/{reclamacion}/diagnosticar', [ReclamacionGarantiaController::class, 'diagnosticar'])->name('garantias.diagnosticar');
    Route::post('garantias/{reclamacion}/resolver', [ReclamacionGarantiaController::class, 'resolver'])->name('garantias.resolver');
    Route::post('garantias/{reclamacion}/rechazar', [ReclamacionGarantiaController::class, 'rechazar'])->name('garantias.rechazar');
    Route::post('garantias/{reclamacion}/cancelar', [ReclamacionGarantiaController::class, 'cancelar'])->name('garantias.cancelar');
    Route::post('garantias/{reclamacion}/evidencias', [ReclamacionGarantiaController::class, 'evidencias'])->name('garantias.evidencias');

    Route::get('evidencias/{evidencia}', [EvidenciaPosventaController::class, 'descargar'])->name('evidencias.descargar');

    Route::get('politicas', [PoliticaPosventaController::class, 'edit'])->name('politicas.edit');
    Route::put('politicas', [PoliticaPosventaController::class, 'update'])->name('politicas.update');
    Route::get('politicas/buscar-productos', [PoliticaPosventaController::class, 'buscarProductos'])->name('politicas.buscar-productos');
    Route::post('politicas/productos', [PoliticaPosventaController::class, 'guardarProducto'])->name('politicas.productos.store');
    Route::delete('politicas/productos/{politica}', [PoliticaPosventaController::class, 'retirarProducto'])->name('politicas.productos.destroy');
});
