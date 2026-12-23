<?php

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

require_once __DIR__.'/../Feature/Tienda/AyudasCompra.php';

pest()->group('browser');

/*
| La CSP (App\Http\Middleware\CabecerasSeguridad) no debe bloquear nada propio. Los bloqueos no aparecen como
| errores de JavaScript, así que el navegador reporta cada violación a una ruta de prueba (`report-uri`) y la
| prueba exige cero reportes. Pertenece a Seguridad (docs/SECURITY.md §3).
*/

beforeEach(function () {
    $GLOBALS['violaciones_csp'] = [];

    Route::post('/__reportes-csp', function (Request $request) {
        $reporte = json_decode($request->getContent(), true);
        $GLOBALS['violaciones_csp'][] = ($reporte['csp-report']['document-uri'] ?? '?')
            .' → '.($reporte['csp-report']['effective-directive'] ?? '?')
            .' '.($reporte['csp-report']['blocked-uri'] ?? '?');

        return response()->noContent();
    });

    config(['seguridad.csp.uri_reporte' => '/__reportes-csp']);
});

/**
 * Los reportes se envían de forma asíncrona: se espera un momento antes de leerlos.
 *
 * @return list<string>
 */
function violacionesCsp(mixed $pagina): array
{
    $pagina->wait(1);

    return $GLOBALS['violaciones_csp'];
}

test('public pages, the 3D hero and authentication pages run without CSP violations', function () {
    Route::middleware('web')->get('/__hero-3d', fn () => Inertia::render('marca/Muestrario', [
        'secciones' => [[
            'id' => 1, 'tipo' => 'hero', 'variante' => 'predeterminada', 'ancla' => 'hero', 'superficie' => 'marino',
            'efectos' => ['revelado' => true, 'parallax' => true, 'escena3d' => true, 'fijar' => true],
            'datos' => [
                'titular' => 'Titular', 'subtitulo' => 'Subtítulo', 'eslogan' => 'Eslogan',
                'ctaPrimario' => ['texto' => 'Acción', 'url' => '/'], 'ctaSecundario' => null, 'medioRespaldo' => null,
            ],
        ]],
    ]));

    $pagina = visit('/__hero-3d')->wait(1.5)->assertAttribute('[data-hero-fabricacion]', 'data-modo-visual', '3d');
    $pagina->navigate(route('home'))->assertNoJavaScriptErrors();
    $pagina->navigate(route('tienda.catalogo'))->assertNoJavaScriptErrors();
    $pagina->navigate(route('login'))->assertNoJavaScriptErrors();
    $pagina->navigate(route('register'))->assertNoJavaScriptErrors();

    expect(violacionesCsp($pagina))->toBe([]);
});

test('erp pages run without CSP violations', function () {
    $this->actingAs(User::factory()->conRol('administrador')->create());

    $pagina = visit(route('admin.panel'))->assertPresent('[data-slot="sidebar"]');
    $pagina->navigate(route('admin.auditoria.index'))->assertNoJavaScriptErrors();
    $pagina->navigate(route('admin.roles.create'))->assertNoJavaScriptErrors();

    expect(violacionesCsp($pagina))->toBe([]);
});

test('the checkout reaches the payment step with a full page load and no CSP violations', function () {
    pasarelaLista();
    recogerEnTienda();
    $variante = varianteEnVenta(18000, '4');
    $this->actingAs(comprador());

    $pagina = visit(route('tienda.productos.show', $variante->producto->slug))
        ->press('Agregar al carrito')
        ->assertSee('Ver carrito');

    $pagina->navigate(route('tienda.carrito.index'))
        ->click('Continuar con la compra')
        ->assertSee('Tu pedido')
        ->fill('telefono', '5512345678')
        ->check('#acepta-terminos')
        ->press('Continuar al pago')
        ->assertSee('Tarjeta de prueba (simulada)')
        ->click('button[type="submit"]')
        ->assertSee('¡Gracias! Tu pago está confirmado')
        ->assertNoJavaScriptErrors();

    expect(violacionesCsp($pagina))->toBe([]);
});
