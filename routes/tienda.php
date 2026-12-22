<?php

use App\Http\Controllers\Tienda\CatalogoController;
use App\Http\Controllers\Tienda\PaginaController;
use App\Http\Controllers\Tienda\ProductoController;
use App\Http\Controllers\Tienda\SitemapController;
use App\Http\Middleware\CompartirDatosTienda;
use Illuminate\Support\Facades\Route;

/*
| Tienda pública. Todo el contenido comercial proviene del CMS y del catálogo administrados en el ERP.
|
| Rutas en español sin colisiones con /admin, /cuenta, /login, /settings ni rutas de Fortify:
| - Inicio:                 /                           (name `home`, se conserva por Fortify y layouts)
| - Catálogo:               /catalogo                   tienda.catalogo
| - Categoría:              /catalogo/categoria/{slug}  tienda.categorias.show
| - Colecciones:            /colecciones                tienda.colecciones.index
| - Colección:              /colecciones/{slug}         tienda.colecciones.show
| - Producto:               /productos/{slug}           tienda.productos.show
| - Servicio (CMS):         /servicios/{slug}           tienda.servicios.show
| - Institucional y legal:  /paginas/{slug}             tienda.paginas.show
| - Buscador:               /buscar?q=                  tienda.buscar
| - sitemap.xml y robots.txt
*/

Route::get('sitemap.xml', [SitemapController::class, 'sitemap'])->name('tienda.sitemap');
Route::get('robots.txt', [SitemapController::class, 'robots'])->name('tienda.robots');

Route::middleware(CompartirDatosTienda::class)->group(function () {
    Route::get('/', [PaginaController::class, 'inicio'])->name('home');

    Route::name('tienda.')->group(function () {
        Route::get('catalogo', [CatalogoController::class, 'index'])->name('catalogo');
        Route::get('catalogo/categoria/{slug}', [CatalogoController::class, 'categoria'])->name('categorias.show');
        Route::get('colecciones', [CatalogoController::class, 'colecciones'])->name('colecciones.index');
        Route::get('colecciones/{slug}', [CatalogoController::class, 'coleccion'])->name('colecciones.show');
        Route::get('productos/{slug}', [ProductoController::class, 'show'])->name('productos.show');
        Route::get('buscar', [CatalogoController::class, 'buscar'])->name('buscar');
        Route::get('servicios/{slug}', [PaginaController::class, 'servicio'])->name('servicios.show');
        Route::get('paginas/{slug}', [PaginaController::class, 'institucional'])->name('paginas.show');
    });
});
