<?php

use App\Enums\EstadoOrdenCompra;
use App\Models\Almacen;
use App\Models\Existencia;
use App\Models\Impuesto;
use App\Models\Material;
use App\Models\MovimientoInventario;
use App\Models\OrdenCompra;
use App\Models\Proveedor;
use App\Models\RecepcionCompra;
use App\Models\Rol;
use App\Models\User;
use App\Support\Permisos\CatalogoPermisos;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;

if (! function_exists('personalComprasCon')) {
    /**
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
    $this->comprador = personalComprasCon(['compras.ordenes.consultar', 'compras.ordenes.gestionar', 'compras.recepciones.registrar']);
    $this->proveedor = Proveedor::factory()->create();
    $this->almacen = Almacen::factory()->create();
    $this->material = Material::factory()->create();
    $this->impuesto = Impuesto::factory()->create(['tasa' => '0.160000']);
});

/**
 * @param  array<string, mixed>  $cambios
 * @return array<string, mixed>
 */
function datosOrdenCompra(object $contexto, array $cambios = []): array
{
    return [
        'proveedor_id' => $contexto->proveedor->id,
        'almacen_id' => $contexto->almacen->id,
        'fecha_emision' => '2026-12-02',
        'lineas' => [[
            'articulo_inventario_id' => $contexto->material->articulo_inventario_id,
            'cantidad' => '1000',
            'costo_unitario' => '0.355',
            'impuesto_id' => $contexto->impuesto->id,
        ]],
        ...$cambios,
    ];
}

function ordenEnviadaPorHttp(object $contexto): OrdenCompra
{
    $contexto->actingAs($contexto->comprador)->post(route('admin.compras.ordenes.store'), datosOrdenCompra($contexto));
    $orden = OrdenCompra::query()->latest('id')->firstOrFail();
    $contexto->actingAs($contexto->comprador)->post(route('admin.compras.ordenes.enviar', $orden));

    return $orden->refresh();
}

test('a purchase order goes from draft to sent with totals computed on the server from pesos', function () {
    $this->actingAs($this->comprador)
        ->post(route('admin.compras.ordenes.store'), datosOrdenCompra($this))
        ->assertSessionHasNoErrors();

    $orden = OrdenCompra::query()->sole();

    expect($orden->estado)->toBe(EstadoOrdenCompra::Borrador)
        ->and($orden->lineas()->sole()->costo_unitario)->toBe('35.500000')
        ->and($orden->subtotal_centavos)->toBe(35500)
        ->and($orden->impuestos_centavos)->toBe(5680)
        ->and($orden->total_centavos)->toBe(41180)
        ->and(MovimientoInventario::query()->count())->toBe(0);

    $this->actingAs($this->comprador)
        ->put(route('admin.compras.ordenes.update', $orden), datosOrdenCompra($this, ['lineas' => [[
            'articulo_inventario_id' => $this->material->articulo_inventario_id, 'cantidad' => '10', 'costo_unitario' => '2',
        ]]]))
        ->assertSessionHasNoErrors();

    expect($orden->fresh()->total_centavos)->toBe(2000);

    $this->actingAs($this->comprador)->post(route('admin.compras.ordenes.enviar', $orden))->assertSessionHasNoErrors();
    expect($orden->fresh()->estado)->toBe(EstadoOrdenCompra::Enviada);

    $this->actingAs($this->comprador)
        ->put(route('admin.compras.ordenes.update', $orden), datosOrdenCompra($this))
        ->assertSessionHasErrors('estado');
});

test('creating purchase orders requires the manage permission', function () {
    $this->actingAs(personalComprasCon(['compras.ordenes.consultar']))
        ->post(route('admin.compras.ordenes.store'), datosOrdenCompra($this))
        ->assertForbidden();

    expect(OrdenCompra::query()->count())->toBe(0);
});

test('cancelling an order requires its permission and a reason', function () {
    $orden = ordenEnviadaPorHttp($this);

    $this->actingAs($this->comprador)
        ->post(route('admin.compras.ordenes.cancelar', $orden), ['motivo' => 'Ya no se necesita'])
        ->assertForbidden();

    $autorizado = personalComprasCon(['compras.ordenes.consultar', 'compras.ordenes.cancelar']);

    $this->actingAs($autorizado)
        ->post(route('admin.compras.ordenes.cancelar', $orden), ['motivo' => ''])
        ->assertSessionHasErrors('motivo');

    $this->actingAs($autorizado)
        ->post(route('admin.compras.ordenes.cancelar', $orden), ['motivo' => 'El proveedor no tiene existencia'])
        ->assertSessionHasNoErrors();

    expect($orden->fresh()->estado)->toBe(EstadoOrdenCompra::Cancelada)
        ->and($orden->fresh()->motivo_cancelacion)->toBe('El proveedor no tiene existencia');
});

test('a partial reception over HTTP enters stock at the real cost in centavos', function () {
    $orden = ordenEnviadaPorHttp($this);
    $linea = $orden->lineas()->sole();

    $this->actingAs($this->comprador)
        ->post(route('admin.compras.recepciones.store', $orden), [
            'clave_idempotencia' => (string) Str::uuid(),
            'almacen_id' => $this->almacen->id,
            'fecha' => '2026-12-03',
            'lineas' => [['linea_orden_compra_id' => $linea->id, 'cantidad' => '400', 'costo_unitario' => '0.36']],
        ])
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('admin.compras.recepciones.show', RecepcionCompra::query()->sole()));

    expect($orden->fresh()->estado)->toBe(EstadoOrdenCompra::RecibidaParcial)
        ->and(Existencia::query()->where('almacen_id', $this->almacen->id)->value('cantidad'))->toBe('400.0000')
        ->and(MovimientoInventario::query()->sole()->costo_unitario)->toBe('36.000000')
        ->and($this->material->articulo->fresh()->costo_promedio)->toBe('36.000000');

    $this->actingAs($this->comprador)
        ->get(route('admin.compras.recepciones.show', RecepcionCompra::query()->sole()))
        ->assertOk();
});

