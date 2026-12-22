<?php

use App\Models\Atributo;
use App\Models\CategoriaProducto;
use App\Models\Coleccion;
use App\Models\Producto;
use App\Models\RegistroAuditoria;
use App\Models\User;
use App\Models\ValorAtributo;
use App\Models\VarianteProducto;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    $this->administrador = User::factory()->conRol('administrador')->create();
});

test('catalog maintenance screens require their own permission', function () {
    $soloProductos = User::factory()->conRol('ventas')->create()->givePermissionTo('catalogo.productos.editar');

    $this->actingAs($soloProductos)->get(route('admin.catalogo.categorias.index'))->assertForbidden();
    $this->actingAs($soloProductos)->post(route('admin.catalogo.categorias.store'), ['nombre' => 'X'])->assertForbidden();
    $this->actingAs($soloProductos)->get(route('admin.catalogo.colecciones.index'))->assertForbidden();
    $this->actingAs($soloProductos)->post(route('admin.catalogo.colecciones.store'), ['nombre' => 'X'])->assertForbidden();
    $this->actingAs($soloProductos)->get(route('admin.catalogo.atributos.index'))->assertForbidden();
    $this->actingAs($soloProductos)->post(route('admin.catalogo.atributos.store'), ['nombre' => 'X', 'tipo' => 'seleccion'])->assertForbidden();
});

test('category slugs are generated and kept unique, including deleted ones', function () {
    $eliminada = CategoriaProducto::factory()->create(['nombre' => 'Tazas', 'slug' => 'tazas']);
    $eliminada->delete();

    $this->actingAs($this->administrador)
        ->post(route('admin.catalogo.categorias.store'), ['nombre' => 'Tazas', 'visible' => true])
        ->assertSessionHasNoErrors();

    expect(CategoriaProducto::query()->sole()->slug)->toBe('tazas-2');

    $this->actingAs($this->administrador)
        ->post(route('admin.catalogo.categorias.store'), ['nombre' => 'Otra', 'slug' => 'tazas-2'])
        ->assertSessionHasErrors('slug');
});

test('a category cannot be moved under itself or one of its descendants', function () {
    $raiz = CategoriaProducto::factory()->create();
    $hija = CategoriaProducto::factory()->create(['categoria_padre_id' => $raiz->id]);
    $nieta = CategoriaProducto::factory()->create(['categoria_padre_id' => $hija->id]);

    foreach ([$raiz, $nieta] as $padre) {
        $this->actingAs($this->administrador)
            ->put(route('admin.catalogo.categorias.update', $raiz), ['nombre' => $raiz->nombre, 'categoria_padre_id' => $padre->id])
            ->assertSessionHasErrors('categoria_padre_id');
    }

    expect($raiz->refresh()->categoria_padre_id)->toBeNull();

    $this->actingAs($this->administrador)
        ->put(route('admin.catalogo.categorias.update', $nieta), ['nombre' => $nieta->nombre, 'categoria_padre_id' => $raiz->id])
        ->assertSessionHasNoErrors();

    expect($nieta->refresh()->categoria_padre_id)->toBe($raiz->id);
});

test('categories with subcategories or products cannot be deleted; empty ones are soft deleted', function () {
    $padre = CategoriaProducto::factory()->create();
    $hija = CategoriaProducto::factory()->create(['categoria_padre_id' => $padre->id]);
    Producto::factory()->create(['categoria_producto_id' => $hija->id]);
    $vacia = CategoriaProducto::factory()->create();

    $this->actingAs($this->administrador)->delete(route('admin.catalogo.categorias.destroy', $padre))->assertSessionHasErrors('categoria');
    $this->actingAs($this->administrador)->delete(route('admin.catalogo.categorias.destroy', $hija))->assertSessionHasErrors('categoria');
    $this->actingAs($this->administrador)->delete(route('admin.catalogo.categorias.destroy', $vacia))->assertSessionHasNoErrors();

    expect($vacia->refresh()->trashed())->toBeTrue()->and($padre->refresh()->trashed())->toBeFalse();
});

