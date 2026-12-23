<?php

use App\Actions\Contenido\GestionarMedios;
use App\Enums\EstadoPagina;
use App\Enums\TipoMetodoEnvio;
use App\Http\Middleware\CompartirDatosTienda;
use App\Models\ArchivoMedio;
use App\Models\MetodoEnvio;
use App\Models\PaginaContenido;
use App\Models\SeccionContenido;
use App\Models\TarifaEnvio;
use App\Models\User;
use App\Models\ZonaEnvio;
use App\Services\Configuracion\ServicioConfiguracion;
use App\Services\Contenido\SerializadorContenido;

beforeEach(function () {
    $this->administrador = User::factory()->conRol('administrador')->create();
});

/**
 * @param  array<string, mixed>  $datos
 * @return array<string, mixed>
 */
function seccionNueva(string $tipo, string $variante, array $datos, array $efectos = ['revelado' => true]): array
{
    return ['tipo' => $tipo, 'variante' => $variante, 'superficie' => 'crema', 'efectos' => $efectos, 'datos' => $datos, 'visible' => true];
}

/**
 * @param  array<string, mixed>  $datos
 * @return list<array<string, mixed>>
 */
function serializarUna(string $tipo, string $variante, array $datos): array
{
    return app(SerializadorContenido::class)->secciones([
        ['id' => 1, 'tipo' => $tipo, 'variante' => $variante, 'ancla' => null, 'superficie' => 'crema', 'efectos' => [], 'datos' => $datos],
    ]);
}

test('gallery, customization and shipping sections are saved through the editor with their closed schema', function () {
    $pagina = PaginaContenido::factory()->create();
    $imagen = ArchivoMedio::factory()->create();
    $ruta = route('admin.contenido.paginas.secciones.store', $pagina);

    $this->actingAs($this->administrador)->post($ruta, seccionNueva('galeria', 'mosaico', [
        'titulo' => 'En el taller', 'texto' => null, 'imagenes' => [['medio_id' => $imagen->id, 'pie' => 'Grabado']], 'barrido_laser' => true,
    ], ['revelado' => true, 'parallax' => true]))->assertSessionHasNoErrors();
    $this->actingAs($this->administrador)->post($ruta, seccionNueva('personalizacion', 'dividida', [
        'titulo' => 'Hecho para ti', 'texto' => null, 'pasos' => [['titulo' => 'Cuéntanos', 'texto' => 'Tu idea.']],
        'medio_id' => $imagen->id, 'cta_primario' => ['texto' => 'Catálogo', 'url' => '/catalogo'], 'cta_secundario' => null,
    ]))->assertSessionHasNoErrors();
    $this->actingAs($this->administrador)->post($ruta, seccionNueva('envios', 'lista', [
        'titulo' => 'Envíos', 'texto' => 'Elige cómo recibir tu pedido.', 'enlace' => null,
    ]))->assertSessionHasNoErrors();

    $galeria = SeccionContenido::query()->where('tipo', 'galeria')->sole();
    expect($galeria->datos['imagenes'])->toEqual([['medio_id' => $imagen->id, 'pie' => 'Grabado']])
        ->and($galeria->efectos)->toMatchArray(['parallax' => true])
        ->and(SeccionContenido::query()->where('tipo', 'personalizacion')->sole()->datos['pasos'])->toEqual([['titulo' => 'Cuéntanos', 'texto' => 'Tu idea.']]);
});

test('the new sections reject invalid data', function (array $entrada, string $error) {
    $pagina = PaginaContenido::factory()->create();

    $this->actingAs($this->administrador)
        ->post(route('admin.contenido.paginas.secciones.store', $pagina), $entrada)
        ->assertSessionHasErrors($error);
})->with([
    'gallery without images' => [seccionNueva('galeria', 'mosaico', ['imagenes' => []]), 'datos.imagenes'],
    'gallery with six images' => [fn () => seccionNueva('galeria', 'mosaico', ['imagenes' => array_map(fn () => ['medio_id' => ArchivoMedio::factory()->create()->id], range(1, 6))]), 'datos.imagenes'],
    'gallery with a missing file' => [seccionNueva('galeria', 'franja', ['imagenes' => [['medio_id' => 999999]]]), 'datos.imagenes.0.medio_id'],
    'gallery with an extra key' => [fn () => seccionNueva('galeria', 'franja', ['imagenes' => [['medio_id' => ArchivoMedio::factory()->create()->id, 'onclick' => 'x']]]), 'datos.imagenes.0.onclick'],
    'gallery html caption' => [fn () => seccionNueva('galeria', 'franja', ['imagenes' => [['medio_id' => ArchivoMedio::factory()->create()->id, 'pie' => '<b>x</b>']]]), 'datos.imagenes.0.pie'],
    'customization without steps' => [seccionNueva('personalizacion', 'pasos', ['titulo' => 'X', 'pasos' => []]), 'datos.pasos'],
    'customization step without text' => [seccionNueva('personalizacion', 'pasos', ['titulo' => 'X', 'pasos' => [['titulo' => 'Uno']]]), 'datos.pasos.0.texto'],
    'shipping with a fixed method list' => [seccionNueva('envios', 'lista', ['titulo' => 'X', 'metodos' => [['nombre' => 'Gratis']]]), 'datos.metodos'],
    'unknown variant' => [seccionNueva('envios', 'mosaico', ['titulo' => 'X']), 'variante'],
]);