test('receiving more than pending is rejected on the matching line without side effects', function () {
    $orden = ordenEnviadaPorHttp($this);

    $this->actingAs($this->comprador)
        ->post(route('admin.compras.recepciones.store', $orden), [
            'clave_idempotencia' => (string) Str::uuid(),
            'almacen_id' => $this->almacen->id,
            'fecha' => '2026-12-03',
            'lineas' => [['linea_orden_compra_id' => $orden->lineas()->sole()->id, 'cantidad' => '1000.5', 'costo_unitario' => '0.35']],
        ])
        ->assertSessionHasErrors('lineas.0.cantidad');

    expect(RecepcionCompra::query()->count())->toBe(0)
        ->and(MovimientoInventario::query()->count())->toBe(0);
});

test('submitting the same reception twice registers it once', function () {
    $orden = ordenEnviadaPorHttp($this);
    $datos = [
        'clave_idempotencia' => (string) Str::uuid(),
        'almacen_id' => $this->almacen->id,
        'fecha' => '2026-12-03',
        'lineas' => [['linea_orden_compra_id' => $orden->lineas()->sole()->id, 'cantidad' => '100', 'costo_unitario' => '0.35']],
    ];

    $this->actingAs($this->comprador)->post(route('admin.compras.recepciones.store', $orden), $datos)->assertSessionHasNoErrors();
    $this->actingAs($this->comprador)->post(route('admin.compras.recepciones.store', $orden), $datos)->assertSessionHasNoErrors();

    expect(RecepcionCompra::query()->count())->toBe(1)
        ->and(MovimientoInventario::query()->count())->toBe(1)
        ->and($orden->lineas()->sole()->cantidad_recibida)->toBe('100.0000');
});

