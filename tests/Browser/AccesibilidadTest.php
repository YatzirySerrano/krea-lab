<?php

use App\Actions\Contenido\PublicarPagina;
use App\Enums\SuperficieSeccion;
use App\Enums\TipoPagina;
use App\Enums\TipoSeccion;
use App\Models\Banner;
use App\Models\Coleccion;
use App\Models\PaginaContenido;
use App\Models\Producto;
use App\Models\SeccionContenido;
use App\Models\User;
use App\Models\VarianteProducto;
use App\Support\Permisos\CatalogoPermisos;

/*
| Accesibilidad (WCAG 2.2 AA) y estabilidad de la experiencia pública y del portal:
| axe-core (impacto crítico y serio, incluye contraste), teclado (salto, menú móvil, búsqueda),
| movimiento reducido, objetivos táctiles de 44 px y 390 px sin desbordamiento horizontal.
| Los datos son de fábrica; ningún texto comercial real.
*/

pest()->group('browser');

const SIN_DESBORDE_HORIZONTAL = 'document.documentElement.scrollWidth <= window.innerWidth';

/**
 * Lista (texto) de controles visibles de `selector` con alto o ancho menor a 44 px.
 */
function scriptObjetivosPequenos(string $selector): string
{
    return <<<JS
        Array.from(document.querySelectorAll('{$selector}'))
            .flatMap((raiz) => Array.from(raiz.querySelectorAll('a[href], button, input:not([type=checkbox]):not([type=radio]), select, summary, label:has(input[type=checkbox]), label:has(input[type=radio])')))
            .filter((el) => el.getClientRects().length > 0 && getComputedStyle(el).visibility !== 'hidden' && !el.closest('.sr-only, [aria-hidden=true]'))
            .filter((el) => { const r = el.getBoundingClientRect(); return r.height < 43.5 || r.width < 24; })
            .map((el) => (el.getAttribute('aria-label') || el.textContent || el.tagName).trim().slice(0, 40) + ' ' + Math.round(el.getBoundingClientRect().height))
        JS;
}

/**
 * Tienda con contenido de fábrica: inicio con hero, anuncios, producto, colección y página institucional.
 *
 * @return array{producto: Producto, coleccion: Coleccion, pagina: PaginaContenido}
 */
function tiendaDePrueba(int $anuncios = 1): array
{
    $editor = User::factory()->create();

    // El inicio puede existir ya (estructura sembrada): se reutiliza con secciones propias.
    $inicio = PaginaContenido::query()->where('tipo', TipoPagina::Inicio)->first()
        ?? PaginaContenido::factory()->inicio()->create();
    $inicio->secciones()->delete();
    SeccionContenido::factory()->for($inicio, 'pagina')->create([
        'tipo' => TipoSeccion::Hero,
        'variante' => 'tipografico',
        'superficie' => SuperficieSeccion::Marino,
        'efectos' => ['revelado' => true, 'parallax' => false, 'escena3d' => true],
        'datos' => ['titular' => 'Titular de prueba', 'subtitulo' => 'Subtítulo de prueba', 'eslogan' => null, 'cta_primario' => null, 'cta_secundario' => null, 'medio_respaldo_id' => null],
    ]);
    SeccionContenido::factory()->textoLargo()->for($inicio, 'pagina')->create(['orden' => 1]);
    app(PublicarPagina::class)->publicar($inicio, $editor);

    $pagina = PaginaContenido::factory()->create(['slug' => 'pagina-de-prueba', 'titulo' => 'Página de prueba']);
    SeccionContenido::factory()->textoLargo()->for($pagina, 'pagina')->create();
    app(PublicarPagina::class)->publicar($pagina, $editor);

    foreach (range(1, $anuncios) as $numero) {
        Banner::factory()->create(['texto' => "Anuncio de prueba {$numero}", 'orden' => $numero]);
    }

    $producto = Producto::factory()->publicado()->create(['nombre' => 'Producto de prueba', 'slug' => 'producto-de-prueba']);
    VarianteProducto::factory()->create(['producto_id' => $producto->id, 'precio_centavos' => 25000]);
    $coleccion = Coleccion::factory()->create(['nombre' => 'Colección de prueba', 'slug' => 'coleccion-de-prueba']);
    $coleccion->productos()->attach($producto->id);

    return ['producto' => $producto, 'coleccion' => $coleccion, 'pagina' => $pagina->refresh()];
}

