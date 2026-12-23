<?php

use App\Http\Controllers\Cuenta\ComprasController;
use App\Http\Controllers\Cuenta\DireccionesController;
use Illuminate\Support\Facades\Route;

/*
| Portal: pedidos, pagos, direcciones y carrito del cliente. Se carga dentro del grupo /cuenta (auth, verified) con prefijo de nombre cuenta.
| Cada recurso se resuelve dentro del cliente del usuario autenticado (404 para recursos de otro cliente).
*/

Route::get('resumen-compras', [ComprasController::class, 'resumen'])->name('compras.resumen');

Route::get('pedidos', [ComprasController::class, 'index'])->name('pedidos.index');
Route::get('pedidos/{pedido}', [ComprasController::class, 'show'])->whereNumber('pedido')->name('pedidos.show');
Route::get('pedidos/{pedido}/comprobante', [ComprasController::class, 'comprobante'])->whereNumber('pedido')->name('pedidos.comprobante');

Route::get('pagos', [ComprasController::class, 'pagos'])->name('pagos.index');

Route::get('direcciones', [DireccionesController::class, 'index'])->name('direcciones.index');
Route::post('direcciones', [DireccionesController::class, 'store'])->name('direcciones.store');
Route::put('direcciones/{direccion}', [DireccionesController::class, 'update'])->whereNumber('direccion')->name('direcciones.update');
Route::delete('direcciones/{direccion}', [DireccionesController::class, 'destroy'])->whereNumber('direccion')->name('direcciones.destroy');