test('category images are validated and stored on the public disk, replacing the previous file', function () {
    Storage::fake('public');
    $categoria = CategoriaProducto::factory()->create();

    $this->actingAs($this->administrador)
        ->put(route('admin.catalogo.categorias.update', $categoria), ['nombre' => 'X', 'imagen' => UploadedFile::fake()->create('a.pdf', 10, 'application/pdf')])
        ->assertSessionHasErrors('imagen');

    $this->actingAs($this->administrador)
        ->put(route('admin.catalogo.categorias.update', $categoria), ['nombre' => 'X', 'imagen' => UploadedFile::fake()->image('a.jpg')])
        ->assertSessionHasNoErrors();

    $primera = $categoria->refresh()->imagen_ruta;
    expect($primera)->toStartWith('catalogo/categorias/');
    Storage::disk('public')->assertExists($primera);

    $this->actingAs($this->administrador)
        ->put(route('admin.catalogo.categorias.update', $categoria), ['nombre' => 'X', 'imagen' => UploadedFile::fake()->image('b.png')])
        ->assertSessionHasNoErrors();

    Storage::disk('public')->assertMissing($primera);
});

test('collections keep the order of their products', function () {
    $coleccion = Coleccion::factory()->create();
    [$a, $b] = Producto::factory()->count(2)->create();

    $this->actingAs($this->administrador)
        ->put(route('admin.catalogo.colecciones.productos', $coleccion), ['productos' => [$b->id, $a->id]])
        ->assertSessionHasNoErrors();

    expect($coleccion->productos()->orderBy('producto_coleccion.orden')->pluck('productos.id')->all())->toBe([$b->id, $a->id]);
});

test('color attribute values require a valid hex color', function () {
    $atributo = Atributo::factory()->create(['tipo' => 'color']);

    $this->actingAs($this->administrador)
        ->post(route('admin.catalogo.atributos.valores.store', $atributo), ['valor' => 'Rojo', 'color_hex' => 'red'])
        ->assertSessionHasErrors('color_hex');

    $this->actingAs($this->administrador)
        ->post(route('admin.catalogo.atributos.valores.store', $atributo), ['valor' => 'Rojo'])
        ->assertSessionHasErrors('color_hex');

    $this->actingAs($this->administrador)
        ->post(route('admin.catalogo.atributos.valores.store', $atributo), ['valor' => 'Rojo', 'color_hex' => '#ff0000'])
        ->assertSessionHasNoErrors();

    expect($atributo->valores()->sole())->color_hex->toBe('#FF0000')->slug->toBe('rojo');
});

test('a value used by a variant cannot be deleted', function () {
    $atributo = Atributo::factory()->create();
    $valor = ValorAtributo::query()->create(['atributo_id' => $atributo->id, 'valor' => 'Chica', 'slug' => 'chica']);
    VarianteProducto::factory()->create()->valoresAtributo()->attach($valor);

    $this->actingAs($this->administrador)
        ->delete(route('admin.catalogo.atributos.valores.destroy', [$atributo, $valor]))
        ->assertSessionHasErrors('valor');

    $this->actingAs($this->administrador)
        ->delete(route('admin.catalogo.atributos.destroy', $atributo))
        ->assertSessionHasErrors('atributo');

    expect(ValorAtributo::query()->whereKey($valor->id)->exists())->toBeTrue();
});

test('a deleted category can be restored only when its parent exists', function () {
    $gestor = User::factory()->conRol('administrador')->create();
    $padre = CategoriaProducto::factory()->create(['nombre' => 'Decoración']);
    $hija = CategoriaProducto::factory()->create(['nombre' => 'Lámparas', 'categoria_padre_id' => $padre->id]);
    $hija->delete();
    $padre->delete();

    $this->actingAs($gestor)
        ->get(route('admin.catalogo.categorias.index'))
        ->assertInertia(fn ($pagina) => $pagina->has('eliminadas', 2));

    $this->actingAs($gestor)
        ->post(route('admin.catalogo.categorias.restaurar', $hija->id))
        ->assertSessionHasErrors('categoria');
    expect($hija->fresh()->trashed())->toBeTrue();

    $this->actingAs($gestor)->post(route('admin.catalogo.categorias.restaurar', $padre->id))->assertSessionHasNoErrors();
    $this->actingAs($gestor)->post(route('admin.catalogo.categorias.restaurar', $hija->id))->assertSessionHasNoErrors();

    expect($padre->fresh()->trashed())->toBeFalse()
        ->and($hija->fresh()->trashed())->toBeFalse()
        ->and(RegistroAuditoria::query()->where('accion', 'restaurar')->count())->toBe(2);

    $this->actingAs(User::factory()->conRol('ventas')->create())
        ->post(route('admin.catalogo.categorias.restaurar', $padre->id))
        ->assertForbidden();
});
