<?php

use App\Enums\SuperficieSeccion;
use App\Enums\TipoMetodoEnvio;
use App\Enums\TipoSeccion;
use App\Models\ArchivoMedio;
use App\Models\Coleccion;
use App\Models\EscenaProceso;
use App\Models\LineaNegocio;
use App\Models\MetodoEnvio;
use App\Models\PaginaContenido;
use App\Models\PreguntaFrecuente;
use App\Models\Producto;
use App\Models\SeccionContenido;
use App\Models\VarianteProducto;
use App\Services\Contenido\MarkdownRestringido;
use App\Services\Contenido\Secciones\EsquemaSecciones;
use App\Services\Contenido\SerializadorContenido;

/**
 * Claves exactas de `datos` por tipo según `resources/js/types/contenido.ts`.
 */
dataset('claves del contrato', [
    'hero' => ['hero', ['titular', 'subtitulo', 'eslogan', 'ctaPrimario', 'ctaSecundario', 'medioRespaldo']],
    'manifiesto' => ['manifiesto', ['texto', 'medio']],
    'indice_lineas' => ['indice_lineas', ['titulo', 'lineas']],
    'marquee' => ['marquee', ['lineaSolida', 'lineaContorno']],
    'proceso' => ['proceso', ['titulo', 'escenas']],
    'productos' => ['productos', ['titulo', 'texto', 'enlace', 'productos']],
    'colecciones' => ['colecciones', ['titulo', 'colecciones']],
    'texto_medio' => ['texto_medio', ['titulo', 'texto', 'medio', 'enlace', 'barridoLaser']],
    'capas' => ['capas', []],
    'preguntas' => ['preguntas', ['titulo', 'preguntas']],
    'llamado' => ['llamado', ['titulo', 'texto', 'ctaPrimario', 'ctaSecundario']],
    'texto_largo' => ['texto_largo', ['titulo', 'html']],
    'galeria' => ['galeria', ['titulo', 'texto', 'imagenes', 'barridoLaser']],
    'personalizacion' => ['personalizacion', ['titulo', 'texto', 'pasos', 'medio', 'ctaPrimario', 'ctaSecundario']],
    'envios' => ['envios', ['titulo', 'texto', 'metodos', 'enlace']],
]);

/**
 * Las secciones que dependen de contenido vivo se omiten si queda vacío: crea lo mínimo para que se serialicen.
 *
 * @return array<string, mixed>
 */
function datosConReferencias(TipoSeccion $tipo): array
{
    return match ($tipo) {
        TipoSeccion::IndiceLineas => tap([], fn () => LineaNegocio::factory()->publica()->create()),
        TipoSeccion::Proceso => tap([], fn () => EscenaProceso::factory()->create()),
        TipoSeccion::Productos => tap([], fn () => VarianteProducto::factory()->create(['producto_id' => Producto::factory()->publicado()->create(['destacado' => true])])),
        TipoSeccion::Colecciones => tap([], fn () => Coleccion::factory()->create(['visible' => true, 'destacada' => true])),
        TipoSeccion::Preguntas => tap([], fn () => PreguntaFrecuente::factory()->create()),
        TipoSeccion::Galeria => ['imagenes' => [['medio_id' => ArchivoMedio::factory()->create()->id, 'pie' => null]]],
        TipoSeccion::Envios => tap([], fn () => MetodoEnvio::query()->forceCreate(['nombre' => 'Recoger', 'clave' => 'recoger', 'tipo' => TipoMetodoEnvio::RecogerEnTienda, 'activo' => true, 'orden' => 0])),
        default => [],
    };
}