function clienteDePrueba(): User
{
    $cliente = User::factory()->create(['name' => 'Cliente de prueba']);
    $cliente->assignRole(CatalogoPermisos::ROL_CLIENTE);

    return $cliente;
}

/**
 * @return array<string, string>
 */
function urlsPublicas(array $tienda): array
{
    return [
        'inicio' => route('home'),
        'catálogo' => route('tienda.catalogo'),
        'colecciones' => route('tienda.colecciones.index'),
        'colección' => route('tienda.colecciones.show', $tienda['coleccion']->slug),
        'búsqueda' => route('tienda.buscar', ['q' => 'prueba']),
        'búsqueda vacía' => route('tienda.buscar', ['q' => 'sin-coincidencias']),
        'producto' => route('tienda.productos.show', $tienda['producto']->slug),
        'página' => route('tienda.paginas.show', $tienda['pagina']->slug),
        'carrito' => route('tienda.carrito.index'),
        'error 404' => url('/direccion-inexistente'),
    ];
}

/**
 * @return array<string, string>
 */
function urlsPortal(): array
{
    return [
        'cuenta' => route('cuenta.inicio'),
        'pedidos' => route('cuenta.pedidos.index'),
        'pagos' => route('cuenta.pagos.index'),
        'direcciones' => route('cuenta.direcciones.index'),
        'cotizaciones' => route('cuenta.cotizaciones.index'),
        'devoluciones' => route('cuenta.devoluciones.index'),
        'garantías' => route('cuenta.garantias.index'),
        'perfil' => route('profile.edit'),
    ];
}

test('public pages fit 390 px without horizontal overflow or JavaScript errors', function () {
    $tienda = tiendaDePrueba(anuncios: 3);

    foreach (urlsPublicas($tienda) as $nombre => $url) {
        $pagina = visit($url)->resize(390, 844);

        $pagina->assertScript('document.querySelector("#contenido") !== null', true)
            ->assertNoJavaScriptErrors()
            ->assertScript(SIN_DESBORDE_HORIZONTAL, true);

        expect($pagina->script(scriptObjetivosPequenos('[data-encabezado-publico]')))
            ->toBe([], "Objetivos táctiles < 44 px en el encabezado de «{$nombre}»");
    }
});

test('customer portal pages fit 390 px without horizontal overflow and with 44 px navigation targets', function () {
    $this->actingAs(clienteDePrueba());

    foreach (urlsPortal() as $nombre => $url) {
        $pagina = visit($url)->resize(390, 844);

        $pagina->assertNoJavaScriptErrors()
            ->assertScript(SIN_DESBORDE_HORIZONTAL, true);

        expect($pagina->script(scriptObjetivosPequenos('[data-encabezado-publico], nav[aria-label="Mi cuenta"]')))
            ->toBe([], "Objetivos táctiles < 44 px en «{$nombre}»");
    }
});

test('public and portal pages have no serious accessibility violations', function () {
    $tienda = tiendaDePrueba(anuncios: 2);
    $urls = urlsPublicas($tienda);

    foreach (['inicio', 'catálogo', 'búsqueda vacía', 'producto', 'colecciones', 'página', 'error 404'] as $nombre) {
        visit($urls[$nombre])->assertNoAccessibilityIssues(level: 1);
    }

    $this->actingAs(clienteDePrueba());

    foreach (['cuenta', 'pedidos', 'direcciones', 'garantías'] as $nombre) {
        visit(urlsPortal()[$nombre])->assertNoAccessibilityIssues(level: 1);
    }
});

test('the skip link is the first focus stop and moves focus to the main content', function () {
    tiendaDePrueba();

    $pagina = visit(route('tienda.catalogo'))->resize(1440, 900);

    $pagina->keys('#app', 'Tab')
        ->assertScript('document.activeElement?.textContent.trim()', 'Saltar al contenido')
        ->assertScript('document.activeElement?.getBoundingClientRect().top >= 0', true)
        ->keys('#app', 'Enter')
        ->assertScript('document.activeElement?.id', 'contenido');
});

