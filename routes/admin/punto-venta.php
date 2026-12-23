<?php

use App\Http\Controllers\Admin\PuntoVenta\CajaController;
use App\Http\Controllers\Admin\PuntoVenta\MostradorController;
use App\Http\Controllers\Admin\PuntoVenta\PromocionController;
use App\Http\Controllers\Admin\PuntoVenta\ReportePuntoVentaController;
use App\Http\Controllers\Admin\PuntoVenta\SesionCajaController;
use Illuminate\Support\Facades\Route;

/*
| Rutas del módulo de punto de venta (cajas y ventas de mostrador) del ERP. Se cargan dentro del grupo /admin (auth, verified, erp) con prefijo de nombre admin.
| Cada ruta se autoriza además con su permiso o policy (las sesiones son del cajero que las abrió).
*/

Route::prefix('punto-venta')->name('punto-venta.')->group(function () {
    Route::get('mostrador', [MostradorController::class, 'index'])->name('mostrador');
    Route::get('clientes', [MostradorController::class, 'clientes'])->name('clientes');
    Route::get('sesiones/{sesion}/variantes', [MostradorController::class, 'variantes'])->name('sesiones.variantes');
    Route::post('sesiones/{sesion}/cotizar', [MostradorController::class, 'cotizar'])->name('sesiones.cotizar');
    Route::post('sesiones/{sesion}/ventas', [MostradorController::class, 'store'])->name('sesiones.ventas.store');
    Route::get('tickets/{ticket}', [MostradorController::class, 'ticket'])->name('tickets.show');
    Route::post('tickets/{ticket}/cancelar', [MostradorController::class, 'cancelar'])->name('tickets.cancelar');

    Route::get('sesiones', [SesionCajaController::class, 'index'])->name('sesiones.index');
    Route::post('sesiones', [SesionCajaController::class, 'store'])->name('sesiones.store');
    Route::get('sesiones/{sesion}', [SesionCajaController::class, 'show'])->name('sesiones.show');
    Route::post('sesiones/{sesion}/movimientos', [SesionCajaController::class, 'movimiento'])->name('sesiones.movimientos.store');
    Route::post('sesiones/{sesion}/cerrar', [SesionCajaController::class, 'cerrar'])->name('sesiones.cerrar');

    Route::get('cajas', [CajaController::class, 'index'])->name('cajas.index');
    Route::post('cajas', [CajaController::class, 'store'])->name('cajas.store');
    Route::put('cajas/{caja}', [CajaController::class, 'update'])->name('cajas.update');

    Route::get('promociones', [PromocionController::class, 'index'])->name('promociones.index');
    Route::get('promociones/crear', [PromocionController::class, 'create'])->name('promociones.create');
    Route::post('promociones', [PromocionController::class, 'store'])->name('promociones.store');
    Route::get('promociones/{promocion}/editar', [PromocionController::class, 'edit'])->name('promociones.edit');
    Route::put('promociones/{promocion}', [PromocionController::class, 'update'])->name('promociones.update');
    Route::post('promociones/{promocion}/cupones', [PromocionController::class, 'guardarCupon'])->name('promociones.cupones.store');
    Route::patch('cupones/{cupon}', [PromocionController::class, 'estadoCupon'])->name('cupones.estado');

    Route::get('reporte', ReportePuntoVentaController::class)->name('reporte');
});