test('gallery and customization serialize to the contract and drop missing or video files', function () {
    $imagen = ArchivoMedio::factory()->create(['credito' => 'Foto: Ana / Unsplash', 'licencia' => 'Unsplash License']);
    $video = ArchivoMedio::factory()->video()->create();

    $galeria = serializarUna('galeria', 'mosaico', ['titulo' => 'Taller', 'imagenes' => [['medio_id' => $imagen->id, 'pie' => 'Capas'], ['medio_id' => $video->id], ['medio_id' => 999999]], 'barrido_laser' => true])[0];
    $personalizacion = serializarUna('personalizacion', 'pasos', ['titulo' => 'Hecho para ti', 'pasos' => [['titulo' => 'Idea', 'texto' => 'Cuéntanos.']], 'medio_id' => $imagen->id])[0];

    expect($galeria['datos']['imagenes'])->toHaveCount(1)
        ->and($galeria['datos']['imagenes'][0]['pie'])->toBe('Capas')
        ->and($galeria['datos']['imagenes'][0]['medio']['credito'])->toBe('Foto: Ana / Unsplash · Unsplash License')
        ->and($galeria['datos']['barridoLaser'])->toBeTrue()
        ->and(array_keys($galeria['efectos']))->toBe(['revelado', 'parallax'])
        ->and($personalizacion['datos']['pasos'])->toBe([['titulo' => 'Idea', 'texto' => 'Cuéntanos.']])
        ->and($personalizacion['datos']['medio']['url'])->toBeString()
        ->and(serializarUna('galeria', 'mosaico', ['imagenes' => [['medio_id' => $video->id]]]))->toBe([]);
});

test('shipping lists only offered active methods with their configured cost and delivery time', function () {
    $recoger = MetodoEnvio::query()->forceCreate(['nombre' => 'Recoger en el taller', 'clave' => 'recoger', 'tipo' => TipoMetodoEnvio::RecogerEnTienda, 'activo' => true, 'orden' => 1]);
    $paqueteria = MetodoEnvio::query()->forceCreate(['nombre' => 'Paquetería', 'clave' => 'paq', 'tipo' => TipoMetodoEnvio::Paqueteria, 'activo' => true, 'orden' => 2]);
    $zona = ZonaEnvio::query()->forceCreate(['metodo_envio_id' => $paqueteria->id, 'nombre' => 'Nacional', 'cobertura_nacional' => true, 'prioridad' => 1, 'activo' => true]);
    TarifaEnvio::query()->forceCreate(['zona_envio_id' => $zona->id, 'costo_centavos' => 15000, 'dias_entrega_minimo' => 3, 'dias_entrega_maximo' => 5, 'activo' => true]);
    TarifaEnvio::query()->forceCreate(['zona_envio_id' => $zona->id, 'costo_centavos' => 9000, 'dias_entrega_minimo' => 2, 'dias_entrega_maximo' => 4, 'activo' => true]);
    TarifaEnvio::query()->forceCreate(['zona_envio_id' => $zona->id, 'costo_centavos' => 100, 'activo' => false]);
    MetodoEnvio::query()->forceCreate(['nombre' => 'Sin tarifas', 'clave' => 'sin', 'tipo' => TipoMetodoEnvio::Paqueteria, 'activo' => true, 'orden' => 3]);
    MetodoEnvio::query()->forceCreate(['nombre' => 'Inactivo', 'clave' => 'inactivo', 'tipo' => TipoMetodoEnvio::RecogerEnTienda, 'activo' => false, 'orden' => 4]);

    $metodos = serializarUna('envios', 'lista', ['titulo' => 'Envíos'])[0]['datos']['metodos'];

    expect($metodos)->toBe([
        ['id' => $recoger->id, 'nombre' => 'Recoger en el taller', 'descripcion' => null, 'tipo' => 'recoger_en_tienda', 'costoDesdeCentavos' => 0, 'tiempo' => null],
        ['id' => $paqueteria->id, 'nombre' => 'Paquetería', 'descripcion' => null, 'tipo' => 'paqueteria', 'costoDesdeCentavos' => 9000, 'tiempo' => '2 a 5 días hábiles'],
    ]);
});

