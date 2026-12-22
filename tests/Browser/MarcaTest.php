<?php

use App\Models\User;
use App\Support\Permisos\CatalogoPermisos;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

/*
| Humo de la identidad de marca y de la arquitectura de movimiento (tienda pública).
| El muestrario `marca/Muestrario` no tiene ruta en la aplicación: se registra solo aquí.
*/

pest()->group('browser');

const SCRIPT_SIN_DESBORDE = 'document.documentElement.scrollWidth <= window.innerWidth';

/**
 * @return array<string, mixed>
 */
function medioDeMuestra(string $alt = 'Pieza de muestra'): array
{
    return [
        'tipo' => 'imagen',
        'url' => '/brand/logo-cuadrado.webp',
        'srcset' => null,
        'ancho' => 1254,
        'alto' => 1254,
        'alt' => $alt,
        'poster' => null,
        'focal' => ['x' => 50, 'y' => 50],
        'credito' => null,
    ];
}

/**
 * Una sección de cada tipo del contrato `resources/js/types/contenido.ts`.
 *
 * @return list<array<string, mixed>>
 */
function seccionesDeMuestra(): array
{
    $efectos = ['revelado' => true, 'parallax' => true, 'escena3d' => true, 'fijar' => true];
    $base = fn (int $id, string $tipo, string $superficie, array $datos): array => [
        'id' => $id,
        'tipo' => $tipo,
        'variante' => 'predeterminada',
        'ancla' => "muestra-{$id}",
        'superficie' => $superficie,
        'efectos' => $efectos,
        'datos' => $datos,
    ];
    $enlace = ['texto' => 'Acción de muestra', 'url' => '/'];

    return [
        $base(1, 'hero', 'marino', [
            'titular' => 'Titular de muestra para el hero',
            'subtitulo' => 'Subtítulo de muestra.',
            'eslogan' => 'Eslogan de muestra',
            'ctaPrimario' => $enlace,
            'ctaSecundario' => ['texto' => 'Acción secundaria', 'url' => '/'],
            'medioRespaldo' => medioDeMuestra(),
        ]),
        $base(2, 'manifiesto', 'crema', ['texto' => 'Texto de manifiesto de muestra con varias palabras para revelar.', 'medio' => medioDeMuestra()]),
        $base(3, 'indice_lineas', 'blanco', ['titulo' => 'Índice de muestra', 'lineas' => [
            ['id' => 1, 'slug' => 'uno', 'titulo' => 'Primera línea', 'resumen' => 'Resumen uno.', 'medio' => medioDeMuestra(), 'url' => '/'],
            ['id' => 2, 'slug' => 'dos', 'titulo' => 'Segunda línea', 'resumen' => 'Resumen dos.', 'medio' => null, 'url' => null],
        ]]),
        $base(4, 'marquee', 'marino', ['lineaSolida' => 'Línea sólida de muestra', 'lineaContorno' => 'Línea de contorno de muestra']),
        $base(5, 'proceso', 'marino', ['titulo' => 'Proceso de muestra', 'escenas' => [
            ['id' => 1, 'palabra' => 'Primera', 'frase' => 'Frase uno.', 'medio' => medioDeMuestra()],
            ['id' => 2, 'palabra' => 'Segunda', 'frase' => 'Frase dos.', 'medio' => medioDeMuestra()],
            ['id' => 3, 'palabra' => 'Tercera', 'frase' => 'Frase tres.', 'medio' => null],
        ]]),
        $base(6, 'productos', 'blanco', ['titulo' => 'Productos de muestra', 'texto' => null, 'enlace' => $enlace, 'productos' => [
            ['id' => 1, 'slug' => 'a', 'nombre' => 'Producto A', 'url' => '/', 'medio' => medioDeMuestra(), 'precioCentavos' => 125000, 'precioAnteriorCentavos' => 150000, 'sujetoACotizacion' => false, 'personalizable' => true],
            ['id' => 2, 'slug' => 'b', 'nombre' => 'Producto B', 'url' => '/', 'medio' => null, 'precioCentavos' => null, 'precioAnteriorCentavos' => null, 'sujetoACotizacion' => true, 'personalizable' => false],
            ['id' => 3, 'slug' => 'c', 'nombre' => 'Producto C', 'url' => '/', 'medio' => medioDeMuestra(), 'precioCentavos' => 9900, 'precioAnteriorCentavos' => null, 'sujetoACotizacion' => false, 'personalizable' => false],
        ]]),
        $base(7, 'colecciones', 'agua', ['titulo' => 'Colecciones de muestra', 'colecciones' => [
            ['id' => 1, 'slug' => 'x', 'nombre' => 'Colección X', 'descripcion' => 'Descripción X.', 'url' => '/', 'medio' => medioDeMuestra()],
            ['id' => 2, 'slug' => 'y', 'nombre' => 'Colección Y', 'descripcion' => null, 'url' => '/', 'medio' => medioDeMuestra()],
        ]]),
        $base(8, 'texto_medio', 'crema', ['titulo' => 'Texto y medio de muestra', 'texto' => 'Párrafo de muestra.', 'medio' => medioDeMuestra(), 'enlace' => $enlace, 'barridoLaser' => true]),
        $base(9, 'capas', 'blanco', []),
        $base(10, 'preguntas', 'blanco', ['titulo' => 'Preguntas de muestra', 'preguntas' => [
            ['id' => 1, 'pregunta' => '¿Pregunta uno?', 'respuesta' => 'Respuesta uno.', 'categoria' => 'General'],
            ['id' => 2, 'pregunta' => '¿Pregunta dos?', 'respuesta' => "Respuesta\ncon salto.", 'categoria' => null],
        ]]),
        $base(11, 'llamado', 'marino', ['titulo' => 'Llamado de muestra', 'texto' => 'Texto del llamado.', 'ctaPrimario' => $enlace, 'ctaSecundario' => null]),
        $base(12, 'texto_largo', 'blanco', ['titulo' => 'Texto largo de muestra', 'html' => '<p>Párrafo <strong>sanitizado</strong>.</p><ul><li>Uno</li></ul>']),
    ];
}

