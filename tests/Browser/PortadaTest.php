<?php

use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

/*
| Portada publicada completa (todas las secciones del contrato `resources/js/types/contenido.ts`, con medios de
| prueba) en 1440, 768 y 390 px: render, visibilidad tras desplazarse, sin desbordamiento horizontal, sin titulares
| solapados (geometría DOM), sin errores de consola, animaciones que avanzan con el desplazamiento y todo estático
| y visible con movimiento reducido.
|
| Los datos son sintéticos con la forma exacta del contrato (como `marca/Muestrario`): la página real `tienda/Inicio`
| se monta en una ruta solo de prueba y los medios son PNG generados al vuelo. Ningún texto comercial real.
|
| Capturas de página completa: storage/capturas/<fecha>/portada/ (carpeta ignorada por git).
*/

pest()->group('browser');

const VIEWPORTS_PORTADA = [
    'escritorio' => ['width' => 1440, 'height' => 900],
    'tableta' => ['width' => 768, 'height' => 1024],
    'movil' => ['width' => 390, 'height' => 844],
];

/**
 * Medio del contrato que apunta a un PNG de prueba generado por la ruta `/__medio-prueba`.
 *
 * @return array<string, mixed>
 */
function medioPortada(int $ancho, int $alto, int $tono, string $alt): array
{
    return [
        'tipo' => 'imagen',
        'url' => "/__medio-prueba/{$ancho}/{$alto}/{$tono}.png",
        'srcset' => null,
        'ancho' => $ancho,
        'alto' => $alto,
        'alt' => $alt,
        'poster' => null,
        'focal' => ['x' => 50, 'y' => 50],
        'credito' => null,
    ];
}

/**
 * Portada completa con ritmo de capítulos (superficies alternadas).
 *
 * @return list<array<string, mixed>>
 */