test('sections that depend on live content are omitted when empty and links to unpublished pages are removed', function () {
    $contacto = PaginaContenido::query()->where('slug', 'contacto')->sole();
    $llamado = ['titulo' => 'Hola', 'cta_primario' => ['texto' => 'Cotizar', 'url' => '/paginas/contacto'], 'cta_secundario' => ['texto' => 'Catálogo', 'url' => '/catalogo']];

    expect(serializarUna('envios', 'lista', ['titulo' => 'Envíos']))->toBe([])
        ->and(serializarUna('productos', 'rejilla', ['titulo' => 'Destacados']))->toBe([])
        ->and(serializarUna('colecciones', 'rejilla', ['titulo' => 'Colecciones']))->toBe([])
        ->and(serializarUna('llamado', 'centrado', $llamado)[0]['datos']['ctaPrimario'])->toBeNull()
        ->and(serializarUna('llamado', 'centrado', $llamado)[0]['datos']['ctaSecundario'])->toBe(['texto' => 'Catálogo', 'url' => '/catalogo']);

    $contacto->forceFill(['estado' => EstadoPagina::Publicada, 'contenido_publicado' => []])->save();

    expect(serializarUna('llamado', 'centrado', $llamado)[0]['datos']['ctaPrimario'])->toBe(['texto' => 'Cotizar', 'url' => '/paginas/contacto']);
});

test('a file used in a gallery or customization section cannot be deleted', function () {
    $imagen = ArchivoMedio::factory()->create();
    $pagina = PaginaContenido::factory()->create(['titulo' => 'Portada']);
    SeccionContenido::factory()->for($pagina, 'pagina')->create(['tipo' => 'galeria', 'variante' => 'mosaico', 'datos' => ['imagenes' => [['medio_id' => $imagen->id, 'pie' => null]]]]);

    expect(app(GestionarMedios::class)->usos($imagen))->toBe(['Sección de «Portada» (borrador)']);
});

test('the footer is built from configuration and published pages only', function () {
    $datos = fn (): array => CompartirDatosTienda::pie(app(ServicioConfiguracion::class));

    $vacio = $datos();
    expect($vacio['descripcion'])->toBeNull()
        ->and($vacio['correo'])->toBeNull()
        ->and($vacio['leyenda'])->toBeNull()
        ->and(array_column($vacio['columnas'], 'titulo'))->toBe(['Tienda', 'Mi cuenta']);

    $this->actingAs($this->administrador)->put(route('admin.configuracion.update', 'pie_pagina'), [
        'descripcion' => 'Impresión 3D y grabado láser.', 'leyenda' => 'Precios en MXN.',
    ])->assertSessionHasNoErrors();
    app(ServicioConfiguracion::class)->guardar('empresa', ['correo_contacto' => 'hola@ejemplo.test'], $this->administrador);

    $servicio = PaginaContenido::query()->where('slug', 'impresion-3d')->sole();
    $servicio->forceFill(['estado' => EstadoPagina::Publicada, 'contenido_publicado' => []])->save();
    PaginaContenido::query()->where('slug', 'aviso-de-privacidad')->sole()->forceFill(['estado' => EstadoPagina::Publicada, 'contenido_publicado' => [], 'huella_publicada' => str_repeat('a', 64)])->save();

    $pie = $datos();
    $columnas = collect($pie['columnas'])->keyBy('titulo');

    expect($pie['descripcion'])->toBe('Impresión 3D y grabado láser.')
        ->and($pie['leyenda'])->toBe('Precios en MXN.')
        ->and($pie['correo'])->toBe('hola@ejemplo.test')
        ->and($columnas->keys()->all())->toBe(['Tienda', 'Servicios', 'Mi cuenta'])
        ->and($columnas['Servicios']['enlaces'])->toBe([['texto' => 'Impresión 3D', 'url' => route('tienda.servicios.show', 'impresion-3d')]]);

    $this->get(route('home'))->assertInertia(fn ($pagina) => $pagina->where('tienda.pie.descripcion', 'Impresión 3D y grabado láser.'));
});

test('the footer configuration screen requires content permissions', function () {
    $sinPermiso = User::factory()->conRol('ventas')->create();

    $this->actingAs($sinPermiso)->get(route('admin.configuracion.edit', 'pie_pagina'))->assertForbidden();
    $this->actingAs($sinPermiso)->put(route('admin.configuracion.update', 'pie_pagina'), ['descripcion' => 'x'])->assertForbidden();
    $this->actingAs($this->administrador)->put(route('admin.configuracion.update', 'pie_pagina'), ['descripcion' => '<script>x</script>'])->assertSessionHasErrors('descripcion');
});
