<?php

use App\Enums\TipoArticuloInventario;
use App\Enums\TipoMovimientoInventario;
use App\Models\Almacen;
use App\Models\Material;
use App\Models\Rol;
use App\Models\UnidadMedida;
use App\Models\User;
use App\Services\Inventario\ServicioInventario;
use App\Support\Permisos\CatalogoPermisos;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;

if (! function_exists('personalInventarioCon')) {
    /**
     * @param  list<string>  $permisos
     */
    function personalInventarioCon(array $permisos): User
    {
        $nombre = 'prueba_'.Str::lower(Str::random(8));
        Rol::query()->create(['name' => $nombre, 'guard_name' => 'web', 'etiqueta' => $nombre])
            ->syncPermissions([CatalogoPermisos::ACCESO_ERP, ...$permisos]);

        return User::factory()->conRol($nombre)->create();
    }
}

beforeEach(function () {
    $this->gramo = UnidadMedida::query()->where('clave', 'g')->sole();
    $this->gestor = personalInventarioCon(['inventario.materiales.consultar', 'inventario.materiales.gestionar']);
});

test('creating a material also creates its inventory article', function () {
    $this->actingAs($this->gestor)
        ->post(route('admin.inventario.materiales.store'), [
            'nombre' => 'Filamento PLA negro',
            'sku' => ' pla-neg-1kg ',
            'unidad_medida_id' => $this->gramo->id,
            'stock_minimo' => '500',
            'stock_maximo' => '5000',
            'permite_negativo' => false,
        ])
        ->assertSessionHasNoErrors()
        ->assertRedirect();

    $material = Material::query()->where('sku', 'PLA-NEG-1KG')->sole();

    expect($material->articulo->tipo)->toBe(TipoArticuloInventario::Material)
        ->and($material->articulo->unidad_medida_id)->toBe($this->gramo->id)
        ->and($material->articulo->stock_minimo)->toBe('500.0000')
        ->and($material->articulo->costo_promedio)->toBe('0.000000');
});

test('material SKU must be unique and the maximum cannot be below the minimum', function () {
    Material::factory()->create(['sku' => 'MDF-3MM']);

    $this->actingAs($this->gestor)
        ->post(route('admin.inventario.materiales.store'), [
            'nombre' => 'MDF', 'sku' => 'mdf-3mm', 'unidad_medida_id' => $this->gramo->id,
            'stock_minimo' => '10', 'stock_maximo' => '5',
        ])
        ->assertSessionHasErrors(['sku', 'stock_maximo']);
});

test('the unit of a material with movements cannot change', function () {
    $material = Material::factory()->create();
    app(ServicioInventario::class)->registrar($material->articulo, Almacen::factory()->create(), TipoMovimientoInventario::AjustePositivo, '1', motivo: 'Conteo');
    $pieza = UnidadMedida::query()->where('clave', 'pza')->sole();

    $this->actingAs($this->gestor)
        ->put(route('admin.inventario.materiales.update', $material), [
            'nombre' => $material->nombre, 'sku' => $material->sku, 'unidad_medida_id' => $pieza->id,
        ])
        ->assertSessionHasErrors('unidad_medida_id');
});

test('read-only users cannot create materials', function () {
    $lector = personalInventarioCon(['inventario.materiales.consultar']);

    $this->actingAs($lector)->get(route('admin.inventario.materiales.create'))->assertForbidden();
    $this->actingAs($lector)
        ->post(route('admin.inventario.materiales.store'), ['nombre' => 'X', 'sku' => 'X', 'unidad_medida_id' => $this->gramo->id])
        ->assertForbidden();
});