function seccionesPortada(): array
{
    $efectos = ['revelado' => true, 'parallax' => true, 'escena3d' => true, 'fijar' => true];
    $id = 0;
    $base = function (string $tipo, string $superficie, array $datos, string $variante = 'predeterminada') use (&$id, $efectos): array {
        $id++;

        return ['id' => $id, 'tipo' => $tipo, 'variante' => $variante, 'ancla' => null, 'superficie' => $superficie, 'efectos' => $efectos, 'datos' => $datos];
    };
    $enlace = fn (string $texto): array => ['texto' => $texto, 'url' => '/catalogo'];

    return [
        $base('hero', 'marino', [
            'titular' => 'Titular de prueba del hero en dos líneas',
            'subtitulo' => 'Subtítulo de prueba del hero.',
            'eslogan' => 'Eslogan de prueba',
            'ctaPrimario' => $enlace('Acción principal'),
            'ctaSecundario' => $enlace('Acción secundaria'),
            'medioRespaldo' => medioPortada(1600, 1200, 0, 'Respaldo del hero'),
        ]),
        $base('manifiesto', 'crema', [
            'texto' => 'Texto de prueba del manifiesto con suficientes palabras para recorrer el revelado ligado al desplazamiento de la página.',
            'medio' => null,
        ]),
        $base('indice_lineas', 'blanco', ['titulo' => 'Índice de prueba', 'lineas' => [
            ['id' => 1, 'slug' => 'uno', 'titulo' => 'Primera línea', 'resumen' => 'Resumen de prueba uno.', 'medio' => medioPortada(1000, 1250, 1, 'Línea uno'), 'url' => '/catalogo', 'disponible' => true],
            ['id' => 2, 'slug' => 'dos', 'titulo' => 'Segunda línea', 'resumen' => 'Resumen de prueba dos.', 'medio' => medioPortada(1000, 1250, 2, 'Línea dos'), 'url' => '/catalogo', 'disponible' => true],
            ['id' => 3, 'slug' => 'tres', 'titulo' => 'Tercera línea', 'resumen' => 'Resumen de prueba tres.', 'medio' => null, 'url' => null, 'disponible' => false],
        ]]),
        $base('capas', 'blanco', []),
        $base('galeria', 'marino', [
            'titulo' => 'Galería de prueba',
            'texto' => 'Texto de prueba de la galería.',
            'barridoLaser' => true,
            'imagenes' => [
                ['medio' => medioPortada(1200, 1500, 3, 'Galería uno'), 'pie' => 'Pie de prueba uno'],
                ['medio' => medioPortada(1200, 900, 4, 'Galería dos'), 'pie' => null],
                ['medio' => medioPortada(1000, 1000, 1, 'Galería tres'), 'pie' => 'Pie de prueba tres'],
                ['medio' => medioPortada(1500, 1000, 2, 'Galería cuatro'), 'pie' => null],
                ['medio' => medioPortada(1000, 1250, 0, 'Galería cinco'), 'pie' => 'Pie de prueba cinco'],
            ],
        ], 'mosaico'),
        $base('colecciones', 'agua', ['titulo' => 'Colecciones de prueba', 'colecciones' => [
            ['id' => 1, 'slug' => 'x', 'nombre' => 'Colección X', 'descripcion' => 'Descripción de prueba X.', 'url' => '/catalogo', 'medio' => medioPortada(1200, 900, 3, 'Colección X')],
            ['id' => 2, 'slug' => 'y', 'nombre' => 'Colección Y', 'descripcion' => null, 'url' => '/catalogo', 'medio' => medioPortada(1000, 1250, 4, 'Colección Y')],
        ]]),
        $base('proceso', 'marino', ['titulo' => 'Proceso de prueba', 'escenas' => [
            ['id' => 1, 'palabra' => 'Primera', 'frase' => 'Frase de prueba uno.', 'medio' => medioPortada(1600, 1000, 0, 'Escena uno')],
            ['id' => 2, 'palabra' => 'Segunda', 'frase' => 'Frase de prueba dos.', 'medio' => medioPortada(1600, 1000, 3, 'Escena dos')],
            ['id' => 3, 'palabra' => 'Tercera', 'frase' => 'Frase de prueba tres.', 'medio' => medioPortada(1600, 1000, 1, 'Escena tres')],
        ]]),
        $base('personalizacion', 'crema', [
            'titulo' => 'Personalización de prueba',
            'texto' => 'Texto de prueba de la personalización.',
            'pasos' => [
                ['titulo' => 'Paso de prueba uno', 'texto' => 'Explicación de prueba del primer paso.'],
                ['titulo' => 'Paso de prueba dos', 'texto' => 'Explicación de prueba del segundo paso.'],
                ['titulo' => 'Paso de prueba tres', 'texto' => 'Explicación de prueba del tercer paso.'],
            ],
            'medio' => medioPortada(1200, 900, 2, 'Personalización'),
            'ctaPrimario' => $enlace('Acción de personalizar'),
            'ctaSecundario' => $enlace('Acción alternativa'),
        ], 'pasos'),
        $base('productos', 'blanco', ['titulo' => 'Productos de prueba', 'texto' => 'Texto de prueba de productos.', 'enlace' => $enlace('Ver todo'), 'productos' => [
            ['id' => 1, 'slug' => 'a', 'nombre' => 'Producto A', 'url' => '/catalogo', 'medio' => medioPortada(1000, 1000, 1, 'Producto A'), 'precioCentavos' => 125000, 'precioAnteriorCentavos' => 150000, 'sujetoACotizacion' => false, 'personalizable' => true],
            ['id' => 2, 'slug' => 'b', 'nombre' => 'Producto B', 'url' => '/catalogo', 'medio' => medioPortada(1000, 1000, 2, 'Producto B'), 'precioCentavos' => null, 'precioAnteriorCentavos' => null, 'sujetoACotizacion' => true, 'personalizable' => false],
            ['id' => 3, 'slug' => 'c', 'nombre' => 'Producto C', 'url' => '/catalogo', 'medio' => medioPortada(1000, 1000, 3, 'Producto C'), 'precioCentavos' => 9900, 'precioAnteriorCentavos' => null, 'sujetoACotizacion' => false, 'personalizable' => false],
            ['id' => 4, 'slug' => 'd', 'nombre' => 'Producto D', 'url' => '/catalogo', 'medio' => medioPortada(1000, 1000, 4, 'Producto D'), 'precioCentavos' => 45000, 'precioAnteriorCentavos' => null, 'sujetoACotizacion' => false, 'personalizable' => true],
        ]]),
        $base('texto_medio', 'agua', ['titulo' => 'Texto y medio de prueba', 'texto' => 'Párrafo de prueba.', 'medio' => medioPortada(1000, 1250, 0, 'Grabado'), 'enlace' => $enlace('Enlace de prueba'), 'barridoLaser' => true], 'medio_izquierda'),
        $base('capas', 'agua', []),
        $base('marquee', 'marino', ['lineaSolida' => 'Línea sólida de prueba', 'lineaContorno' => 'Línea de contorno de prueba']),
        $base('envios', 'blanco', ['titulo' => 'Envíos de prueba', 'texto' => 'Texto de prueba de envíos.', 'enlace' => $enlace('Enlace de envíos'), 'metodos' => [
            ['id' => 1, 'nombre' => 'Método con costo', 'descripcion' => 'Descripción de prueba del método.', 'tipo' => 'paqueteria', 'costoDesdeCentavos' => 15000, 'tiempo' => 'Tiempo de prueba'],
            ['id' => 2, 'nombre' => 'Método sin costo definido', 'descripcion' => null, 'tipo' => 'recoger_en_tienda', 'costoDesdeCentavos' => null, 'tiempo' => null],
        ]], 'lista'),
        $base('productos', 'crema', ['titulo' => 'Sección vacía de prueba', 'texto' => null, 'enlace' => null, 'productos' => []]),
        $base('preguntas', 'crema', ['titulo' => 'Preguntas de prueba', 'preguntas' => [
            ['id' => 1, 'pregunta' => '¿Pregunta de prueba uno?', 'respuesta' => 'Respuesta de prueba uno.', 'categoria' => null],
            ['id' => 2, 'pregunta' => '¿Pregunta de prueba dos?', 'respuesta' => 'Respuesta de prueba dos.', 'categoria' => null],
        ]]),
        $base('llamado', 'marino', ['titulo' => 'Llamado de prueba', 'texto' => 'Texto del llamado de prueba.', 'ctaPrimario' => $enlace('Acción del llamado'), 'ctaSecundario' => null]),
    ];
}

