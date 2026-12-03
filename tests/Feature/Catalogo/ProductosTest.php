<?php

use App\Enums\EstadoProducto;
use App\Models\Coleccion;
use App\Models\HistorialPrecioVariante;
use App\Models\OpcionPersonalizacion;
use App\Models\Producto;
use App\Models\RegistroAuditoria;
use App\Models\User;
use App\Models\VarianteProducto;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->usuarioCon = fn (array $permisos): User => User::factory()->conRol('ventas')->create()->givePermissionTo($permisos);
    $this->administrador = User::factory()->conRol('administrador')->create();
});

test('each product action requires its own permission', function () {
    $producto = Producto::factory()->create();
    VarianteProducto::factory()->for($producto)->create();
    $sinPermisos = User::factory()->conRol('ventas')->create();
    $consulta = ($this->usuarioCon)(['catalogo.productos.consultar']);

    $this->actingAs($sinPermisos)->get(route('admin.catalogo.productos.index'))->assertForbidden();
    $this->actingAs($consulta)->get(route('admin.catalogo.productos.index'))->assertOk();
    $this->actingAs($consulta)->get(route('admin.catalogo.productos.edit', $producto))->assertOk();
    $this->actingAs($consulta)->get(route('admin.catalogo.productos.create'))->assertForbidden();
    $this->actingAs($consulta)->post(route('admin.catalogo.productos.store'), ['nombre' => 'X', 'tipo' => 'terminado'])->assertForbidden();
    $this->actingAs($consulta)->put(route('admin.catalogo.productos.update', $producto), ['nombre' => 'X', 'slug' => 'x', 'tipo' => 'terminado'])->assertForbidden();
    $this->actingAs($consulta)->post(route('admin.catalogo.productos.publicar', $producto))->assertForbidden();
    $this->actingAs($consulta)->post(route('admin.catalogo.productos.duplicar', $producto))->assertForbidden();
    $this->actingAs($consulta)->post(route('admin.catalogo.productos.variantes.store', $producto), [])->assertForbidden();
});

test('creating a product creates a draft with a default variant and unique slug', function () {
    Producto::factory()->create(['nombre' => 'Taza', 'slug' => 'taza']);

    $this->actingAs($this->administrador)
        ->post(route('admin.catalogo.productos.store'), [
            'nombre' => 'Taza',
            'tipo' => 'personalizable',
            'precio' => '199.90',
            'costo_estimado' => '45.5',
        ])
        ->assertSessionHasNoErrors();

    $producto = Producto::query()->where('slug', 'taza-2')->sole();
    $variante = $producto->variantes()->sole();

    expect($producto->estado)->toBe(EstadoProducto::Borrador)
        ->and($variante->es_predeterminada)->toBeTrue()
        ->and($variante->precio_centavos)->toBe(19990)
        ->and($variante->costo_estimado_centavos)->toBe(4550)
        ->and($variante->sku)->toBe('TAZA-2');
});

test('prices can only be set with the price permission', function () {
    $editor = ($this->usuarioCon)(['catalogo.productos.consultar', 'catalogo.productos.crear', 'catalogo.productos.editar']);
    $variante = VarianteProducto::factory()->create(['precio_centavos' => 10000]);

    $this->actingAs($editor)
        ->post(route('admin.catalogo.productos.store'), ['nombre' => 'Llavero', 'tipo' => 'terminado', 'precio' => '50.00'])
        ->assertSessionHasErrors('precio');

    $this->actingAs($editor)
        ->put(route('admin.catalogo.productos.variantes.update', [$variante->producto_id, $variante]), ['precio' => '1.00'])
        ->assertSessionHasErrors('precio');

    $this->actingAs($editor)
        ->put(route('admin.catalogo.productos.variantes.update', [$variante->producto_id, $variante]), ['nombre' => 'Chico'])
        ->assertSessionHasNoErrors();

    expect($variante->refresh()->precio_centavos)->toBe(10000)->and($variante->nombre)->toBe('Chico');

    $precios = ($this->usuarioCon)(['catalogo.productos.editar', 'catalogo.productos.editar_precios']);

    $this->actingAs($precios)
        ->put(route('admin.catalogo.productos.variantes.update', [$variante->producto_id, $variante]), ['precio' => '125.50'])
        ->assertSessionHasNoErrors();

    expect($variante->refresh()->precio_centavos)->toBe(12550)
        ->and(HistorialPrecioVariante::query()->where('variante_producto_id', $variante->id)->where('precio_nuevo_centavos', 12550)->exists())->toBeTrue();
});

test('estimated costs are hidden and not editable without the cost permission', function () {
    $variante = VarianteProducto::factory()->create(['costo_estimado_centavos' => 3300]);
    $variante->update(['costo_estimado_centavos' => 3500]);
    $editor = ($this->usuarioCon)(['catalogo.productos.consultar', 'catalogo.productos.editar']);

    $this->actingAs($editor)
        ->get(route('admin.catalogo.productos.edit', $variante->producto_id))
        ->assertOk()
        ->assertInertia(fn (Assert $pagina) => $pagina
            ->missing('variantes.0.costo_estimado')
            ->missing('historialPrecios.0.costo_nuevo_centavos')
            ->where('permisos.costos', false));

    $this->actingAs($editor)
        ->put(route('admin.catalogo.productos.variantes.update', [$variante->producto_id, $variante]), ['costo_estimado' => '1.00'])
        ->assertSessionHasErrors('costo_estimado');

    $this->actingAs($this->administrador)
        ->get(route('admin.catalogo.productos.edit', $variante->producto_id))
        ->assertInertia(fn (Assert $pagina) => $pagina
            ->where('variantes.0.costo_estimado', '35.00')
            ->where('historialPrecios.0.costo_nuevo_centavos', 3500));
});

