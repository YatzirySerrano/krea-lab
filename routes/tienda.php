<?php

use App\Http\Controllers\Tienda\CarritoController;
use App\Http\Controllers\Tienda\CatalogoController;
use App\Http\Controllers\Tienda\CheckoutController;
use App\Http\Controllers\Tienda\PaginaController;
use App\Http\Controllers\Tienda\PagoController;
use App\Http\Controllers\Tienda\ProductoController;
use App\Http\Controllers\Tienda\SimuladorPagosController;
use App\Http\Controllers\Tienda\SitemapController;
use App\Http\Controllers\Tienda\WebhookOpenpayController;
use App\Http\Middleware\CompartirCarrito;
use App\Http\Middleware\CompartirDatosTienda;
use App\Providers\PagosServiceProvider;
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
|
| Compra (módulo tienda en línea):
| - Carrito:                /carrito                    tienda.carrito.index (invitado o con cuenta)
| - Checkout:               /checkout                   tienda.checkout.show|store (auth, verified)
| - Pago del pedido:        /pedidos/{pedido}/pago      tienda.pagos.* (auth, verified, solo el dueño)
| - Webhook Openpay:        POST /webhooks/openpay      tienda.webhooks.openpay (sin CSRF, Basic auth, throttle)
| - Simulador (local/testing): /simulador-pagos/*       tienda.simulador-pagos.*
*/

Route::get('sitemap.xml', [SitemapController::class, 'sitemap'])->name('tienda.sitemap');
Route::get('robots.txt', [SitemapController::class, 'robots'])->name('tienda.robots');

Route::post('webhooks/openpay', WebhookOpenpayController::class)
    ->middleware('throttle:webhooks-openpay')
    ->name('tienda.webhooks.openpay');

Route::middleware([CompartirDatosTienda::class, CompartirCarrito::class])->group(function () {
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

        Route::get('carrito', [CarritoController::class, 'index'])->name('carrito.index');
        Route::post('carrito/lineas', [CarritoController::class, 'store'])->middleware('throttle:60,1')->name('carrito.lineas.store');
        Route::patch('carrito/lineas/{linea}', [CarritoController::class, 'update'])->whereNumber('linea')->name('carrito.lineas.update');
        Route::delete('carrito/lineas/{linea}', [CarritoController::class, 'destroy'])->whereNumber('linea')->name('carrito.lineas.destroy');
        Route::post('carrito/cupon', [CarritoController::class, 'aplicarCupon'])->middleware('throttle:10,1')->name('carrito.cupon.store');
        Route::delete('carrito/cupon', [CarritoController::class, 'quitarCupon'])->name('carrito.cupon.destroy');

        Route::middleware(['auth', 'verified'])->group(function () {
            Route::get('checkout', [CheckoutController::class, 'show'])->name('checkout.show');
            Route::post('checkout', [CheckoutController::class, 'store'])->middleware('throttle:10,1')->name('checkout.store');

            Route::get('pedidos/{pedido}/pago', [PagoController::class, 'show'])->whereNumber('pedido')->name('pagos.show');
            Route::post('pedidos/{pedido}/pago', [PagoController::class, 'store'])->whereNumber('pedido')->middleware('throttle:10,1')->name('pagos.store');
            Route::post('pedidos/{pedido}/pago/carrito', [PagoController::class, 'volverAlCarrito'])->whereNumber('pedido')->middleware('throttle:10,1')->name('pagos.carrito');
            Route::get('pedidos/{pedido}/pago/regreso', [PagoController::class, 'regreso'])->whereNumber('pedido')->name('pagos.regreso');
            Route::get('pedidos/{pedido}/pago/{intento}', [PagoController::class, 'resultado'])->whereNumber(['pedido', 'intento'])->name('pagos.resultado');

            if (PagosServiceProvider::usaSimulador()) {
                Route::get('simulador-pagos/3ds/{cargo}', [SimuladorPagosController::class, 'autenticacion'])->name('simulador-pagos.autenticacion');
                Route::post('simulador-pagos/3ds/{cargo}', [SimuladorPagosController::class, 'resolverAutenticacion'])->name('simulador-pagos.autenticacion.resolver');
                Route::post('simulador-pagos/referencias/{intento}', [SimuladorPagosController::class, 'pagarReferencia'])->whereNumber('intento')->name('simulador-pagos.referencias.pagar');
            }
        });
    });
});