/**
 * Prop `tienda` con pie administrable (enlaces a páginas publicadas) y contacto de prueba.
 *
 * @return array<string, mixed>
 */
function datosTiendaPortada(): array
{
    return [
        'anuncios' => [],
        'contacto' => ['whatsapp' => '5500000000', 'direccion' => 'Dirección de prueba', 'mapa' => null],
        'redes' => [['red' => 'instagram', 'url' => 'https://example.test/red']],
        'pie' => [
            'descripcion' => 'Descripción de prueba del pie.',
            'columnas' => [
                ['titulo' => 'Servicios', 'enlaces' => [
                    ['texto' => 'Servicio de prueba A', 'url' => '/servicios/impresion-3d'],
                    ['texto' => 'Servicio de prueba B', 'url' => '/servicios/grabado-laser'],
                ]],
                ['titulo' => 'Empresa', 'enlaces' => [
                    ['texto' => 'Página de prueba', 'url' => '/paginas/contacto'],
                    ['texto' => 'Otra página', 'url' => '/paginas/otra'],
                ]],
                ['titulo' => 'Tienda', 'enlaces' => [['texto' => 'Catálogo', 'url' => '/catalogo']]],
            ],
            'correo' => 'contacto@example.test',
            'telefono' => null,
            'horario' => 'Horario de prueba',
            'leyenda' => 'Leyenda legal de prueba.',
        ],
    ];
}

function registrarPortada(): string
{
    Route::get('/__medio-prueba/{ancho}/{alto}/{tono}.png', function (int $ancho, int $alto, int $tono) {
        $imagen = imagecreatetruecolor($ancho, $alto);
        $paletas = [
            [[17, 22, 39], [14, 100, 112], [92, 229, 219]],
            [[253, 232, 213], [74, 82, 104], [17, 22, 39]],
            [[228, 247, 244], [8, 118, 111], [17, 22, 39]],
            [[10, 14, 26], [0, 218, 206], [253, 244, 236]],
            [[74, 82, 104], [253, 232, 213], [14, 100, 112]],
        ];
        [$fondo, $medio, $luz] = $paletas[$tono % count($paletas)];
        imagefill($imagen, 0, 0, imagecolorallocate($imagen, ...$fondo));

        // Capas horizontales de grosor creciente (evocan la deposición) y un bloque diagonal de luz.
        $y = (int) ($alto * 0.35);
        for ($capa = 0; $y < $alto; $capa++) {
            $grosor = 6 + $capa * 5;
            $color = imagecolorallocate($imagen, ...($capa % 2 === 0 ? $medio : $fondo));
            imagefilledrectangle($imagen, (int) ($ancho * 0.12 * ($capa % 3)), $y, $ancho, $y + $grosor, $color);
            $y += $grosor + 4;
        }
        imagefilledpolygon($imagen, [(int) ($ancho * 0.55), 0, $ancho, 0, $ancho, (int) ($alto * 0.45)], imagecolorallocate($imagen, ...$luz));

        ob_start();
        imagepng($imagen, null, 6);

        return response(ob_get_clean(), 200, ['Content-Type' => 'image/png', 'Cache-Control' => 'public, max-age=600']);
    });

    Route::middleware('web')->get('/__portada', fn () => Inertia::render('tienda/Inicio', [
        'pagina' => [
            'slug' => 'inicio',
            'titulo' => 'Inicio',
            'pendienteAprobacion' => false,
            'actualizadaEn' => null,
            'secciones' => seccionesPortada(),
            'seo' => ['titulo' => 'Portada de prueba', 'descripcion' => null, 'canonica' => url('/'), 'imagen' => null, 'indexable' => false, 'datosEstructurados' => []],
        ],
        'vistaPrevia' => false,
        'tienda' => datosTiendaPortada(),
    ]));

    return '/__portada';
}

