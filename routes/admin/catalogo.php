<?php

use App\Http\Controllers\Admin\Catalogo\AtributoController;
use App\Http\Controllers\Admin\Catalogo\CategoriaController;
use App\Http\Controllers\Admin\Catalogo\ColeccionController;
use App\Http\Controllers\Admin\Catalogo\ComponentePaqueteController;
use App\Http\Controllers\Admin\Catalogo\MultimediaProductoController;
use App\Http\Controllers\Admin\Catalogo\OpcionPersonalizacionController;
use App\Http\Controllers\Admin\Catalogo\ProductoController;
use App\Http\Controllers\Admin\Catalogo\VarianteProductoController;
use Illuminate\Support\Facades\Route;

/*
| Rutas del módulo «catalogo» del ERP. Se cargan dentro del grupo /admin (auth, verified, erp) con prefijo de nombre admin.
| Cada acción vuelve a autorizarse con su permiso `catalogo.*` en el controlador o Form Request.
*/

Route::prefix('catalogo')->name('catalogo.')->group(function () {
    Route::get('variantes/buscar', [ComponentePaqueteController::class, 'buscarVariantes'])->name('variantes.buscar');

    Route::resource('productos', ProductoController::class)
        ->except(['show', 'destroy'])
        ->parameters(['productos' => 'producto']);

    Route::prefix('productos/{producto}')->name('productos.')->group(function () {
        Route::post('publicar', [ProductoController::class, 'publicar'])->name('publicar');
        Route::post('despublicar', [ProductoController::class, 'despublicar'])->name('despublicar');
        Route::post('archivar', [ProductoController::class, 'archivar'])->name('archivar');
        Route::post('duplicar', [ProductoController::class, 'duplicar'])->name('duplicar');
        Route::put('atributos', [ProductoController::class, 'atributos'])->name('atributos');
        Route::put('colecciones', [ProductoController::class, 'colecciones'])->name('colecciones');
        Route::put('componentes', [ComponentePaqueteController::class, 'update'])->name('componentes');

        Route::post('variantes', [VarianteProductoController::class, 'store'])->name('variantes.store');
        Route::post('variantes/generar', [VarianteProductoController::class, 'generar'])->name('variantes.generar');
        Route::put('variantes/{variante}', [VarianteProductoController::class, 'update'])->name('variantes.update');

        Route::post('multimedia', [MultimediaProductoController::class, 'store'])->name('multimedia.store');
        Route::put('multimedia/orden', [MultimediaProductoController::class, 'reordenar'])->name('multimedia.reordenar');
        Route::put('multimedia/{multimedia}', [MultimediaProductoController::class, 'update'])->name('multimedia.update');
        Route::delete('multimedia/{multimedia}', [MultimediaProductoController::class, 'destroy'])->name('multimedia.destroy');

        Route::post('personalizacion', [OpcionPersonalizacionController::class, 'store'])->name('personalizacion.store');
        Route::put('personalizacion/{opcion}', [OpcionPersonalizacionController::class, 'update'])->name('personalizacion.update');
        Route::delete('personalizacion/{opcion}', [OpcionPersonalizacionController::class, 'destroy'])->name('personalizacion.destroy');
    });

    Route::post('categorias/{categoria}/restaurar', [CategoriaController::class, 'restaurar'])
        ->whereNumber('categoria')->name('categorias.restaurar');
    Route::resource('categorias', CategoriaController::class)
        ->only(['index', 'store', 'update', 'destroy'])
        ->parameters(['categorias' => 'categoria']);

    Route::resource('colecciones', ColeccionController::class)
        ->except(['show'])
        ->parameters(['colecciones' => 'coleccion']);
    Route::put('colecciones/{coleccion}/productos', [ColeccionController::class, 'productos'])->name('colecciones.productos');

    Route::resource('atributos', AtributoController::class)
        ->only(['index', 'store', 'update', 'destroy'])
        ->parameters(['atributos' => 'atributo']);
    Route::post('atributos/{atributo}/valores', [AtributoController::class, 'guardarValor'])->name('atributos.valores.store');
    Route::put('atributos/{atributo}/valores/{valor}', [AtributoController::class, 'actualizarValor'])->name('atributos.valores.update');
    Route::delete('atributos/{atributo}/valores/{valor}', [AtributoController::class, 'eliminarValor'])->name('atributos.valores.destroy');
});
