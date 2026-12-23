<?php

use App\Http\Controllers\Admin\Reportes\ExportacionController;
use App\Http\Controllers\Admin\Reportes\ReporteController;
use Illuminate\Support\Facades\Route;

/*
| Módulo «reportes» del ERP. Se carga dentro del grupo `admin.` (auth, verified, erp) de routes/admin.php.
| Cada ruta se autoriza además con su permiso o policy. `{reporte}` es la clave del catálogo (`CatalogoReportes`).
*/

Route::prefix('reportes')->name('reportes.')->group(function () {
    Route::get('/', [ReporteController::class, 'index'])->name('index');

    Route::get('exportaciones', [ExportacionController::class, 'index'])->name('exportaciones.index');
    Route::get('exportaciones/{exportacion}/descargar', [ExportacionController::class, 'descargar'])
        ->middleware('signed')
        ->whereUuid('exportacion')
        ->name('exportaciones.descargar');

    Route::get('{reporte}', [ReporteController::class, 'show'])->where('reporte', '[a-z0-9-]+')->name('show');
    Route::get('{reporte}/imprimir', [ReporteController::class, 'imprimir'])->where('reporte', '[a-z0-9-]+')->name('imprimir');
    Route::get('{reporte}/exportar', [ExportacionController::class, 'exportar'])->where('reporte', '[a-z0-9-]+')->name('exportar');
});
