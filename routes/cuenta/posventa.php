<?php

use App\Http\Controllers\Cuenta\CotizacionController;
use App\Http\Controllers\Cuenta\CotizacionPublicaController;
use App\Http\Controllers\Cuenta\DevolucionController;
use App\Http\Controllers\Cuenta\GarantiaController;
use Illuminate\Support\Facades\Route;

/*
| Portal: solicitudes de devolución y garantía del cliente. Se carga dentro del grupo /cuenta (auth, verified) con prefijo de nombre cuenta.
| Todo se filtra por el cliente ligado al usuario (policies `verComoCliente`).
|
| Excepción: la consulta pública de cotizaciones (`cotizaciones/consulta/{uuid}`) no requiere sesión; la protege un
| enlace firmado con vencimiento (middleware `signed`) y limita la frecuencia de respuestas.
*/

Route::withoutMiddleware(['auth', 'verified'])->middleware('signed')->group(function () {
    Route::get('cotizaciones/consulta/{cotizacion:uuid}', [CotizacionPublicaController::class, 'show'])->name('cotizaciones.consulta');
    Route::post('cotizaciones/consulta/{cotizacion:uuid}/aceptar', [CotizacionPublicaController::class, 'aceptar'])->middleware('throttle:10,1')->name('cotizaciones.consulta.aceptar');
    Route::post('cotizaciones/consulta/{cotizacion:uuid}/rechazar', [CotizacionPublicaController::class, 'rechazar'])->middleware('throttle:10,1')->name('cotizaciones.consulta.rechazar');
});

Route::get('devoluciones', [DevolucionController::class, 'index'])->name('devoluciones.index');
Route::get('devoluciones/crear', [DevolucionController::class, 'create'])->name('devoluciones.create');
Route::post('devoluciones', [DevolucionController::class, 'store'])->middleware('throttle:20,1')->name('devoluciones.store');
Route::get('devoluciones/{devolucion}', [DevolucionController::class, 'show'])->whereNumber('devolucion')->name('devoluciones.show');
Route::post('devoluciones/{devolucion}/cancelar', [DevolucionController::class, 'cancelar'])->name('devoluciones.cancelar');
Route::get('devoluciones/{devolucion}/evidencias/{evidencia}', [DevolucionController::class, 'evidencia'])->name('devoluciones.evidencias');

Route::get('garantias', [GarantiaController::class, 'index'])->name('garantias.index');
Route::post('garantias/reclamaciones', [GarantiaController::class, 'store'])->middleware('throttle:20,1')->name('garantias.store');
Route::get('garantias/reclamaciones/{reclamacion}', [GarantiaController::class, 'show'])->name('garantias.show');
Route::get('garantias/reclamaciones/{reclamacion}/evidencias/{evidencia}', [GarantiaController::class, 'evidencia'])->name('garantias.evidencias');

Route::get('cotizaciones', [CotizacionController::class, 'index'])->name('cotizaciones.index');
Route::get('cotizaciones/{cotizacion}', [CotizacionController::class, 'show'])->whereNumber('cotizacion')->name('cotizaciones.show');
Route::post('cotizaciones/{cotizacion}/aceptar', [CotizacionController::class, 'aceptar'])->whereNumber('cotizacion')->name('cotizaciones.aceptar');
Route::post('cotizaciones/{cotizacion}/rechazar', [CotizacionController::class, 'rechazar'])->whereNumber('cotizacion')->name('cotizaciones.rechazar');
