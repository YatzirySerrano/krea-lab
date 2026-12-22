<?php

use App\Actions\Contenido\PublicarPagina;
use App\Models\CategoriaProducto;
use App\Models\Coleccion;
use App\Models\PaginaContenido;
use App\Models\Producto;
use App\Models\SeccionContenido;
use App\Models\User;
use App\Models\VarianteProducto;
use App\Services\Configuracion\ServicioConfiguracion;
use Inertia\Testing\AssertableInertia as Assert;

function publicar(PaginaContenido $pagina): PaginaContenido
{
    SeccionContenido::factory()->textoLargo()->for($pagina, 'pagina')->create();
    app(PublicarPagina::class)->publicar($pagina, User::factory()->create());

    return $pagina->refresh();
}

test('the sitemap lists only public, indexable content', function () {
    $servicio = publicar(PaginaContenido::factory()->servicio()->create(['slug' => 'servicio-publico']));
    publicar(PaginaContenido::factory()->create(['slug' => 'no-indexable', 'indexable' => false]));
    publicar(PaginaContenido::factory()->legal()->create(['slug' => 'legal-sin-aprobar']));
    PaginaContenido::factory()->create(['slug' => 'pagina-borrador']);
    VarianteProducto::factory()->create(['producto_id' => Producto::factory()->publicado()->create(['slug' => 'producto-publico'])]);
    VarianteProducto::factory()->create(['producto_id' => Producto::factory()->create(['slug' => 'producto-borrador'])]);
    CategoriaProducto::factory()->create(['slug' => 'categoria-visible']);
    CategoriaProducto::factory()->create(['slug' => 'categoria-oculta', 'visible' => false]);
    Coleccion::factory()->create(['slug' => 'coleccion-visible', 'visible' => true]);
    Coleccion::factory()->create(['slug' => 'coleccion-oculta', 'visible' => false]);

    $respuesta = $this->get('/sitemap.xml')->assertOk()->assertHeader('Content-Type', 'application/xml; charset=UTF-8');
    $xml = $respuesta->getContent();

    expect($xml)->toContain(route('tienda.servicios.show', 'servicio-publico'))
        ->toContain(route('tienda.productos.show', 'producto-publico'))
        ->toContain(route('tienda.categorias.show', 'categoria-visible'))
        ->toContain(route('tienda.colecciones.show', 'coleccion-visible'))
        ->not->toContain('no-indexable')
        ->not->toContain('legal-sin-aprobar')
        ->not->toContain('pagina-borrador')
        ->not->toContain('producto-borrador')
        ->not->toContain('categoria-oculta')
        ->not->toContain('coleccion-oculta')
        ->not->toContain('/admin');

    expect(simplexml_load_string((string) $xml))->not->toBeFalse()
        ->and($servicio->esIndexable())->toBeTrue();
});

test('robots.txt blocks private areas and points to the sitemap', function () {
    $texto = $this->get('/robots.txt')->assertOk()->getContent();

    foreach (['/admin', '/cuenta', '/carrito', '/checkout', '/settings', '/buscar'] as $ruta) {
        expect($texto)->toContain("Disallow: {$ruta}\n");
    }

    expect($texto)->toContain('Sitemap: '.route('tienda.sitemap'));
});

test('pages carry canonical, open graph data and organization json-ld from configured data only', function () {
    app(ServicioConfiguracion::class)->guardar('empresa', ['nombre_comercial' => 'KREA LAB', 'correo_contacto' => 'hola@example.com'], User::factory()->create());
    app(ServicioConfiguracion::class)->guardar('redes_sociales', ['instagram' => 'https://instagram.com/ejemplo'], User::factory()->create());
    $pagina = publicar(PaginaContenido::factory()->servicio()->create(['slug' => 'grabado', 'seo_titulo' => 'Grabado', 'seo_descripcion' => 'Descripción SEO']));

    $props = $this->get(route('tienda.servicios.show', 'grabado'))->viewData('page')['props'];
    $estructurados = collect($props['pagina']['seo']['datosEstructurados'])->map(fn (string $json) => json_decode($json, true));
    $organizacion = $estructurados->firstWhere('@type', 'Organization');

    expect($props['pagina']['seo']['canonica'])->toBe(route('tienda.servicios.show', 'grabado'))
        ->and($props['pagina']['seo']['titulo'])->toBe('Grabado')
        ->and($props['pagina']['seo']['descripcion'])->toBe('Descripción SEO')
        ->and($organizacion['name'])->toBe('KREA LAB')
        ->and($organizacion['email'])->toBe('hola@example.com')
        ->and($organizacion['sameAs'])->toBe(['https://instagram.com/ejemplo'])
        ->and($organizacion)->not->toHaveKey('telephone')
        ->and($estructurados->firstWhere('@type', 'BreadcrumbList'))->not->toBeNull()
        ->and($pagina->exists)->toBeTrue();
});

test('json-ld cannot break out of its script tag', function () {
    app(ServicioConfiguracion::class)->guardar('empresa', ['nombre_comercial' => 'X</script><script>alert(1)</script>'], User::factory()->create());

    $props = $this->get(route('tienda.catalogo'))->viewData('page')['props'];

    expect(implode('', $props['seo']['datosEstructurados']))->not->toContain('</script');
});

test('search results and filtered listings are not indexed', function () {
    $this->get(route('tienda.buscar', ['q' => 'taza']))
        ->assertInertia(fn (Assert $page) => $page->where('seo.indexable', false)->where('contexto.tipo', 'busqueda'));

    $this->get(route('tienda.catalogo', ['orden' => 'novedades']))
        ->assertInertia(fn (Assert $page) => $page->where('seo.indexable', false)->where('seo.canonica', route('tienda.catalogo')));

    $this->get(route('tienda.catalogo'))->assertInertia(fn (Assert $page) => $page->where('seo.indexable', true));
});

test('private areas send a noindex header and public pages do not', function () {
    $this->get(route('login'))->assertHeader('X-Robots-Tag', 'noindex, nofollow');
    $this->actingAs(User::factory()->create())->get(route('cuenta.inicio'))->assertHeader('X-Robots-Tag', 'noindex, nofollow');
    $this->get(route('admin.panel'))->assertHeader('X-Robots-Tag', 'noindex, nofollow');
    $this->get(route('home'))->assertHeaderMissing('X-Robots-Tag');
});