/**
 * Recorre la página de arriba abajo en pasos (dispara revelados, pines y animaciones) y vuelve al inicio.
 */
function recorrerPortada(mixed $pagina, int $pasos = 28): mixed
{
    $alto = (int) $pagina->script('document.documentElement.scrollHeight');
    $tramo = max(300, (int) ($alto / $pasos));

    for ($y = 0; $y <= $alto; $y += $tramo) {
        $pagina->script("window.scrollTo(0, {$y})");
        $pagina->wait(0.12);
    }

    $pagina->wait(1.2);

    return $pagina;
}

function carpetaCapturasPortada(): string
{
    $carpeta = storage_path('capturas/'.now('America/Mexico_City')->format('Y-m-d').'/portada');
    File::ensureDirectoryExists($carpeta);

    return $carpeta;
}

function guardarCapturaPortada(mixed $pagina, string $nombre): void
{
    // Solo para la captura: las imágenes diferidas fuera del viewport no se piden en una captura de página completa.
    $pagina->script('document.querySelectorAll(\'img[loading="lazy"]\').forEach((img) => { img.loading = "eager"; })');
    for ($intento = 0; $intento < 40 && $pagina->script('[...document.images].every((img) => img.complete)') !== true; $intento++) {
        $pagina->wait(0.25);
    }
    $pagina->wait(0.8);
    $temporal = 'portada-temporal__'.$nombre;
    $pagina->screenshot(fullPage: true, filename: $temporal);
    File::move(base_path("tests/Browser/Screenshots/{$temporal}.png"), carpetaCapturasPortada()."/{$nombre}.png");
}

/** Tipos que deben verse en la portada (la sección de productos vacía se omite). */
const TIPOS_PORTADA = ['hero', 'manifiesto', 'capas', 'indice_lineas', 'galeria', 'colecciones', 'proceso', 'personalizacion', 'productos', 'texto_medio', 'marquee', 'envios', 'preguntas', 'llamado'];

/** Pares de titulares visibles (h1–h3 con caja real) cuyas cajas se intersecan. */
const SCRIPT_TITULARES_SOLAPADOS = <<<'JS'
(() => {
    const cajas = [...document.querySelectorAll('main h1, main h2, main h3')]
        .filter((el) => el.checkVisibility({ opacityProperty: false, visibilityProperty: true }))
        .map((el) => ({ el, r: el.getBoundingClientRect() }))
        .filter(({ r }) => r.width > 4 && r.height > 4)
        .map(({ el, r }) => ({ texto: el.textContent.trim().slice(0, 30), x: r.left + scrollX, y: r.top + scrollY, w: r.width, h: r.height }));
    const solapes = [];
    for (let i = 0; i < cajas.length; i++) {
        for (let j = i + 1; j < cajas.length; j++) {
            const a = cajas[i], b = cajas[j];
            const x = Math.min(a.x + a.w, b.x + b.w) - Math.max(a.x, b.x);
            const y = Math.min(a.y + a.h, b.y + b.h) - Math.max(a.y, b.y);
            if (x > 2 && y > 2) solapes.push(`${a.texto} × ${b.texto}`);
        }
    }
    return solapes.join(' | ');
})()
JS;

