<?php

use App\Actions\Compras\GestionarOrdenesCompra;
use App\Actions\Compras\RegistrarRecepcionCompra;
use App\Models\Almacen;
use App\Models\Material;
use App\Models\Proveedor;
use App\Models\Rol;
use App\Models\User;
use App\Support\Permisos\CatalogoPermisos;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;

if (! function_exists('personalComprasCon')) {
    /**
     * Usuario interno con exactamente los permisos indicados (además del acceso al ERP).
     *
     * @param  list<string>  $permisos
     */
    function personalComprasCon(array $permisos): User
    {
        $nombre = 'prueba_'.Str::lower(Str::random(8));
        Rol::query()->create(['name' => $nombre, 'guard_name' => 'web', 'etiqueta' => $nombre])
            ->syncPermissions([CatalogoPermisos::ACCESO_ERP, ...$permisos]);

        return User::factory()->conRol($nombre)->create();
    }
}

beforeEach(function () {
    $this->gestor = personalComprasCon(['compras.proveedores.consultar', 'compras.proveedores.gestionar']);
});

test('the supplier RFC is normalized to uppercase and validated', function (string $rfc, bool $valido) {
    $respuesta = $this->actingAs($this->gestor)
        ->post(route('admin.compras.proveedores.store'), ['nombre_comercial' => 'Plásticos del Centro', 'rfc' => $rfc]);

    if ($valido) {
        $respuesta->assertSessionHasNoErrors();
        expect(Proveedor::query()->sole()->rfc)->toBe(mb_strtoupper(str_replace([' ', '-'], '', $rfc)));
    } else {
        $respuesta->assertSessionHasErrors('rfc');
        expect(Proveedor::query()->count())->toBe(0);
    }
})->with([
    'persona moral en minúsculas' => ['pce010203ab1', true],
    'persona física con guiones' => ['GOMA-850101-XY9', true],
    'mes inválido' => ['PCE011303AB1', false],
    'demasiado corto' => ['PCE0102', false],
    'homoclave con símbolo' => ['PCE010203AB$', false],
]);

test('read-only users cannot create suppliers', function () {
    $this->actingAs(personalComprasCon(['compras.proveedores.consultar']))
        ->post(route('admin.compras.proveedores.store'), ['nombre_comercial' => 'X'])
        ->assertForbidden();
});

test('a supplier has a single principal contact', function () {
    $proveedor = Proveedor::factory()->create();

    $this->actingAs($this->gestor)->post(route('admin.compras.proveedores.contactos.store', $proveedor), ['nombre' => 'Ana', 'es_principal' => true]);
    $this->actingAs($this->gestor)->post(route('admin.compras.proveedores.contactos.store', $proveedor), ['nombre' => 'Luis', 'es_principal' => true]);

    expect($proveedor->contactos()->where('es_principal', true)->pluck('nombre')->all())->toBe(['Luis']);
});

test('contacts of another supplier cannot be edited through a different supplier', function () {
    $proveedor = Proveedor::factory()->create();
    $contacto = Proveedor::factory()->create()->contactos()->create(['nombre' => 'Ajeno']);

    $this->actingAs($this->gestor)
        ->put(route('admin.compras.proveedores.contactos.update', ['proveedor' => $proveedor, 'contacto' => $contacto]), ['nombre' => 'Cambiado'])
        ->assertNotFound();
});

test('supplied articles store the reference cost in centavos and keep one preferred supplier per article', function () {
    $material = Material::factory()->create();
    [$primero, $segundo] = Proveedor::factory()->count(2)->create();

    foreach ([$primero, $segundo] as $proveedor) {
        $this->actingAs($this->gestor)
            ->post(route('admin.compras.proveedores.articulos.store', $proveedor), [
                'articulo_inventario_id' => $material->articulo_inventario_id,
                'costo_referencia' => '0.42',
                'es_preferido' => true,
            ])
            ->assertSessionHasNoErrors();
    }

    $filas = DB::table('articulo_proveedor')->where('articulo_inventario_id', $material->articulo_inventario_id)->get()->keyBy('proveedor_id');

    expect((bool) $filas[$primero->id]->es_preferido)->toBeFalse()
        ->and((bool) $filas[$segundo->id]->es_preferido)->toBeTrue()
        ->and(number_format((float) $filas[$segundo->id]->costo_referencia, 6, '.', ''))->toBe('42.000000');
});

test('the supplier detail shows the real purchase cost history', function () {
    $proveedor = Proveedor::factory()->create();
    $material = Material::factory()->create();
    $almacen = Almacen::factory()->create();
    $actor = User::factory()->conRol('administrador')->create();
    $orden = app(GestionarOrdenesCompra::class)->crear([
        'proveedor_id' => $proveedor->id,
        'almacen_id' => $almacen->id,
        'fecha_emision' => '2026-12-02',
        'lineas' => [['articulo_inventario_id' => $material->articulo_inventario_id, 'cantidad' => '100', 'costo_unitario' => '40']],
    ], $actor);
    app(GestionarOrdenesCompra::class)->enviar($orden);
    app(RegistrarRecepcionCompra::class)->ejecutar($orden, [[
        'linea_orden_compra_id' => $orden->lineas()->sole()->id, 'cantidad' => '100', 'costo_unitario' => '41.5',
    ]], $almacen, '2026-12-03', $actor);

    $this->actingAs($this->gestor)
        ->get(route('admin.compras.proveedores.show', $proveedor))
        ->assertInertia(fn (Assert $pagina) => $pagina
            ->where('historial', null)
            ->where('verPrecios', false));

    $this->actingAs(personalComprasCon(['compras.proveedores.consultar', 'compras.precios.consultar']))
        ->get(route('admin.compras.proveedores.show', $proveedor))
        ->assertInertia(fn (Assert $pagina) => $pagina
            ->component('admin/compras/proveedores/Detalle')
            ->has('historial.data', 1)
            ->where('historial.data.0.orden_folio', $orden->folio)
            ->where('historial.data.0.fecha', '03/12/2026')
            ->where('historial.data.0.costo_unitario', '41.500000'));
});