test('costs and valuation are only sent with the costs permission', function () {
    $almacen = Almacen::factory()->create();
    $material = Material::factory()->create();
    app(ServicioInventario::class)->registrar($material->articulo, $almacen, TipoMovimientoInventario::InventarioInicial, '1000', '35', motivo: 'Inicial');

    $sinCostos = personalInventarioCon(['inventario.materiales.consultar', 'inventario.existencias.consultar', 'inventario.movimientos.ajustar']);
    $conCostos = personalInventarioCon(['inventario.materiales.consultar', 'inventario.existencias.consultar', 'inventario.costos.consultar']);

    $this->actingAs($sinCostos)->get(route('admin.inventario.materiales.show', $material))
        ->assertInertia(fn (Assert $pagina) => $pagina
            ->component('admin/inventario/materiales/Detalle')
            ->where('material.costo_promedio', null)
            ->where('material.valor_total_centavos', null)
            ->where('existencias.0.valor_centavos', null)
            ->where('kardex.data.0.costo_unitario', null)
            ->where('kardex.data.0.costo_total_centavos', null));

    $this->actingAs($sinCostos)->get(route('admin.inventario.existencias.index'))
        ->assertInertia(fn (Assert $pagina) => $pagina
            ->where('articulos.data.0.costo_promedio', null)
            ->where('articulos.data.0.valor_centavos', null)
            ->where('totales.valor_centavos', null));

    $this->actingAs($sinCostos)->get(route('admin.inventario.movimientos.index'))
        ->assertInertia(fn (Assert $pagina) => $pagina->where('movimientos.data.0.costo_unitario', null));

    $this->actingAs($sinCostos)->getJson(route('admin.inventario.articulos.buscar', ['buscar' => $material->sku]))
        ->assertOk()
        ->assertJsonPath('articulos.0.costo_promedio', null);

    $this->actingAs($conCostos)->get(route('admin.inventario.materiales.show', $material))
        ->assertInertia(fn (Assert $pagina) => $pagina
            ->where('material.costo_promedio', '35.000000')
            ->where('material.valor_total_centavos', 35000)
            ->where('kardex.data.0.costo_total_centavos', 35000));

    $this->actingAs($conCostos)->get(route('admin.inventario.existencias.index'))
        ->assertInertia(fn (Assert $pagina) => $pagina
            ->where('articulos.data.0.valor_centavos', 35000)
            ->where('totales.valor_centavos', 35000));
});

test('the kardex shows the newest movement first with the running balance', function () {
    $almacen = Almacen::factory()->create();
    $material = Material::factory()->create();
    $inventario = app(ServicioInventario::class);
    $inventario->registrar($material->articulo, $almacen, TipoMovimientoInventario::InventarioInicial, '100', '10', motivo: 'Inicial');
    $inventario->registrar($material->articulo, $almacen, TipoMovimientoInventario::Merma, '30', motivo: 'Merma');

    $this->actingAs(personalInventarioCon(['inventario.materiales.consultar', 'inventario.existencias.consultar']))
        ->get(route('admin.inventario.materiales.show', $material))
        ->assertInertia(fn (Assert $pagina) => $pagina
            ->where('material.existencia_total', '70.0000')
            ->where('kardex.data.0.tipo', TipoMovimientoInventario::Merma->value)
            ->where('kardex.data.0.saldo_total', '70.0000')
            ->where('kardex.data.1.saldo_total', '100.0000'));
});

test('every inventory screen renders with data for an administrator', function () {
    $administrador = User::factory()->conRol('administrador')->create();
    $almacen = Almacen::factory()->create(['es_predeterminado' => true]);
    $material = Material::factory()->create();
    app(ServicioInventario::class)->registrar($material->articulo, $almacen, TipoMovimientoInventario::InventarioInicial, '5', '12', motivo: 'Inicial');

    $pantallas = [
        route('admin.inventario.almacenes.index') => 'admin/inventario/almacenes/Index',
        route('admin.inventario.materiales.index', ['bajo_minimo' => 1, 'buscar' => 'Material']) => 'admin/inventario/materiales/Index',
        route('admin.inventario.materiales.create') => 'admin/inventario/materiales/Formulario',
        route('admin.inventario.materiales.edit', $material) => 'admin/inventario/materiales/Formulario',
        route('admin.inventario.materiales.show', [$material, 'almacen' => $almacen->id]) => 'admin/inventario/materiales/Detalle',
        route('admin.inventario.existencias.index', ['almacen' => $almacen->id, 'bajo_minimo' => 1]) => 'admin/inventario/existencias/Index',
        route('admin.inventario.movimientos.index', ['desde' => '2026-01-01', 'hasta' => '2030-12-31', 'articulo' => $material->articulo_inventario_id]) => 'admin/inventario/movimientos/Index',
        route('admin.inventario.ajustes.create', ['articulo' => $material->articulo_inventario_id]) => 'admin/inventario/movimientos/Ajuste',
        route('admin.inventario.transferencias.create') => 'admin/inventario/movimientos/Transferencia',
    ];

    foreach ($pantallas as $url => $componente) {
        $this->actingAs($administrador)->get($url)
            ->assertOk()
            ->assertInertia(fn (Assert $pagina) => $pagina->component($componente));
    }
});
