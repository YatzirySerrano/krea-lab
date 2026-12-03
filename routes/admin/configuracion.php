<?php

use App\Http\Controllers\Admin\Configuracion\CategoriaMaterialController;
use App\Http\Controllers\Admin\Configuracion\ImpuestoController;
use App\Http\Controllers\Admin\Configuracion\IndiceConfiguracionController;
use App\Http\Controllers\Admin\Configuracion\SecuenciaFolioController;
use App\Http\Controllers\Admin\Configuracion\UnidadMedidaController;
use Illuminate\Support\Facades\Route;

/*
| Rutas del módulo «configuracion» del ERP. Se cargan dentro del grupo /admin (auth, verified, erp) con prefijo de nombre admin.
| Deben registrarse antes de `configuracion/{grupo}` (routes/admin.php) para que las rutas específicas tengan prioridad.
*/

Route::get('configuracion', IndiceConfiguracionController::class)->name('configuracion.index');

Route::middleware('can:configuracion.catalogos.gestionar')->group(function () {
    Route::resource('configuracion/unidades-medida', UnidadMedidaController::class)
        ->only(['index', 'store', 'update', 'destroy'])
        ->parameters(['unidades-medida' => 'unidad'])
        ->names('configuracion.unidades');

    Route::resource('configuracion/impuestos', ImpuestoController::class)
        ->only(['index', 'store', 'update', 'destroy'])
        ->parameters(['impuestos' => 'impuesto'])
        ->names('configuracion.impuestos');

    Route::resource('configuracion/categorias-materiales', CategoriaMaterialController::class)
        ->only(['index', 'store', 'update', 'destroy'])
        ->parameters(['categorias-materiales' => 'categoria'])
        ->names('configuracion.categorias');
});

Route::middleware('can:configuracion.folios.gestionar')->group(function () {
    Route::get('configuracion/folios', [SecuenciaFolioController::class, 'index'])->name('configuracion.folios.index');
    Route::put('configuracion/folios/{secuencia}', [SecuenciaFolioController::class, 'update'])->name('configuracion.folios.update');
});