dataset('viewports_portada', array_map(fn (array $viewport): array => [$viewport], VIEWPORTS_PORTADA));

test('the published home renders every chapter visibly without overflow, overlaps or console errors', function (array $viewport) {
    $url = registrarPortada();
    $movil = $viewport['width'] < 768;

    $pagina = visit($url, ['viewport' => $viewport, 'hasTouch' => $movil, 'isMobile' => $movil])
        ->assertNoJavaScriptErrors()
        ->assertNoConsoleLogs()
        ->assertSee('Titular de prueba del hero')
        ->assertSee('Acción principal');

    // La sección sin productos no deja hueco ni mensaje.
    $pagina->assertDontSee('Sección vacía de prueba')
        ->assertDontSee('aún no está publicado');

    recorrerPortada($pagina);

    foreach (TIPOS_PORTADA as $tipo) {
        $pagina->assertPresent("[data-seccion=\"{$tipo}\"]");
    }

    // Cada capítulo es visible tras desplazarse hasta él: caja real y opacidad efectiva.
    foreach (TIPOS_PORTADA as $tipo) {
        $visible = $pagina->script(<<<JS
            (async () => {
                const el = document.querySelector('[data-seccion="{$tipo}"]');
                el.scrollIntoView({ block: 'start' });
                await new Promise((r) => setTimeout(r, 450));
                const r = el.getBoundingClientRect();
                return r.height > 40 && r.width >= innerWidth - 1 && el.checkVisibility({ opacityProperty: true, visibilityProperty: true });
            })()
        JS);
        expect($visible)->toBeTrue("La sección {$tipo} no es visible a {$viewport['width']} px");
    }

    $pagina->assertScript('document.documentElement.scrollWidth <= window.innerWidth', true);
    expect($pagina->script(SCRIPT_TITULARES_SOLAPADOS))->toBe('', "Titulares solapados a {$viewport['width']} px");

    // Pie administrable: descripción, columnas, contacto y leyenda.
    $pagina->assertSee('Descripción de prueba del pie.')
        ->assertSee('Leyenda legal de prueba.')
        ->assertPresent('footer a[href="mailto:contacto@example.test"]')
        ->assertNoJavaScriptErrors();

    $pagina->script('window.scrollTo(0, 0)');
    $pagina->wait(0.8);
    guardarCapturaPortada($pagina, "portada__{$viewport['width']}x{$viewport['height']}");
})->with('viewports_portada');

test('the header navigation only lists published editorial pages', function () {
    $url = registrarPortada();

    visit($url, ['viewport' => VIEWPORTS_PORTADA['escritorio']])
        ->assertPresent('nav[aria-label="Principal"] a[href="/servicios/impresion-3d"]')
        ->assertPresent('nav[aria-label="Principal"] a[href="/paginas/contacto"]')
        // No publicadas (no están en el pie): se omiten; una página que no es destino del encabezado tampoco entra.
        ->assertMissing('nav[aria-label="Principal"] a[href="/servicios/personalizacion"]')
        ->assertMissing('nav[aria-label="Principal"] a[href="/paginas/otra"]')
        ->assertScript('document.querySelectorAll(\'nav[aria-label="Principal"] a\').length', 5)
        ->assertNoJavaScriptErrors();
});

