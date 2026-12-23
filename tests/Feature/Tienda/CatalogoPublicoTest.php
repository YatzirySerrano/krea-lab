<?php

use App\Enums\TipoArticuloInventario;
use App\Enums\TipoProducto;
use App\Models\Almacen;
use App\Models\ArticuloInventario;
use App\Models\Atributo;
use App\Models\CategoriaProducto;
use App\Models\Coleccion;
use App\Models\OpcionPersonalizacion;
use App\Models\Producto;
use App\Models\ValorAtributo;
use App\Models\VarianteProducto;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;

/**
 * Producto publicado con una variante; atributos opcionales de la variante.
 *
 * @param  array<string, mixed>  $producto
 * @param  array<string, mixed>  $variante
 */
function productoPublico(array $producto = [], array $variante = []): Producto
{
    $modelo = Producto::factory()->publicado()->create($producto);
    VarianteProducto::factory()->create(['producto_id' => $modelo->id, ...$variante]);

    return $modelo;
}

function existencias(VarianteProducto $variante, string $cantidad, string $reservada = '0'): void
{
    $articulo = ArticuloInventario::factory()->create(['tipo' => TipoArticuloInventario::VarianteProducto]);
    $variante->update(['articulo_inventario_id' => $articulo->id]);
    $almacen = Almacen::query()->where('es_predeterminado', true)->first() ?? Almacen::factory()->create(['es_predeterminado' => true]);

    DB::table('existencias')->insert([
        'almacen_id' => $almacen->id,
        'articulo_inventario_id' => $articulo->id,
        'cantidad' => $cantidad,
        'cantidad_reservada' => $reservada,
        'created_at' => now(),
        'updated_at' => now(),
    ]);
}

/**
 * Recorre recursivamente las props y devuelve las claves prohibidas encontradas.
 *
 * @return list<string>
 */
function clavesInternas(mixed $valor, string $ruta = ''): array
{
    if (! is_array($valor)) {
        return [];
    }

    $encontradas = [];

    foreach ($valor as $clave => $hijo) {
        $actual = $ruta === '' ? (string) $clave : "{$ruta}.{$clave}";

        if (is_string($clave) && preg_match('/costo|margen|existencia|cantidad|almacen|articulo_inventario|reservad/i', $clave) === 1) {
            $encontradas[] = $actual;
        }

        $encontradas = [...$encontradas, ...clavesInternas($hijo, $actual)];
    }

    return $encontradas;
}