test('the mobile menu traps focus, closes with Escape and returns focus to its button', function () {
    tiendaDePrueba();

    $pagina = visit(route('tienda.catalogo'))->resize(390, 844);

    $pagina->click('button[aria-controls="menu-movil-publico"]')
        ->assertVisible('#menu-movil-publico')
        ->assertScript('document.getElementById("menu-movil-publico").contains(document.activeElement)', true);

    $pagina->keys('#menu-movil-publico', array_fill(0, 12, 'Tab'))
        ->assertScript('document.getElementById("menu-movil-publico").contains(document.activeElement)', true);

    $pagina->keys('#menu-movil-publico', ['Shift+Tab', 'Shift+Tab', 'Shift+Tab'])
        ->assertScript('document.getElementById("menu-movil-publico").contains(document.activeElement)', true)
        ->keys('#menu-movil-publico', 'Escape')
        ->assertMissing('#menu-movil-publico')
        ->assertScript('document.activeElement?.getAttribute("aria-controls")', 'menu-movil-publico')
        ->assertScript('document.documentElement.style.overflow', '');
});

test('the header search opens focused, closes with Escape and searches the catalog', function () {
    tiendaDePrueba();

    $pagina = visit(route('home'))->resize(390, 844);

    $pagina->click('[data-boton-busqueda]')
        ->assertVisible('#buscador-publico')
        ->assertScript('document.activeElement?.id', 'busqueda-publica')
        ->keys('#busqueda-publica', 'Escape')
        ->assertNotPresent('#buscador-publico')
        ->assertScript('document.activeElement?.hasAttribute("data-boton-busqueda")', true);

    $pagina->click('[data-boton-busqueda]')
        ->type('#busqueda-publica', 'prueba')
        ->keys('#busqueda-publica', 'Enter')
        ->assertPathIs('/buscar')
        ->assertQueryStringHas('q', 'prueba')
        ->assertSee('Producto de prueba')
        ->assertValue('#busqueda-catalogo', 'prueba')
        ->assertNoJavaScriptErrors();
});

test('announcements live in the layout header, above a transparent hero and on regular pages', function () {
    tiendaDePrueba(anuncios: 2);

    $pagina = visit(route('home'))->resize(1440, 900);

    $pagina->assertSeeIn('[data-encabezado-publico] [data-barra-anuncios]', 'Anuncio de prueba 1')
        ->assertDataAttribute('[data-encabezado-publico]', 'solido', 'false')
        ->assertScript('document.querySelector("[data-hero-fabricacion] h1").getBoundingClientRect().top >= document.querySelector("[data-encabezado-publico]").offsetHeight', true)
        ->click('[aria-label="Anuncio siguiente"]')
        ->assertSeeIn('[data-barra-anuncios]', 'Anuncio de prueba 2');

    $pagina->navigate(route('tienda.catalogo'))
        ->assertCount('[data-barra-anuncios]', 1)
        ->assertScript('parseFloat(getComputedStyle(document.getElementById("contenido")).paddingTop) >= document.querySelector("[data-encabezado-publico]").offsetHeight - 1', true)
        ->assertNoJavaScriptErrors();

    $this->actingAs(clienteDePrueba());

    visit(route('cuenta.inicio'))->assertNotPresent('[data-barra-anuncios]');
});

test('store pages show everything at once with reduced motion and never load the 3D scene on mobile', function () {
    tiendaDePrueba();

    $pagina = visit(route('home'), ['reducedMotion' => 'reduce'])->resize(1440, 900);

    $pagina->assertScript("matchMedia('(prefers-reduced-motion: reduce)').matches", true)
        ->assertVisible('[data-hero-fabricacion] h1')
        ->assertScript('Array.from(document.querySelectorAll("#contenido *")).filter((el) => !el.closest("[aria-hidden=true], .sr-only") && el.getClientRects().length > 0 && getComputedStyle(el).opacity === "0").length', 0)
        ->assertScript('document.documentElement.classList.contains("lenis")', false)
        ->assertNotPresent('[data-escena-3d]');

    visit(route('home'))->on()->mobile()
        ->wait(0.5)
        ->assertNotPresent('[data-escena-3d]')
        ->assertScript('performance.getEntriesByType("resource").some((r) => r.name.includes("escenaFabricacion"))', false);
});

test('branded error pages render without shared data and offer a way back', function () {
    visit(url('/direccion-inexistente'))
        ->assertSee('No encontramos esta página')
        ->assertSee('Ir al inicio')
        ->assertDataAttribute('[data-estado-error]', 'estado-error', '404')
        ->assertNoJavaScriptErrors();

    $this->app->maintenanceMode()->activate([]);

    try {
        visit(route('home'))
            ->assertSee('Sitio en mantenimiento')
            ->assertSee('Volver a intentar')
            ->assertNoJavaScriptErrors();
    } finally {
        $this->app->maintenanceMode()->deactivate();
    }
});