test('registering receptions requires its permission and a sent order', function () {
    $this->actingAs($this->comprador)->post(route('admin.compras.ordenes.store'), datosOrdenCompra($this));
    $borrador = OrdenCompra::query()->sole();
    $datos = [
        'clave_idempotencia' => (string) Str::uuid(),
        'almacen_id' => $this->almacen->id,
        'fecha' => '2026-12-03',
        'lineas' => [['linea_orden_compra_id' => $borrador->lineas()->sole()->id, 'cantidad' => '1', 'costo_unitario' => '0.35']],
    ];

    $this->actingAs(personalComprasCon(['compras.ordenes.consultar', 'compras.ordenes.gestionar']))
        ->post(route('admin.compras.recepciones.store', $borrador), $datos)
        ->assertForbidden();

    $this->actingAs($this->comprador)
        ->post(route('admin.compras.recepciones.store', $borrador), $datos)
        ->assertSessionHasErrors('estado');

    expect(MovimientoInventario::query()->count())->toBe(0);
});

test('every purchasing screen renders with data for an administrator', function () {
    $administrador = User::factory()->conRol('administrador')->create();
    $orden = ordenEnviadaPorHttp($this);
    $this->actingAs($this->comprador)->post(route('admin.compras.recepciones.store', $orden), [
        'clave_idempotencia' => (string) Str::uuid(),
        'almacen_id' => $this->almacen->id,
        'fecha' => '2026-12-03',
        'lineas' => [['linea_orden_compra_id' => $orden->lineas()->sole()->id, 'cantidad' => '1', 'costo_unitario' => '0.35']],
    ]);
    $this->actingAs($this->comprador)->post(route('admin.compras.ordenes.store'), datosOrdenCompra($this));
    $borrador = OrdenCompra::query()->where('estado', EstadoOrdenCompra::Borrador)->sole();

    $pantallas = [
        route('admin.compras.proveedores.index', ['buscar' => 'Proveedor']) => 'admin/compras/proveedores/Index',
        route('admin.compras.proveedores.create') => 'admin/compras/proveedores/Formulario',
        route('admin.compras.proveedores.edit', $this->proveedor) => 'admin/compras/proveedores/Formulario',
        route('admin.compras.proveedores.show', [$this->proveedor, 'articulo' => $this->material->articulo_inventario_id]) => 'admin/compras/proveedores/Detalle',
        route('admin.compras.ordenes.index', ['estado' => 'recibida_parcial', 'desde' => '2026-12-01']) => 'admin/compras/ordenes/Index',
        route('admin.compras.ordenes.create', ['proveedor' => $this->proveedor->id]) => 'admin/compras/ordenes/Formulario',
        route('admin.compras.ordenes.edit', $borrador) => 'admin/compras/ordenes/Formulario',
        route('admin.compras.ordenes.show', $orden) => 'admin/compras/ordenes/Detalle',
        route('admin.compras.recepciones.create', $orden) => 'admin/compras/recepciones/Crear',
        route('admin.compras.recepciones.show', RecepcionCompra::query()->sole()) => 'admin/compras/recepciones/Detalle',
    ];

    foreach ($pantallas as $url => $componente) {
        $this->actingAs($administrador)->get($url)
            ->assertOk()
            ->assertInertia(fn (Assert $pagina) => $pagina->component($componente));
    }

    $this->actingAs($administrador)->get(route('admin.compras.ordenes.edit', $borrador))
        ->assertInertia(fn (Assert $pagina) => $pagina
            ->where('orden.lineas.0.costo_unitario', '35.500000')
            ->where('orden.lineas.0.impuesto_id', $this->impuesto->id));
});

