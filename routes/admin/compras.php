<?php

use App\Http\Controllers\Admin\Compras\ArticuloProveedorController;
use App\Http\Controllers\Admin\Compras\ContactoProveedorController;
use App\Http\Controllers\Admin\Compras\CotizacionProveedorController;
use App\Http\Controllers\Admin\Compras\OrdenCompraController;
use App\Http\Controllers\Admin\Compras\ProveedorController;
use App\Http\Controllers\Admin\Compras\RecepcionCompraController;
use App\Http\Controllers\Admin\Compras\SolicitudCompraController;
use Illuminate\Support\Facades\Route;

/*
| Rutas del módulo «compras» del ERP. Se cargan dentro del grupo /admin (auth, verified, erp) con prefijo de nombre admin.
| Cada acción vuelve a autorizarse con su permiso en el controlador o Form Request.
*/

Route::prefix('compras')->name('compras.')->group(function () {
    Route::resource('proveedores', ProveedorController::class)
        ->parameters(['proveedores' => 'proveedor']);

    Route::scopeBindings()->group(function () {
        Route::post('proveedores/{proveedor}/contactos', [ContactoProveedorController::class, 'store'])->name('proveedores.contactos.store');
        Route::put('proveedores/{proveedor}/contactos/{contacto}', [ContactoProveedorController::class, 'update'])->name('proveedores.contactos.update');
        Route::delete('proveedores/{proveedor}/contactos/{contacto}', [ContactoProveedorController::class, 'destroy'])->name('proveedores.contactos.destroy');
    });

    Route::post('proveedores/{proveedor}/articulos', [ArticuloProveedorController::class, 'store'])->name('proveedores.articulos.store');
    Route::delete('proveedores/{proveedor}/articulos/{articulo}', [ArticuloProveedorController::class, 'destroy'])->name('proveedores.articulos.destroy');

    Route::resource('ordenes', OrdenCompraController::class)
        ->except(['destroy'])
        ->parameters(['ordenes' => 'orden']);
    Route::post('ordenes/{orden}/enviar', [OrdenCompraController::class, 'enviar'])->name('ordenes.enviar');
    Route::post('ordenes/{orden}/cancelar', [OrdenCompraController::class, 'cancelar'])->name('ordenes.cancelar');

    Route::get('ordenes/{orden}/recepciones/crear', [RecepcionCompraController::class, 'create'])->name('recepciones.create');
    Route::post('ordenes/{orden}/recepciones', [RecepcionCompraController::class, 'store'])->name('recepciones.store');
    Route::get('recepciones', [RecepcionCompraController::class, 'index'])->name('recepciones.index');
    Route::get('recepciones/{recepcion}', [RecepcionCompraController::class, 'show'])->name('recepciones.show');

    Route::resource('solicitudes', SolicitudCompraController::class)
        ->except(['destroy'])
        ->parameters(['solicitudes' => 'solicitud']);
    Route::post('solicitudes/{solicitud}/enviar', [SolicitudCompraController::class, 'enviar'])->name('solicitudes.enviar');
    Route::post('solicitudes/{solicitud}/aprobar', [SolicitudCompraController::class, 'aprobar'])->name('solicitudes.aprobar');
    Route::post('solicitudes/{solicitud}/rechazar', [SolicitudCompraController::class, 'rechazar'])->name('solicitudes.rechazar');
    Route::post('solicitudes/{solicitud}/convertir', [SolicitudCompraController::class, 'convertir'])->name('solicitudes.convertir');
    Route::get('solicitudes/{solicitud}/comparativo', [CotizacionProveedorController::class, 'comparar'])->name('solicitudes.comparativo');

    Route::resource('cotizaciones', CotizacionProveedorController::class)
        ->except(['destroy'])
        ->parameters(['cotizaciones' => 'cotizacion']);
    Route::post('cotizaciones/{cotizacion}/seleccionar', [CotizacionProveedorController::class, 'seleccionar'])->name('cotizaciones.seleccionar');
    Route::post('cotizaciones/{cotizacion}/orden', [CotizacionProveedorController::class, 'generarOrden'])->name('cotizaciones.orden');
    Route::get('cotizaciones/{cotizacion}/archivo', [CotizacionProveedorController::class, 'archivo'])->name('cotizaciones.archivo');
});