test('the catalog lists only published products with quote-only and promotional prices', function () {
    productoPublico(['nombre' => 'Lámpara'], ['precio_centavos' => 50000, 'precio_comparacion_centavos' => 65000]);
    $cotizacion = productoPublico(['nombre' => 'Pieza a medida']);
    $cotizacion->variantes()->update(['activo' => false]);
    VarianteProducto::factory()->create(['producto_id' => $cotizacion->id, 'precio_centavos' => 0, 'es_predeterminada' => false]);
    VarianteProducto::factory()->create(['producto_id' => Producto::factory()->create(['nombre' => 'Borrador'])]);
    VarianteProducto::factory()->create(['producto_id' => Producto::factory()->create(['nombre' => 'Archivado', 'estado' => 'archivado'])]);

    $this->get(route('tienda.catalogo'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('tienda/catalogo/Index')
            ->has('productos.data', 2)
            ->where('productos.data', fn ($productos) => collect($productos)->pluck('nombre')->sort()->values()->all() === ['Lámpara', 'Pieza a medida'])
            ->where('productos.data', function ($productos) {
                $porNombre = collect($productos)->keyBy('nombre');

                return $porNombre['Lámpara']['precioCentavos'] === 50000
                    && $porNombre['Lámpara']['precioAnteriorCentavos'] === 65000
                    && $porNombre['Pieza a medida']['precioCentavos'] === null
                    && $porNombre['Pieza a medida']['sujetoACotizacion'] === true;
            }));
});

test('catalog filters by category tree, collection, attribute, price, customization and stock', function () {
    $raiz = CategoriaProducto::factory()->create(['slug' => 'decoracion']);
    $hija = CategoriaProducto::factory()->create(['slug' => 'lamparas', 'categoria_padre_id' => $raiz->id]);
    $oculta = CategoriaProducto::factory()->create(['slug' => 'oculta', 'visible' => false]);
    $coleccion = Coleccion::factory()->create(['slug' => 'navidad', 'visible' => true]);
    $color = Atributo::factory()->create(['slug' => 'color']);
    $rojo = ValorAtributo::query()->create(['atributo_id' => $color->id, 'valor' => 'Rojo', 'slug' => 'rojo']);

    $enHija = productoPublico(['nombre' => 'En subcategoría', 'categoria_producto_id' => $hija->id], ['precio_centavos' => 20000]);
    $enHija->variantes()->first()->valoresAtributo()->attach($rojo->id);
    $enHija->colecciones()->attach($coleccion->id, ['orden' => 0]);
    productoPublico(['nombre' => 'En oculta', 'categoria_producto_id' => $oculta->id], ['precio_centavos' => 90000]);
    $personalizable = productoPublico(['nombre' => 'Personalizable'], ['precio_centavos' => 70000]);
    OpcionPersonalizacion::query()->create(['producto_id' => $personalizable->id, 'etiqueta' => 'Nombre', 'tipo' => 'texto', 'orden' => 0, 'activo' => true]);
    existencias($personalizable->variantes()->first(), '3.0000', '1.0000');
    $agotado = productoPublico(['nombre' => 'Agotado'], ['precio_centavos' => 10000]);
    existencias($agotado->variantes()->first(), '2.0000', '2.0000');

    $nombres = fn (array $parametros, string $ruta = 'tienda.catalogo', array $argumentos = []) => collect(
        $this->get(route($ruta, [...$argumentos, ...$parametros]))->viewData('page')['props']['productos']['data']
    )->pluck('nombre')->sort()->values()->all();

    expect($nombres(['categoria' => 'decoracion']))->toBe(['En subcategoría'])
        ->and($nombres([], 'tienda.categorias.show', ['slug' => 'decoracion']))->toBe(['En subcategoría'])
        ->and($nombres(['categoria' => 'oculta']))->toBe([])
        ->and($nombres([], 'tienda.colecciones.show', ['slug' => 'navidad']))->toBe(['En subcategoría'])
        ->and($nombres(['atributos' => ['color' => ['rojo']]]))->toBe(['En subcategoría'])
        ->and($nombres(['precio_min' => 150, 'precio_max' => 750]))->toBe(['En subcategoría', 'Personalizable'])
        ->and($nombres(['personalizable' => 1]))->toBe(['Personalizable'])
        ->and($nombres(['disponibilidad' => 'en_existencia']))->toBe(['Personalizable'])
        ->and($nombres(['q' => 'subcat']))->toBe(['En subcategoría']);

    $this->get(route('tienda.categorias.show', 'oculta'))->assertNotFound();
    $this->get(route('tienda.catalogo', ['orden' => 'inventado']))->assertSessionHasErrors('orden');
});

test('catalog sorts by price with quote-only products last and paginates', function () {
    productoPublico(['nombre' => 'Caro'], ['precio_centavos' => 90000]);
    productoPublico(['nombre' => 'Barato'], ['precio_centavos' => 10000]);
    $cotizacion = productoPublico(['nombre' => 'Cotización'], ['precio_centavos' => 0]);

    $orden = fn (string $orden) => collect($this->get(route('tienda.catalogo', ['orden' => $orden]))->viewData('page')['props']['productos']['data'])->pluck('nombre')->all();

    expect($orden('precio_asc'))->toBe(['Barato', 'Caro', 'Cotización'])
        ->and($orden('precio_desc'))->toBe(['Caro', 'Barato', 'Cotización']);

    foreach (range(1, 25) as $i) {
        productoPublico(['nombre' => "Extra {$i}"]);
    }

    $this->get(route('tienda.catalogo', ['page' => 2]))
        ->assertInertia(fn (Assert $page) => $page->where('productos.current_page', 2)->where('productos.total', 28)->has('productos.data', 4));

    expect($cotizacion->exists)->toBeTrue();
});

test('product detail shows sale data only, resolves variants and hides drafts', function () {
    $color = Atributo::factory()->create(['slug' => 'color', 'nombre' => 'Color']);
    $rojo = ValorAtributo::query()->create(['atributo_id' => $color->id, 'valor' => 'Rojo', 'slug' => 'rojo']);
    $azul = ValorAtributo::query()->create(['atributo_id' => $color->id, 'valor' => 'Azul', 'slug' => 'azul']);
    $sinUso = ValorAtributo::query()->create(['atributo_id' => $color->id, 'valor' => 'Verde', 'slug' => 'verde']);

    $producto = Producto::factory()->publicado()->create(['nombre' => 'Maceta', 'slug' => 'maceta', 'tipo' => TipoProducto::Terminado, 'dias_fabricacion' => 3]);
    $producto->atributos()->attach($color->id, ['orden' => 0]);
    $varianteRoja = VarianteProducto::factory()->create(['producto_id' => $producto->id, 'sku' => 'MAC-R', 'precio_centavos' => 25000, 'costo_estimado_centavos' => 9100, 'largo_mm' => '100.00', 'ancho_mm' => '100.00', 'alto_mm' => '80.00']);
    $varianteRoja->valoresAtributo()->attach($rojo->id);
    $varianteAzul = VarianteProducto::factory()->create(['producto_id' => $producto->id, 'sku' => 'MAC-A', 'precio_centavos' => 27000, 'costo_estimado_centavos' => 9200, 'es_predeterminada' => false]);
    $varianteAzul->valoresAtributo()->attach($azul->id);
    $inactiva = VarianteProducto::factory()->create(['producto_id' => $producto->id, 'sku' => 'MAC-X', 'activo' => false, 'es_predeterminada' => false]);
    $inactiva->valoresAtributo()->attach($sinUso->id);
    existencias($varianteRoja, '5.0000');
    existencias($varianteAzul, '0.0000');
    OpcionPersonalizacion::query()->create(['producto_id' => $producto->id, 'etiqueta' => 'Grabado', 'tipo' => 'texto', 'costo_adicional_centavos' => 5000, 'orden' => 0, 'activo' => true]);

    $respuesta = $this->get(route('tienda.productos.show', 'maceta'));
    $respuesta->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('tienda/productos/Show')
        ->where('producto.sku', 'MAC-R')
        ->has('producto.variantes', 2)
        ->where('producto.variantes.0.disponibilidad', 'en_existencia')
        ->where('producto.variantes.1.disponibilidad', 'agotado')
        ->where('producto.atributos.0.valores', fn ($valores) => collect($valores)->pluck('slug')->sort()->values()->all() === ['azul', 'rojo'])
        ->where('producto.opcionesPersonalizacion.0.cargoAdicionalCentavos', 5000)
        ->where('cotizacionUrl', null));

    $props = $respuesta->viewData('page')['props'];
    expect(clavesInternas($props))->toBe([])
        ->and(json_encode($props))->not->toContain('9100')->not->toContain('9200')->not->toContain('MAC-X');

    $jsonLd = collect($props['seo']['datosEstructurados'])->map(fn (string $json) => json_decode($json, true))->firstWhere('@type', 'Product');
    expect($jsonLd['offers']['price'])->toBe('250.00')
        ->and($jsonLd['offers']['priceCurrency'])->toBe('MXN')
        ->and($jsonLd['offers']['availability'])->toBe('https://schema.org/InStock')
        ->and($jsonLd)->not->toHaveKeys(['aggregateRating', 'review']);

    Producto::factory()->create(['slug' => 'borrador']);
    $this->get(route('tienda.productos.show', 'borrador'))->assertNotFound();
});

test('catalog and section props never expose costs or stock quantities', function () {
    $producto = productoPublico(['destacado' => true], ['costo_estimado_centavos' => 7777]);
    existencias($producto->variantes()->first(), '12.0000');

    $props = $this->get(route('tienda.catalogo'))->viewData('page')['props'];

    expect(clavesInternas($props))->toBe([])
        ->and(json_encode($props))->not->toContain('7777')->not->toContain('12.0000');
});