test('a product cannot be published without an active variant with price', function () {
    $producto = Producto::factory()->create();
    $variante = VarianteProducto::factory()->for($producto)->create(['precio_centavos' => 0]);

    $this->actingAs($this->administrador)
        ->post(route('admin.catalogo.productos.publicar', $producto))
        ->assertSessionHasErrors('estado');

    expect($producto->refresh()->estado)->toBe(EstadoProducto::Borrador);

    $variante->update(['precio_centavos' => 15000]);

    $this->actingAs($this->administrador)
        ->post(route('admin.catalogo.productos.publicar', $producto))
        ->assertSessionHasNoErrors();

    expect($producto->refresh()->estado)->toBe(EstadoProducto::Publicado)
        ->and($producto->publicado_en)->not->toBeNull()
        ->and(RegistroAuditoria::query()->where('accion', 'publicar')->where('entidad_id', (string) $producto->id)->exists())->toBeTrue();

    $this->actingAs($this->administrador)->post(route('admin.catalogo.productos.despublicar', $producto))->assertSessionHasNoErrors();
    expect($producto->refresh()->estado)->toBe(EstadoProducto::Borrador);

    $this->actingAs($this->administrador)->post(route('admin.catalogo.productos.archivar', $producto))->assertSessionHasNoErrors();
    expect($producto->refresh()->estado)->toBe(EstadoProducto::Archivado)
        ->and(RegistroAuditoria::query()->where('accion', 'archivar')->exists())->toBeTrue();
});

test('duplicating copies variants with new skus, personalization and collections as a draft', function () {
    $producto = Producto::factory()->publicado()->create(['nombre' => 'Lámpara', 'slug' => 'lampara']);
    VarianteProducto::factory()->for($producto)->conInventario()->create(['sku' => 'LAMP-1', 'precio_centavos' => 90000]);
    $opcion = OpcionPersonalizacion::query()->create(['producto_id' => $producto->id, 'etiqueta' => 'Grabado', 'tipo' => 'texto']);
    $opcion->valores()->create(['valor' => 'Uno']);
    $coleccion = Coleccion::factory()->create();
    $producto->colecciones()->attach($coleccion, ['orden' => 3]);

    $this->actingAs($this->administrador)
        ->post(route('admin.catalogo.productos.duplicar', $producto))
        ->assertSessionHasNoErrors();

    $copia = Producto::query()->whereKeyNot($producto->id)->sole();
    $varianteCopia = $copia->variantes()->sole();

    expect($copia->estado)->toBe(EstadoProducto::Borrador)
        ->and($copia->publicado_en)->toBeNull()
        ->and($copia->slug)->toBe('copia-de-lampara')
        ->and($varianteCopia->sku)->toBe('LAMP-1-2')
        ->and($varianteCopia->precio_centavos)->toBe(90000)
        ->and($varianteCopia->articulo_inventario_id)->not->toBeNull()
        ->and($varianteCopia->articulo_inventario_id)->not->toBe($producto->variantes()->sole()->articulo_inventario_id)
        ->and($copia->opcionesPersonalizacion()->sole()->valores()->count())->toBe(1)
        ->and($copia->colecciones()->sole()->id)->toBe($coleccion->id)
        ->and(RegistroAuditoria::query()->where('accion', 'duplicar')->where('entidad_id', (string) $copia->id)->exists())->toBeTrue();
});

test('descriptions reject html and slugs must be unique', function () {
    $producto = Producto::factory()->create();
    Producto::factory()->create(['slug' => 'ocupado']);

    $this->actingAs($this->administrador)
        ->put(route('admin.catalogo.productos.update', $producto), [
            'nombre' => 'Producto',
            'slug' => 'ocupado',
            'tipo' => 'terminado',
            'descripcion' => 'Hola <script>alert(1)</script>',
        ])
        ->assertSessionHasErrors(['slug', 'descripcion']);

    $this->actingAs($this->administrador)
        ->put(route('admin.catalogo.productos.update', $producto), [
            'nombre' => 'Producto',
            'slug' => 'producto-nuevo',
            'tipo' => 'terminado',
            'descripcion' => "Línea 1\nLínea 2 con 3 < 5",
        ])
        ->assertSessionHasNoErrors();

    expect($producto->refresh()->slug)->toBe('producto-nuevo')->and($producto->descripcion)->toBe("Línea 1\nLínea 2 con 3 < 5");
});

test('the index filters by state and search', function () {
    Producto::factory()->create(['nombre' => 'Maceta azul']);
    Producto::factory()->publicado()->create(['nombre' => 'Maceta roja']);

    $this->actingAs($this->administrador)
        ->get(route('admin.catalogo.productos.index', ['buscar' => 'maceta', 'estado' => 'publicado']))
        ->assertInertia(fn (Assert $pagina) => $pagina
            ->component('admin/catalogo/productos/Index')
            ->has('productos.data', 1)
            ->where('productos.data.0.nombre', 'Maceta roja'));
});
