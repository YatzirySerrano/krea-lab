<?php

use App\Enums\TipoArticuloInventario;
use App\Models\Almacen;
use App\Models\Atributo;
use App\Models\Producto;
use App\Models\User;
use App\Models\ValorAtributo;
use App\Models\VarianteProducto;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    $this->administrador = User::factory()->conRol('administrador')->create();
    $this->producto = Producto::factory()->create(['slug' => 'playera']);
    $this->base = VarianteProducto::factory()->for($this->producto)->create(['sku' => 'PLAYERA', 'precio_centavos' => 25000]);

    $this->talla = Atributo::factory()->create(['nombre' => 'Talla']);
    $this->chica = ValorAtributo::query()->create(['atributo_id' => $this->talla->id, 'valor' => 'Chica', 'slug' => 'ch']);
    $this->grande = ValorAtributo::query()->create(['atributo_id' => $this->talla->id, 'valor' => 'Grande', 'slug' => 'g']);
    $this->color = Atributo::factory()->create(['nombre' => 'Color', 'tipo' => 'color']);
    $this->negro = ValorAtributo::query()->create(['atributo_id' => $this->color->id, 'valor' => 'Negro', 'slug' => 'negro', 'color_hex' => '#000000']);
    $this->producto->atributos()->attach([$this->talla->id => ['orden' => 0], $this->color->id => ['orden' => 1]]);
});

test('generating combinations fills the base variant and skips existing combinations', function () {
    $valores = [$this->chica->id, $this->grande->id, $this->negro->id];

    $this->actingAs($this->administrador)
        ->post(route('admin.catalogo.productos.variantes.generar', $this->producto), ['valores' => $valores])
        ->assertSessionHasNoErrors();

    $this->actingAs($this->administrador)
        ->post(route('admin.catalogo.productos.variantes.generar', $this->producto), ['valores' => $valores])
        ->assertSessionHasNoErrors();

    $variantes = $this->producto->variantes()->with('valoresAtributo')->orderBy('id')->get();

    expect($variantes)->toHaveCount(2)
        ->and($variantes[0]->id)->toBe($this->base->id)
        ->and($variantes[0]->valoresAtributo->modelKeys())->toEqualCanonicalizing([$this->chica->id, $this->negro->id])
        ->and($variantes[1]->sku)->toBe('PLAYERA-G-NEGRO')
        ->and($variantes[1]->nombre)->toBe('Grande / Negro')
        ->and($variantes[1]->precio_centavos)->toBe(25000);
});

test('values outside the product attributes are ignored by the generator and rejected on manual variants', function () {
    $otro = Atributo::factory()->create();
    $ajeno = ValorAtributo::query()->create(['atributo_id' => $otro->id, 'valor' => 'X', 'slug' => 'x']);

    $this->actingAs($this->administrador)
        ->post(route('admin.catalogo.productos.variantes.generar', $this->producto), ['valores' => [$ajeno->id]])
        ->assertSessionHasErrors('valores');

    $this->actingAs($this->administrador)
        ->post(route('admin.catalogo.productos.variantes.store', $this->producto), ['valores' => [$this->chica->id, $this->grande->id]])
        ->assertSessionHasErrors('valores');

    $this->base->valoresAtributo()->sync([$this->chica->id]);

    $this->actingAs($this->administrador)
        ->post(route('admin.catalogo.productos.variantes.store', $this->producto), ['valores' => [$this->chica->id]])
        ->assertSessionHasErrors('valores');
});

test('manual variants require a unique sku', function () {
    $this->actingAs($this->administrador)
        ->post(route('admin.catalogo.productos.variantes.store', $this->producto), ['sku' => 'playera'])
        ->assertSessionHasErrors('sku');

    $this->actingAs($this->administrador)
        ->post(route('admin.catalogo.productos.variantes.store', $this->producto), ['sku' => 'PLAYERA-XL', 'precio' => '300', 'peso_gramos' => '180.5'])
        ->assertSessionHasNoErrors();

    $nueva = VarianteProducto::query()->where('sku', 'PLAYERA-XL')->sole();

    expect($nueva->precio_centavos)->toBe(30000)->and($nueva->es_predeterminada)->toBeFalse()->and($nueva->peso_gramos)->toBe('180.50');
});

test('stock control creates a piece inventory item and cannot be removed once it has stock history', function () {
    $this->actingAs($this->administrador)
        ->put(route('admin.catalogo.productos.variantes.update', [$this->producto, $this->base]), ['controla_inventario' => true])
        ->assertSessionHasNoErrors();

    $articulo = $this->base->refresh()->articulo;

    expect($articulo)->not->toBeNull()
        ->and($articulo->tipo)->toBe(TipoArticuloInventario::VarianteProducto)
        ->and($articulo->unidadMedida->clave)->toBe('pza');

    $almacen = Almacen::factory()->create();
    DB::table('existencias')->insert(['almacen_id' => $almacen->id, 'articulo_inventario_id' => $articulo->id, 'cantidad' => 3, 'created_at' => now(), 'updated_at' => now()]);

    $this->actingAs($this->administrador)
        ->put(route('admin.catalogo.productos.variantes.update', [$this->producto, $this->base]), ['controla_inventario' => false])
        ->assertSessionHasErrors('controla_inventario');

    expect($this->base->refresh()->articulo_inventario_id)->toBe($articulo->id);
});

test('stock control without history can be turned off', function () {
    $this->actingAs($this->administrador)
        ->put(route('admin.catalogo.productos.variantes.update', [$this->producto, $this->base]), ['controla_inventario' => true]);
    $articuloId = $this->base->refresh()->articulo_inventario_id;

    $this->actingAs($this->administrador)
        ->put(route('admin.catalogo.productos.variantes.update', [$this->producto, $this->base]), ['controla_inventario' => false])
        ->assertSessionHasNoErrors();

    expect($this->base->refresh()->articulo_inventario_id)->toBeNull()
        ->and(DB::table('articulos_inventario')->where('id', $articuloId)->exists())->toBeFalse();
});

test('the default variant cannot be deactivated', function () {
    $this->actingAs($this->administrador)
        ->put(route('admin.catalogo.productos.variantes.update', [$this->producto, $this->base]), ['activo' => false])
        ->assertSessionHasErrors('activo');

    expect($this->base->refresh()->activo)->toBeTrue();
});

test('an attribute used by the product variants cannot be removed from the product', function () {
    $this->base->valoresAtributo()->sync([$this->chica->id]);

    $this->actingAs($this->administrador)
        ->put(route('admin.catalogo.productos.atributos', $this->producto), ['atributos' => [$this->color->id]])
        ->assertSessionHasErrors('atributos');

    $this->actingAs($this->administrador)
        ->put(route('admin.catalogo.productos.atributos', $this->producto), ['atributos' => [$this->talla->id]])
        ->assertSessionHasNoErrors();

    expect($this->producto->atributos()->pluck('atributos.id')->all())->toBe([$this->talla->id]);
});