test('the global reception list filters by provider and never exposes costs', function () {
    $orden = ordenEnviadaPorHttp($this);
    $this->actingAs($this->comprador)->post(route('admin.compras.recepciones.store', $orden), [
        'clave_idempotencia' => (string) Str::uuid(),
        'almacen_id' => $this->almacen->id,
        'fecha' => '2026-12-03',
        'lineas' => [['linea_orden_compra_id' => $orden->lineas()->sole()->id, 'cantidad' => '2', 'costo_unitario' => '0.35']],
    ]);
    $recepcion = RecepcionCompra::query()->sole();

    $this->actingAs($this->comprador)
        ->get(route('admin.compras.recepciones.index', ['proveedor' => $this->proveedor->id, 'buscar' => $orden->folio]))
        ->assertOk()
        ->assertInertia(fn (Assert $pagina) => $pagina
            ->component('admin/compras/recepciones/Index')
            ->where('recepciones.data.0.folio', $recepcion->folio)
            ->where('recepciones.data.0.lineas', 1)
            ->missing('recepciones.data.0.importe_centavos')
            ->missing('recepciones.data.0.costo_unitario'));

    $this->actingAs($this->comprador)
        ->get(route('admin.compras.recepciones.index', ['proveedor' => Proveedor::factory()->create()->id]))
        ->assertInertia(fn (Assert $pagina) => $pagina->has('recepciones.data', 0));

    $this->actingAs(User::factory()->conRol('ventas')->create())
        ->get(route('admin.compras.recepciones.index'))
        ->assertForbidden();
});

test('purchase prices are hidden from staff without the purchase price permission', function () {
    $orden = ordenEnviadaPorHttp($this);
    $consulta = personalComprasCon(['compras.ordenes.consultar', 'compras.recepciones.registrar']);

    $this->actingAs($consulta)->get(route('admin.compras.ordenes.index'))
        ->assertInertia(fn (Assert $pagina) => $pagina->where('verPrecios', false)->where('ordenes.data.0.total_centavos', null));

    $this->actingAs($consulta)->get(route('admin.compras.ordenes.show', $orden))
        ->assertInertia(fn (Assert $pagina) => $pagina
            ->where('orden.total_centavos', null)
            ->where('orden.subtotal_centavos', null)
            ->where('lineas.0.costo_unitario', null)
            ->where('lineas.0.subtotal_centavos', null));

    $this->actingAs($consulta)->get(route('admin.compras.recepciones.create', $orden))
        ->assertInertia(fn (Assert $pagina) => $pagina->where('lineas.0.costo_unitario', null));

    $linea = $orden->lineas()->sole();
    $datos = [
        'clave_idempotencia' => (string) Str::uuid(),
        'almacen_id' => $this->almacen->id,
        'fecha' => '2026-12-03',
    ];

    $this->actingAs($consulta)->post(route('admin.compras.recepciones.store', $orden), $datos + [
        'lineas' => [['linea_orden_compra_id' => $linea->id, 'cantidad' => '5', 'costo_unitario' => '0.01']],
    ])->assertSessionHasErrors('lineas.0.costo_unitario');

    $this->actingAs($consulta)->post(route('admin.compras.recepciones.store', $orden), $datos + [
        'lineas' => [['linea_orden_compra_id' => $linea->id, 'cantidad' => '5']],
    ])->assertSessionHasNoErrors();

    $recepcion = RecepcionCompra::query()->sole();
    expect($recepcion->lineas()->sole()->costo_unitario)->toBe($linea->costo_unitario);

    $this->actingAs($consulta)->get(route('admin.compras.recepciones.show', $recepcion))
        ->assertInertia(fn (Assert $pagina) => $pagina
            ->where('recepcion.importe_centavos', null)
            ->where('lineas.0.costo_unitario', null));

    $this->actingAs(personalComprasCon(['compras.ordenes.consultar', 'compras.precios.consultar']))
        ->get(route('admin.compras.ordenes.show', $orden))
        ->assertInertia(fn (Assert $pagina) => $pagina->where('orden.total_centavos', $orden->total_centavos));
});