test('scroll-driven animations progress on desktop', function () {
    $url = registrarPortada();

    $pagina = visit($url, ['viewport' => VIEWPORTS_PORTADA['escritorio']])->wait(1);

    $opacidadPalabras = 'Math.min(...[...document.querySelectorAll(\'[data-seccion="manifiesto"] [data-palabra]\')].map((el) => +getComputedStyle(el).opacity))';
    $escalaCapas = '(() => { const m = getComputedStyle(document.querySelector(\'[data-puente] [data-banda]\')).transform; return m === "none" ? 1 : new DOMMatrix(m).a; })()';
    $parallax = 'getComputedStyle(document.querySelector(\'[data-seccion="galeria"] .foto-editorial [class*="will-change"]\')).transform';
    $progreso = 'getComputedStyle(document.querySelector(\'[data-seccion="personalizacion"] [data-progreso]\')).transform';

    $palabrasAntes = (float) $pagina->script($opacidadPalabras);
    $capasAntes = (float) $pagina->script($escalaCapas);
    expect($palabrasAntes)->toBeGreaterThanOrEqual(0.14)->toBeLessThanOrEqual(0.26);
    expect($capasAntes)->toBeLessThan(0.05);

    // Manifiesto: el fijado ocupa el tramo; recorrerlo lleva las palabras a opacidad plena.
    $inicioManifiesto = (int) $pagina->script('document.querySelector(\'[data-seccion="manifiesto"]\').getBoundingClientRect().top + scrollY');
    foreach ([0.2, 0.5, 0.9, 1.3] as $fraccion) {
        $pagina->script('window.scrollTo(0, '.($inicioManifiesto + (int) (900 * $fraccion)).')');
        $pagina->wait(0.4);
    }
    $pagina->wait(0.8);
    expect((float) $pagina->script($opacidadPalabras))->toBeGreaterThan($palabrasAntes + 0.5);

    // Capas: las bandas del puente se depositan al entrar al viewport.
    $pagina->script('document.querySelector(\'[data-puente]\').scrollIntoView({ block: "center" })');
    $pagina->wait(2.6);
    expect((float) $pagina->script($escalaCapas))->toBeGreaterThan(0.95);

    // Parallax de la galería: la capa interna cambia su transform al desplazarse.
    $pagina->script('document.querySelector(\'[data-seccion="galeria"] [data-galeria-imagen]\').scrollIntoView({ block: "end" })');
    $pagina->wait(0.9);
    $parallaxA = $pagina->script($parallax);
    $pagina->script('window.scrollBy(0, 500)');
    $pagina->wait(0.9);
    expect($pagina->script($parallax))->not->toBe($parallaxA)->not->toBe('none');

    // Personalización: la línea de progreso se rellena con el desplazamiento.
    $pagina->script('document.querySelector(\'[data-seccion="personalizacion"] [data-pasos]\').scrollIntoView({ block: "start" })');
    $pagina->wait(0.9);
    $progresoA = $pagina->script($progreso);
    $pagina->script('window.scrollBy(0, 400)');
    $pagina->wait(0.9);
    expect($pagina->script($progreso))->not->toBe($progresoA);

    $pagina->assertNoJavaScriptErrors();
});

test('with reduced motion everything is visible and static', function (array $viewport) {
    $url = registrarPortada();

    $pagina = visit($url, ['viewport' => $viewport, 'reducedMotion' => 'reduce'])
        ->assertNoJavaScriptErrors()
        ->assertScript("matchMedia('(prefers-reduced-motion: reduce)').matches", true)
        ->assertScript("[...document.querySelectorAll('[data-reveal]')].every((el) => el.hasAttribute('data-revelado'))", true)
        ->assertScript('[...document.querySelectorAll(\'[data-palabra]\')].every((el) => getComputedStyle(el).opacity === "1")', true)
        ->assertScript('[...document.querySelectorAll(\'[data-banda]\')].every((el) => getComputedStyle(el).transform === "none")', true)
        ->assertScript('[...document.querySelectorAll(\'.foto-editorial [class*="will-change"]\')].every((el) => getComputedStyle(el).transform === "none")', true)
        ->assertScript('getComputedStyle(document.querySelector(\'[data-progreso]\')).transform', 'none')
        ->assertScript("document.querySelectorAll('.pin-spacer, [data-escena-3d]').length", 0)
        ->assertAttribute('[data-hero-fabricacion]', 'data-modo-visual', 'respaldo');

    $antes = $pagina->script('document.querySelector(\'[data-seccion="marquee"] [data-pista]\').getBoundingClientRect().left');
    $pagina->wait(1);
    expect($pagina->script('document.querySelector(\'[data-seccion="marquee"] [data-pista]\').getBoundingClientRect().left'))->toBe($antes);

    $pagina->assertScript('document.documentElement.scrollWidth <= window.innerWidth', true);
    guardarCapturaPortada($pagina, "portada-reducido__{$viewport['width']}x{$viewport['height']}");
})->with([
    'escritorio' => [VIEWPORTS_PORTADA['escritorio']],
    'movil' => [VIEWPORTS_PORTADA['movil']],
]);

test('an unpublished home shows the brand cover instead of an empty page', function () {
    visit(route('home'), ['viewport' => VIEWPORTS_PORTADA['movil']])
        ->assertPresent('[data-portada-marca] img[src*="/brand/"]')
        ->assertSee('Ver catálogo')
        ->assertDontSee('aún no está publicado')
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth', true)
        ->assertNoJavaScriptErrors();
});
