<?php

use App\Http\Controllers\Admin\Maquinaria\AlertaMantenimientoController;
use App\Http\Controllers\Admin\Maquinaria\DocumentoMaquinaController;
use App\Http\Controllers\Admin\Maquinaria\MantenimientoController;
use App\Http\Controllers\Admin\Maquinaria\MaquinaController;
use App\Http\Controllers\Admin\Maquinaria\PlanMantenimientoController;
use App\Http\Controllers\Admin\Maquinaria\RefaccionMaquinaController;
use App\Http\Controllers\Admin\Maquinaria\TipoMaquinaController;
use App\Http\Controllers\Admin\Maquinaria\UsoMaquinaController;
use Illuminate\Support\Facades\Route;

/*
| Módulo «maquinaria» del ERP. Se carga dentro del grupo `admin.` (auth, verified, erp) de routes/admin.php.
| Cada ruta se autoriza además con su permiso o policy.
*/

Route::prefix('maquinaria')->name('maquinaria.')->group(function () {
    Route::get('tipos', [TipoMaquinaController::class, 'index'])->name('tipos.index');
    Route::post('tipos', [TipoMaquinaController::class, 'store'])->name('tipos.store');
    Route::put('tipos/{tipo}', [TipoMaquinaController::class, 'update'])->name('tipos.update');

    Route::resource('maquinas', MaquinaController::class)
        ->except(['destroy'])
        ->parameters(['maquinas' => 'maquina']);
    Route::patch('maquinas/{maquina}/estado', [MaquinaController::class, 'cambiarEstado'])->name('maquinas.estado');

    Route::post('maquinas/{maquina}/documentos', [DocumentoMaquinaController::class, 'store'])->name('documentos.store');
    Route::get('documentos/{documento}/descargar', [DocumentoMaquinaController::class, 'descargar'])->name('documentos.descargar');
    Route::delete('documentos/{documento}', [DocumentoMaquinaController::class, 'destroy'])->name('documentos.destroy');

    Route::post('maquinas/{maquina}/refacciones', [RefaccionMaquinaController::class, 'store'])->name('refacciones.store');
    Route::put('maquinas/{maquina}/refacciones/{refaccion}', [RefaccionMaquinaController::class, 'update'])->name('refacciones.update');

    Route::post('maquinas/{maquina}/usos', [UsoMaquinaController::class, 'store'])->name('usos.store');
    Route::post('maquinas/{maquina}/usos/{uso}/anular', [UsoMaquinaController::class, 'anular'])->name('usos.anular');

    Route::post('maquinas/{maquina}/planes', [PlanMantenimientoController::class, 'store'])->name('planes.store');
    Route::put('maquinas/{maquina}/planes/{plan}', [PlanMantenimientoController::class, 'update'])->name('planes.update');

    Route::get('mantenimientos', [MantenimientoController::class, 'index'])->name('mantenimientos.index');
    Route::post('maquinas/{maquina}/mantenimientos', [MantenimientoController::class, 'store'])->name('mantenimientos.store');
    Route::post('maquinas/{maquina}/incidencias', [MantenimientoController::class, 'incidencia'])->name('incidencias.store');
    Route::post('mantenimientos/{mantenimiento}/iniciar', [MantenimientoController::class, 'iniciar'])->name('mantenimientos.iniciar');
    Route::post('mantenimientos/{mantenimiento}/completar', [MantenimientoController::class, 'completar'])->name('mantenimientos.completar');
    Route::post('mantenimientos/{mantenimiento}/cuenta-por-pagar', [MantenimientoController::class, 'cuentaPorPagar'])->name('mantenimientos.cuenta_por_pagar');
    Route::post('mantenimientos/{mantenimiento}/cancelar', [MantenimientoController::class, 'cancelar'])->name('mantenimientos.cancelar');

    Route::get('alertas', [AlertaMantenimientoController::class, 'index'])->name('alertas.index');
    Route::post('alertas/{alerta}/descartar', [AlertaMantenimientoController::class, 'descartar'])->name('alertas.descartar');
});
