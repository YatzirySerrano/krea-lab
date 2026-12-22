<?php

use App\Http\Controllers\Admin\Finanzas\CuentaFinancieraController;
use App\Http\Controllers\Admin\Finanzas\DocumentoSaldoController;
use App\Http\Controllers\Admin\Finanzas\PagoController;
use App\Http\Controllers\Admin\Finanzas\PeriodoFinancieroController;
use App\Http\Controllers\Admin\Finanzas\ReporteFinancieroController;
use App\Http\Controllers\Admin\Finanzas\TesoreriaController;
use Illuminate\Support\Facades\Route;

/*
| Módulo «finanzas» del ERP. Se carga dentro del grupo `admin.` (auth, verified, erp) de routes/admin.php.
| Cada ruta se autoriza además con su permiso o policy. Las rutas con motivo (`MotivoRequest`) terminan en
| `.cancelar` o `.reabrir`: ese segmento es la habilidad de la policy.
*/

Route::prefix('finanzas')->name('finanzas.')->group(function () {
    Route::get('/', [ReporteFinancieroController::class, 'tablero'])->name('tablero');
    Route::get('reportes/resultados', [ReporteFinancieroController::class, 'resultados'])->name('reportes.resultados');
    Route::get('reportes/flujo', [ReporteFinancieroController::class, 'flujo'])->name('reportes.flujo');

    Route::resource('cuentas', CuentaFinancieraController::class)->except(['destroy']);

    Route::get('pagos', [PagoController::class, 'index'])->name('pagos.index');
    Route::get('pagos/{pago}', [PagoController::class, 'show'])->name('pagos.show');
    Route::get('pagos/{pago}/comprobante', [PagoController::class, 'comprobante'])->name('pagos.comprobante');
    Route::post('pagos/{pago}/cancelar', [PagoController::class, 'cancelar'])->name('pagos.cancelar');
    Route::post('pagos/{pago}/reembolsos', [PagoController::class, 'reembolsar'])->name('pagos.reembolsar');

    Route::get('documentos', [DocumentoSaldoController::class, 'index'])->name('documentos.index');
    Route::get('documentos/{documento}', [DocumentoSaldoController::class, 'show'])->name('documentos.show');
    Route::post('documentos/{documento}/pagos', [DocumentoSaldoController::class, 'pagar'])->name('documentos.pagar');
    Route::post('documentos/{documento}/cancelar', [DocumentoSaldoController::class, 'cancelar'])->name('documentos.cancelar');
    Route::get('gastos/crear', [DocumentoSaldoController::class, 'crearGasto'])->name('gastos.create');
    Route::post('gastos', [DocumentoSaldoController::class, 'guardarGasto'])->name('gastos.store');

    Route::get('transferencias', [TesoreriaController::class, 'transferencias'])->name('transferencias.index');
    Route::post('transferencias', [TesoreriaController::class, 'registrarTransferencia'])->name('transferencias.store');
    Route::post('transferencias/{transferencia}/cancelar', [TesoreriaController::class, 'cancelarTransferencia'])->name('transferencias.cancelar');

    Route::get('financiamiento', [TesoreriaController::class, 'financiamiento'])->name('financiamiento.index');
    Route::post('financiamiento', [TesoreriaController::class, 'registrarFinanciamiento'])->name('financiamiento.store');

    Route::get('periodos', [PeriodoFinancieroController::class, 'index'])->name('periodos.index');
    Route::get('periodos/{periodo}', [PeriodoFinancieroController::class, 'show'])->name('periodos.show');
    Route::post('periodos/{periodo}/cerrar', [PeriodoFinancieroController::class, 'cerrar'])->name('periodos.cerrar');
    Route::post('periodos/{periodo}/reabrir', [PeriodoFinancieroController::class, 'reabrir'])->name('periodos.reabrir');
    Route::post('periodos/{periodo}/presupuestos', [PeriodoFinancieroController::class, 'presupuesto'])->name('periodos.presupuestos.store');
});
