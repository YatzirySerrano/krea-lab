<?php

use App\Actions\Catalogo\GestionarComponentesPaquete;
use App\Enums\TipoMovimientoInventario;
use App\Enums\TipoProducto;
use App\Models\Almacen;
use App\Models\Producto;
use App\Models\User;
use App\Models\VarianteProducto;
use App\Services\Inventario\ServicioInventario;

beforeEach(function () {
    $this->administrador = User::factory()->conRol('administrador')->create();
    $this->almacen = Almacen::factory()->create();
    $this->paquete = Producto::factory()->create(['tipo' => TipoProducto::Paquete]);
    VarianteProducto::factory()->for($this->paquete)->create(['sku' => 'KIT']);

    $this->taza = VarianteProducto::factory()->create(['sku' => 'TAZA']);
    $this->playera = VarianteProducto::factory()->create(['sku' => 'PLAYERA']);

    $this->actingAs($this->administrador);

    foreach ([$this->taza, $this->playera] as $variante) {
        $this->put(route('admin.catalogo.productos.variantes.update', [$variante->producto_id, $variante]), [
            'sku' => $variante->sku,
            'precio_centavos' => $variante->precio_centavos,
            'activo' => true,
            'controla_inventario' => true,
        ])->assertSessionHasNoErrors();
    }

    $inventario = app(ServicioInventario::class);
    $inventario->registrar($this->taza->fresh()->articulo, $this->almacen, TipoMovimientoInventario::InventarioInicial, '7', '50');
    $inventario->registrar($this->playera->fresh()->articulo, $this->almacen, TipoMovimientoInventario::InventarioInicial, '10', '80');
});

test('package availability is the minimum of what each component allows', function () {
    $this->put(route('admin.catalogo.productos.componentes', $this->paquete), ['componentes' => [
        ['variante_producto_id' => $this->taza->id, 'cantidad' => '2'],
        ['variante_producto_id' => $this->playera->id, 'cantidad' => '1'],
    ]])->assertSessionHasNoErrors();

    $disponibilidad = app(GestionarComponentesPaquete::class)->disponibilidad($this->paquete);

    expect($disponibilidad['disponible'])->toBe('3')
        ->and($disponibilidad['componentes'])->toHaveCount(2)
        ->and($this->paquete->componentesPaquete()->count())->toBe(2);

    $this->taza->update(['activo' => false]);

    expect(app(GestionarComponentesPaquete::class)->disponibilidad($this->paquete)['disponible'])->toBe('0');
});

test('a package cannot contain packages, its own variants or inactive variants', function () {
    $otroPaquete = Producto::factory()->create(['tipo' => TipoProducto::Paquete]);
    $varianteDePaquete = VarianteProducto::factory()->for($otroPaquete)->create();
    $propia = $this->paquete->variantes()->firstOrFail();
    $inactiva = VarianteProducto::factory()->create(['activo' => false]);

    foreach ([$varianteDePaquete, $propia, $inactiva] as $variante) {
        $this->put(route('admin.catalogo.productos.componentes', $this->paquete), ['componentes' => [
            ['variante_producto_id' => $variante->id, 'cantidad' => '1'],
        ]])->assertSessionHasErrors('componentes.0.variante_producto_id');
    }

    expect($this->paquete->componentesPaquete()->count())->toBe(0);
});

test('a package has no stock of its own', function () {
    $propia = $this->paquete->variantes()->firstOrFail();

    $this->put(route('admin.catalogo.productos.variantes.update', [$this->paquete, $propia]), [
        'sku' => $propia->sku,
        'precio_centavos' => $propia->precio_centavos,
        'activo' => true,
        'controla_inventario' => true,
    ])->assertSessionHasErrors('controla_inventario');

    expect($propia->fresh()->articulo_inventario_id)->toBeNull();

    $conInventario = $this->taza->producto;

    $this->put(route('admin.catalogo.productos.update', $conInventario), [
        'nombre' => $conInventario->nombre,
        'slug' => $conInventario->slug,
        'tipo' => TipoProducto::Paquete->value,
    ])->assertSessionHasErrors('tipo');
});