test('every section type serializes to the exact contract shape', function (string $tipo, array $claves) {
    $tipoSeccion = TipoSeccion::from($tipo);
    $pagina = PaginaContenido::factory()->create();
    SeccionContenido::factory()->for($pagina, 'pagina')->create([
        'tipo' => $tipoSeccion,
        'variante' => $tipoSeccion->variantes()[0],
        'superficie' => SuperficieSeccion::Agua,
        'efectos' => ['revelado' => true, 'escena3d' => true, 'fijar' => true],
        'datos' => EsquemaSecciones::normalizar($tipoSeccion, datosConReferencias($tipoSeccion)),
    ]);

    $serializada = app(SerializadorContenido::class)->pagina($pagina->refresh(), vistaPrevia: true)['secciones'][0];
    $json = json_decode((string) json_encode($serializada), true);

    expect(array_keys($serializada))->toBe(['id', 'tipo', 'variante', 'ancla', 'superficie', 'efectos', 'datos'])
        ->and($serializada['superficie'])->toBe('agua')
        ->and(array_keys($serializada['efectos']))->toBe($tipoSeccion->efectosPermitidos())
        ->and(array_keys((array) $serializada['datos']))->toBe($claves);

    if ($tipo === 'capas') {
        expect(json_encode($serializada['datos']))->toBe('{}');
    }

    expect($json)->toBeArray();
})->with('claves del contrato');

test('referenced content resolves live with the contract shapes and only public items', function () {
    $medio = ArchivoMedio::factory()->create(['credito' => 'Foto: Ana', 'licencia' => 'CC BY 4.0', 'foco_x' => 30]);
    $decorativa = ArchivoMedio::factory()->create(['es_decorativa' => true, 'texto_alternativo' => null]);
    LineaNegocio::factory()->publica()->create(['titulo' => 'Impresión', 'archivo_medio_id' => $medio->id, 'orden' => 1]);
    LineaNegocio::factory()->create(['titulo' => 'Sublimación', 'orden' => 2, 'publicada' => true, 'visible' => true, 'disponible' => false]);
    LineaNegocio::factory()->create(['titulo' => 'Borrador', 'publicada' => false, 'disponible' => true]);
    EscenaProceso::factory()->create(['palabra' => 'Imagina', 'archivo_medio_id' => $decorativa->id]);
    EscenaProceso::factory()->create(['palabra' => 'Oculta', 'visible' => false]);
    PreguntaFrecuente::factory()->create(['pregunta' => '¿Publicada?', 'categoria' => 'Envíos']);
    PreguntaFrecuente::factory()->create(['pregunta' => '¿Borrador?', 'publicada' => false, 'categoria' => 'Envíos']);
    $publicado = VarianteProducto::factory()->create(['producto_id' => Producto::factory()->publicado()->create(['destacado' => true]), 'precio_centavos' => 30000, 'precio_comparacion_centavos' => 45000])->producto;
    VarianteProducto::factory()->create(['producto_id' => Producto::factory()->create(['destacado' => true])]);
    Coleccion::factory()->create(['nombre' => 'Visible', 'visible' => true, 'destacada' => true]);
    Coleccion::factory()->create(['nombre' => 'Oculta', 'visible' => false, 'destacada' => true]);

    $secciones = app(SerializadorContenido::class)->secciones([
        ['id' => 1, 'tipo' => 'indice_lineas', 'variante' => 'lista', 'ancla' => null, 'superficie' => 'crema', 'efectos' => [], 'datos' => ['titulo' => null]],
        ['id' => 2, 'tipo' => 'proceso', 'variante' => 'secuencia', 'ancla' => 'proceso', 'superficie' => 'crema', 'efectos' => [], 'datos' => []],
        ['id' => 3, 'tipo' => 'preguntas', 'variante' => 'acordeon', 'ancla' => null, 'superficie' => 'crema', 'efectos' => [], 'datos' => ['titulo' => 'Dudas', 'categoria' => 'Envíos']],
        ['id' => 4, 'tipo' => 'productos', 'variante' => 'rejilla', 'ancla' => null, 'superficie' => 'crema', 'efectos' => [], 'datos' => ['titulo' => 'Destacados', 'fuente' => 'destacados']],
        ['id' => 5, 'tipo' => 'colecciones', 'variante' => 'rejilla', 'ancla' => null, 'superficie' => 'crema', 'efectos' => [], 'datos' => ['titulo' => 'Colecciones']],
        ['id' => 6, 'tipo' => 'texto_medio', 'variante' => 'variante_inexistente', 'ancla' => null, 'superficie' => 'crema', 'efectos' => [], 'datos' => ['titulo' => 'T', 'texto' => 'X', 'medio_id' => 999999]],
        ['id' => 7, 'tipo' => 'tipo_retirado', 'variante' => 'x', 'ancla' => null, 'superficie' => 'crema', 'efectos' => [], 'datos' => []],
    ]);

    expect($secciones)->toHaveCount(6);

    $lineas = $secciones[0]['datos']['lineas'];
    expect($lineas)->toHaveCount(2)
        ->and(array_keys($lineas[0]))->toBe(['id', 'slug', 'titulo', 'resumen', 'medio', 'url', 'disponible'])
        ->and($lineas[1])->toMatchArray(['titulo' => 'Sublimación', 'disponible' => false, 'url' => null])
        ->and(array_keys($lineas[0]['medio']))->toBe(['tipo', 'url', 'srcset', 'ancho', 'alto', 'alt', 'poster', 'focal', 'credito'])
        ->and($lineas[0]['medio']['srcset'])->toContain('480w')
        ->and($lineas[0]['medio']['focal'])->toBe(['x' => 30, 'y' => 50])
        ->and($lineas[0]['medio']['credito'])->toBe('Foto: Ana · CC BY 4.0');

    expect(array_column($secciones[1]['datos']['escenas'], 'palabra'))->toBe(['Imagina'])
        ->and($secciones[1]['datos']['escenas'][0]['medio']['alt'])->toBe('')
        ->and(array_keys($secciones[1]['datos']['escenas'][0]))->toBe(['id', 'palabra', 'frase', 'medio']);

    expect(array_column($secciones[2]['datos']['preguntas'], 'pregunta'))->toBe(['¿Publicada?'])
        ->and(array_keys($secciones[2]['datos']['preguntas'][0]))->toBe(['id', 'pregunta', 'respuesta', 'categoria']);

    $productos = $secciones[3]['datos']['productos'];
    expect($productos)->toHaveCount(1)
        ->and(array_keys($productos[0]))->toBe(['id', 'slug', 'nombre', 'url', 'medio', 'precioCentavos', 'precioAnteriorCentavos', 'sujetoACotizacion', 'personalizable'])
        ->and($productos[0]['id'])->toBe($publicado->id)
        ->and($productos[0]['precioCentavos'])->toBe(30000)
        ->and($productos[0]['precioAnteriorCentavos'])->toBe(45000);

    expect(array_column($secciones[4]['datos']['colecciones'], 'nombre'))->toBe(['Visible'])
        ->and(array_keys($secciones[4]['datos']['colecciones'][0]))->toBe(['id', 'slug', 'nombre', 'descripcion', 'url', 'medio']);

    expect($secciones[5]['variante'])->toBe('medio_derecha')
        ->and($secciones[5]['datos']['medio'])->toBeNull();
});

