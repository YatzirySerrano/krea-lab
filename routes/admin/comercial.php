<?php

use App\Http\Controllers\Admin\Comercial\BuscarComercialController;
use App\Http\Controllers\Admin\Comercial\ClienteController;
use App\Http\Controllers\Admin\Comercial\NotaCreditoController;
use App\Http\Controllers\Admin\Comercial\PedidoController;
use App\Http\Controllers\Admin\Comercial\VentaController;
use Illuminate\Support\Facades\Route;

/*
| Módulo «comercial» del ERP. Se carga dentro del grupo `admin.` (auth, verified, erp) de routes/admin.php.
| Cada ruta se autoriza además con su permiso o policy.
*/

Route::prefix('comercial')->name('comercial.')->group(function () {
    Route::get('buscar/clientes', [BuscarComercialController::class, 'clientes'])->name('buscar.clientes');
    Route::get('buscar/variantes', [BuscarComercialController::class, 'variantes'])->name('buscar.variantes');

    Route::resource('clientes', ClienteController::class)->except(['destroy']);

    Route::resource('pedidos', PedidoController::class)->except(['destroy']);
    Route::post('pedidos/{pedido}/confirmar', [PedidoController::class, 'confirmar'])->name('pedidos.confirmar');
    Route::post('pedidos/{pedido}/cancelar', [PedidoController::class, 'cancelar'])->name('pedidos.cancelar');
    Route::post('pedidos/{pedido}/fabricacion', [PedidoController::class, 'fabricacion'])->name('pedidos.fabricacion');
    Route::post('pedidos/{pedido}/entregas', [PedidoController::class, 'entregar'])->name('pedidos.entregar');
    Route::post('pedidos/{pedido}/cobros', [PedidoController::class, 'cobrar'])->name('pedidos.cobrar');

    Route::get('ventas', [VentaController::class, 'index'])->name('ventas.index');
    Route::get('ventas/{venta}', [VentaController::class, 'show'])->name('ventas.show');
    Route::get('ventas/{venta}/comprobante', [VentaController::class, 'comprobante'])->name('ventas.comprobante');
    Route::post('ventas/{venta}/notas-credito', [VentaController::class, 'notaCredito'])->name('ventas.notas-credito.store');

    Route::get('notas-credito', [NotaCreditoController::class, 'index'])->name('notas-credito.index');
    Route::get('notas-credito/{nota}', [NotaCreditoController::class, 'show'])->name('notas-credito.show');
});