function registrarMuestrario(): string
{
    Route::middleware('web')->get('/__muestrario-marca', fn () => Inertia::render('marca/Muestrario', [
        'secciones' => seccionesDeMuestra(),
    ]));

    return '/__muestrario-marca';
}

test('the public store shows the official logo, header and footer without errors', function () {
    visit(route('home'))
        ->assertPresent('[data-encabezado-publico] img[alt="KREA LAB"]')
        ->assertPresent('footer img[src*="/brand/"]')
        ->assertPresent('a[href="#contenido"]')
        ->assertNoSmoke();
});

test('public pages have no horizontal overflow on a 390 px phone', function () {
    foreach ([route('home'), registrarMuestrario()] as $url) {
        visit($url)
            ->resize(390, 844)
            ->assertScript(SCRIPT_SIN_DESBORDE, true)
            ->assertVisible('[data-encabezado-publico]')
            ->assertNoJavaScriptErrors();
    }

    visit(route('login'))
        ->resize(390, 844)
        ->assertScript(SCRIPT_SIN_DESBORDE, true)
        ->assertVisible('aside span.lg\\:hidden img[alt="KREA LAB"]')
        ->assertNoJavaScriptErrors();
});

test('the mobile menu opens as a modal dialog and closes with escape', function () {
    visit(route('home'))
        ->resize(390, 844)
        ->click('[aria-controls="menu-movil-publico"]')
        ->assertVisible('#menu-movil-publico[role="dialog"]')
        ->keys('#menu-movil-publico', 'Escape')
        ->assertMissing('#menu-movil-publico');
});

test('every cms section type renders without console errors on desktop', function () {
    $pagina = visit(registrarMuestrario())
        ->assertSee('Titular de muestra para el hero')
        // Los dos CTA del hero son visibles desde el inicio, sin esperar la escena.
        ->assertSee('Acción de muestra')
        ->assertSee('Acción secundaria')
        ->assertNoSmoke();

    foreach (['hero', 'manifiesto', 'indice_lineas', 'marquee', 'proceso', 'productos', 'colecciones', 'texto_medio', 'capas', 'preguntas', 'llamado', 'texto_largo'] as $tipo) {
        $pagina->assertPresent("[data-seccion=\"{$tipo}\"]");
    }

    // Escritorio con WebGL: la escena 3D reemplaza al respaldo y el proceso se fija.
    $pagina->wait(1.5)
        ->assertAttribute('[data-hero-fabricacion]', 'data-modo-visual', '3d')
        ->assertPresent('[data-escena-3d]')
        ->assertAttribute('[data-proceso]', 'data-modo', 'fijo')
        ->assertNoJavaScriptErrors();

    $pagina->assertSee('$1,250.00')
        ->assertSee('Sujeto a cotización')
        ->assertPresent('.prosa-editorial strong');
});

test('content is visible immediately with reduced motion', function () {
    $pagina = visit(registrarMuestrario(), ['reducedMotion' => 'reduce'])
        ->assertNoJavaScriptErrors()
        ->assertScript("matchMedia('(prefers-reduced-motion: reduce)').matches", true)
        // Sin estados ocultos: todo elemento con v-reveal ya está revelado.
        ->assertScript("[...document.querySelectorAll('[data-reveal]')].every((el) => el.hasAttribute('data-revelado'))", true)
        // Sin escena 3D: el hero usa su medio de respaldo.
        ->assertAttribute('[data-hero-fabricacion]', 'data-modo-visual', 'respaldo')
        // El proceso no fija la sección: escenas manuales con controles.
        ->assertAttribute('[data-proceso]', 'data-modo', 'manual');

    $pagina->assertScript("getComputedStyle(document.querySelector('[data-seccion=\"llamado\"] h2')).opacity", '1');
});

test('the erp sidebar shows the brand logo', function () {
    $this->actingAs(User::factory()->conRol('administrador')->create());

    visit(route('admin.panel'))
        ->assertPresent('[data-slot="sidebar"] img[src*="/brand/"]')
        ->assertNoSmoke();
});

test('the customer portal uses the public header without smooth scrolling', function () {
    $cliente = User::factory()->create();
    $cliente->assignRole(CatalogoPermisos::ROL_CLIENTE);
    $this->actingAs($cliente);

    visit(route('cuenta.inicio'))
        ->assertPresent('[data-encabezado-publico]')
        ->assertScript("document.documentElement.classList.contains('lenis')", false)
        ->assertNoSmoke();
});

test('navigating inside the store keeps the content visible and cleans the previous page animations', function () {
    visit(registrarMuestrario())
        ->wait(1)
        ->click('[data-encabezado-publico] a[href="/"]:has(img)')
        ->wait(1)
        ->assertPathIs('/')
        ->assertScript("getComputedStyle(document.getElementById('contenido')).opacity", '1')
        ->assertScript("document.querySelectorAll('.pin-spacer, [data-escena-3d]').length", 0)
        ->assertNoJavaScriptErrors();
});