test('restricted markdown is converted and sanitized on the server', function (string $markdown, array $prohibidos) {
    $html = app(MarkdownRestringido::class)->convertir($markdown);

    foreach ($prohibidos as $fragmento) {
        expect(strtolower($html))->not->toContain($fragmento);
    }
})->with([
    'raw script' => ['Hola <script>alert(1)</script>', ['<script', '</script']],
    'event handler' => ['<img src=x onerror=alert(1)>', ['<img', 'onerror']],
    'javascript link' => ['[clic](javascript:alert(1))', ['javascript:']],
    'data uri link' => ['[clic](data:text/html;base64,PHNjcmlwdD4=)', ['data:']],
    'markdown image' => ['![x](https://rastreo.example/pixel.png)', ['<img', 'rastreo']],
    'iframe' => ['<iframe src="https://example.com"></iframe>', ['<iframe']],
    'style attribute' => ['<p style="position:fixed">x</p>', ['style=']],
]);

test('allowed markdown keeps its structure with safe links', function () {
    $html = app(MarkdownRestringido::class)->convertir("# Título\n\nTexto **fuerte** y [enlace](https://example.com).\n\n- uno\n- dos");

    expect($html)->toContain('<h2>Título</h2>')
        ->toContain('<strong>fuerte</strong>')
        ->toContain('<a href="https://example.com" rel="noopener noreferrer nofollow">enlace</a>')
        ->toContain('<li>uno</li>')
        ->not->toContain('<h1>');
});
