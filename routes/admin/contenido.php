<?php

use App\Http\Controllers\Admin\Contenido\BannerController;
use App\Http\Controllers\Admin\Contenido\EscenaProcesoController;
use App\Http\Controllers\Admin\Contenido\LineaNegocioController;
use App\Http\Controllers\Admin\Contenido\MedioController;
use App\Http\Controllers\Admin\Contenido\PaginaController;
use App\Http\Controllers\Admin\Contenido\PreguntaFrecuenteController;
use App\Http\Controllers\Admin\Contenido\SeccionController;
use Illuminate\Support\Facades\Route;

/*
| Módulo «contenido» del ERP. Se carga dentro del grupo `admin.` (auth, verified, erp) de routes/admin.php.
| Cada ruta se autoriza además con su permiso o policy.
*/

Route::prefix('contenido')->name('contenido.')->group(function () {
    Route::resource('paginas', PaginaController::class)
        ->only(['index', 'store', 'edit', 'update', 'destroy'])
        ->parameters(['paginas' => 'pagina']);

    Route::prefix('paginas/{pagina}')->name('paginas.')->group(function () {
        Route::put('seo', [PaginaController::class, 'seo'])->name('seo');
        Route::post('publicar', [PaginaController::class, 'publicar'])->name('publicar');
        Route::post('despublicar', [PaginaController::class, 'despublicar'])->name('despublicar');
        Route::post('aprobar', [PaginaController::class, 'aprobar'])->name('aprobar');
        Route::get('vista-previa', [PaginaController::class, 'vistaPrevia'])->name('vista-previa');

        Route::post('secciones', [SeccionController::class, 'store'])->name('secciones.store');
        Route::put('secciones/orden', [SeccionController::class, 'reordenar'])->name('secciones.reordenar');
        Route::put('secciones/{seccion}', [SeccionController::class, 'update'])->name('secciones.update');
        Route::patch('secciones/{seccion}/visibilidad', [SeccionController::class, 'visibilidad'])->name('secciones.visibilidad');
        Route::delete('secciones/{seccion}', [SeccionController::class, 'destroy'])->name('secciones.destroy');
    });

    Route::resource('medios', MedioController::class)
        ->only(['index', 'store', 'update', 'destroy'])
        ->parameters(['medios' => 'medio']);

    Route::resource('lineas', LineaNegocioController::class)
        ->only(['index', 'store', 'update', 'destroy'])
        ->parameters(['lineas' => 'linea']);

    Route::resource('escenas', EscenaProcesoController::class)
        ->only(['index', 'store', 'update', 'destroy'])
        ->parameters(['escenas' => 'escena']);

    Route::resource('preguntas', PreguntaFrecuenteController::class)
        ->only(['index', 'store', 'update', 'destroy'])
        ->parameters(['preguntas' => 'pregunta']);

    Route::resource('banners', BannerController::class)
        ->only(['index', 'store', 'update', 'destroy'])
        ->parameters(['banners' => 'banner']);
});
