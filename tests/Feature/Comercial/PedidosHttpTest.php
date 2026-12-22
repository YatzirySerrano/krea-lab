<?php

use App\Enums\EstadoPedido;
use App\Models\DocumentoSaldo;
use App\Models\Pago;
use App\Models\Pedido;
use App\Models\Rol;
use App\Models\User;
use App\Models\Venta;
use App\Support\Permisos\CatalogoPermisos;
use Carbon\Carbon;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Feature\Finanzas\MundoFinanciero;

if (! function_exists('personalComercialCon')) {
    /**
     * @param  list<string>  $permisos
     */
    function personalComercialCon(array $permisos): User
    {
        $nombre = 'prueba_'.Str::lower(Str::random(8));
        Rol::query()->create(['name' => $nombre, 'guard_name' => 'web', 'etiqueta' => $nombre])
            ->syncPermissions([CatalogoPermisos::ACCESO_ERP, ...$permisos]);

        return User::factory()->conRol($nombre)->create();
    }
}

beforeEach(function () {
    $this->mundo = MundoFinanciero::crear();
    $this->vendedor = personalComercialCon([
        'comercial.pedidos.consultar', 'comercial.pedidos.crear', 'comercial.pedidos.editar', 'comercial.pedidos.confirmar',
        'comercial.pedidos.entregar', 'comercial.pedidos.cancelar', 'comercial.ventas.consultar', 'finanzas.pagos.registrar',
    ]);
});

afterEach(fn () => Carbon::setTestNow());

test('an order goes through HTTP from draft to delivered and the advance payment is applied only at delivery', function () {
    $this->actingAs($this->vendedor)
        ->post(route('admin.comercial.pedidos.store'), [
            'cliente_id' => $this->mundo->cliente->id,
            'lineas' => [['variante_producto_id' => $this->mundo->variante->id, 'cantidad' => '2']],
        ])
        ->assertSessionHasNoErrors();

    $pedido = Pedido::query()->sole();
    expect($pedido->estado)->toBe(EstadoPedido::Borrador)
        ->and($pedido->total_centavos)->toBe(232000);

    $this->post(route('admin.comercial.pedidos.confirmar', $pedido))->assertRedirect(route('admin.comercial.pedidos.show', $pedido));

    $cobro = [
        'cuenta_financiera_id' => $this->mundo->banco->id,
        'metodo' => 'transferencia',
        'monto' => '1000.00',
        'fecha' => '2026-12-15',
        'clave_idempotencia' => (string) Str::uuid(),
    ];
    $this->post(route('admin.comercial.pedidos.cobrar', $pedido), $cobro)->assertSessionHasNoErrors();
    $this->post(route('admin.comercial.pedidos.cobrar', $pedido), $cobro)->assertSessionHasNoErrors();

    expect(Pago::query()->count())->toBe(1)
        ->and(Venta::query()->count())->toBe(0);

    $linea = $pedido->lineas()->sole();
    $this->post(route('admin.comercial.pedidos.entregar', $pedido), [
        'cantidades' => [$linea->id => '2'],
        'clave_idempotencia' => (string) Str::uuid(),
    ])->assertSessionHasNoErrors();

    $venta = Venta::query()->sole();
    $documento = DocumentoSaldo::query()->where('origen_type', 'venta')->where('origen_id', $venta->id)->sole();

    expect($pedido->refresh()->estado)->toBe(EstadoPedido::Completado)
        ->and($venta->total_centavos)->toBe(232000)
        ->and($documento->saldo_centavos)->toBe(232000 - 100000);

    $this->mundo->verificarInvariantes();
});

test('a delivery ignores line ids that belong to another order', function () {
    $propio = $this->mundo->pedido();
    $ajeno = $this->mundo->pedido();
    $lineaAjena = $ajeno->lineas()->sole();

    $this->actingAs($this->vendedor)
        ->post(route('admin.comercial.pedidos.entregar', $propio), [
            'cantidades' => [$lineaAjena->id => '1'],
            'clave_idempotencia' => (string) Str::uuid(),
        ])
        ->assertSessionHasErrors('cantidades');

    expect(Venta::query()->count())->toBe(0)
        ->and($lineaAjena->refresh()->cantidad_entregada)->toBe('0.0000');
});

test('order actions are authorized in the backend by permission and state', function () {
    $pedido = $this->mundo->pedido();
    $soloConsulta = personalComercialCon(['comercial.pedidos.consultar']);

    $this->actingAs($soloConsulta)->get(route('admin.comercial.pedidos.show', $pedido))->assertOk();
    $this->post(route('admin.comercial.pedidos.cancelar', $pedido), ['motivo' => 'Prueba', 'clave_idempotencia' => (string) Str::uuid()])->assertForbidden();
    $this->post(route('admin.comercial.pedidos.cobrar', $pedido), [
        'cuenta_financiera_id' => $this->mundo->caja->id, 'metodo' => 'efectivo', 'monto' => '10', 'clave_idempotencia' => (string) Str::uuid(),
    ])->assertForbidden();
    $this->post(route('admin.comercial.pedidos.entregar', $pedido), ['cantidades' => [], 'clave_idempotencia' => (string) Str::uuid()])->assertForbidden();

    $this->actingAs($this->vendedor)->get(route('admin.comercial.pedidos.edit', $pedido))->assertForbidden();
    $this->post(route('admin.comercial.pedidos.confirmar', $pedido))->assertForbidden();

    $this->actingAs(personalComercialCon([]))->get(route('admin.comercial.pedidos.index'))->assertForbidden();
});

test('a discount without authorization is rejected over HTTP', function () {
    $this->actingAs($this->vendedor)
        ->post(route('admin.comercial.pedidos.store'), [
            'cliente_id' => $this->mundo->cliente->id,
            'descuento_global' => '50',
            'lineas' => [['variante_producto_id' => $this->mundo->variante->id, 'cantidad' => '1']],
        ])
        ->assertSessionHasErrors();

    expect(Pedido::query()->count())->toBe(0);
});

test('estimated and real costs only travel with the cost permission', function () {
    $pedido = $this->mundo->pedido();
    $venta = $this->mundo->entregar($pedido);

    $this->actingAs($this->vendedor)
        ->get(route('admin.comercial.pedidos.show', $pedido))
        ->assertInertia(fn (Assert $pagina) => $pagina
            ->component('admin/comercial/pedidos/Detalle')
            ->missing('lineas.0.costo_unitario_estimado_centavos')
            ->where('permisos.ver_costos', false));

    $this->get(route('admin.comercial.ventas.show', $venta))
        ->assertInertia(fn (Assert $pagina) => $pagina
            ->missing('lineas.0.costo_centavos')
            ->missing('lineas.0.margen'));

    $conCostos = personalComercialCon(['comercial.ventas.consultar', 'comercial.costos.consultar', 'comercial.margenes.consultar']);
    $this->actingAs($conCostos)
        ->get(route('admin.comercial.ventas.show', $venta))
        ->assertInertia(fn (Assert $pagina) => $pagina
            ->where('lineas.0.costo_centavos', 40000)
            ->where('lineas.0.margen', '60.00'));

    $this->get(route('admin.comercial.ventas.comprobante', $venta))
        ->assertInertia(fn (Assert $pagina) => $pagina->missing('lineas.0.costo_centavos'));
});

test('the sale and credit note receipts carry the non-CFDI legend', function () {
    $venta = $this->mundo->entregar($this->mundo->pedido());
    $lineaVenta = $venta->lineas()->sole();
    $autorizado = personalComercialCon(['comercial.ventas.consultar', 'comercial.notas_credito.crear', 'comercial.notas_credito.consultar']);

    $this->actingAs($autorizado)
        ->get(route('admin.comercial.ventas.comprobante', $venta))
        ->assertInertia(fn (Assert $pagina) => $pagina
            ->component('admin/comercial/ventas/Comprobante')
            ->where('leyenda', 'Este documento no es un comprobante fiscal digital (CFDI).'));

    $this->post(route('admin.comercial.ventas.notas-credito.store', $venta), [
        'motivo' => 'bonificacion',
        'descripcion' => 'Detalle en el grabado',
        'lineas' => [['linea_venta_id' => $lineaVenta->id, 'importe' => '116.00']],
        'clave_idempotencia' => (string) Str::uuid(),
    ])->assertSessionHasNoErrors();

    $nota = $venta->notasCredito()->sole();
    expect($nota->total_centavos)->toBe(11600);

    $this->get(route('admin.comercial.notas-credito.show', $nota))
        ->assertInertia(fn (Assert $pagina) => $pagina
            ->component('admin/comercial/notas-credito/Comprobante')
            ->where('leyenda', 'Este documento no es un comprobante fiscal digital (CFDI).'));
});

test('a credit note cannot reference a line from another sale', function () {
    $venta = $this->mundo->entregar($this->mundo->pedido());
    $otra = $this->mundo->entregar($this->mundo->pedido());
    $autorizado = personalComercialCon(['comercial.ventas.consultar', 'comercial.notas_credito.crear']);

    $this->actingAs($autorizado)
        ->post(route('admin.comercial.ventas.notas-credito.store', $venta), [
            'motivo' => 'bonificacion',
            'descripcion' => 'Intento con línea ajena',
            'lineas' => [['linea_venta_id' => $otra->lineas()->sole()->id, 'importe' => '10.00']],
            'clave_idempotencia' => (string) Str::uuid(),
        ])
        ->assertSessionHasErrors('lineas.0.linea_venta_id');

    expect($venta->notasCredito()->count())->toBe(0)
        ->and($otra->notasCredito()->count())->toBe(0);
});

test('the commercial screens render for an authorized user', function () {
    $pedido = $this->mundo->pedido();
    $venta = $this->mundo->entregar($pedido);
    $this->actingAs($this->mundo->usuario);

    $this->get(route('admin.comercial.pedidos.index'))->assertInertia(fn (Assert $p) => $p->component('admin/comercial/pedidos/Index')->has('pedidos.data', 1));
    $this->get(route('admin.comercial.pedidos.create'))->assertInertia(fn (Assert $p) => $p->component('admin/comercial/pedidos/Formulario'));
    $this->get(route('admin.comercial.ventas.index'))->assertInertia(fn (Assert $p) => $p->component('admin/comercial/ventas/Index')->has('ventas.data', 1));
    $this->get(route('admin.comercial.ventas.show', $venta))->assertOk();
    $this->get(route('admin.comercial.notas-credito.index'))->assertOk();
    $this->get(route('admin.comercial.clientes.index'))->assertInertia(fn (Assert $p) => $p->component('admin/comercial/clientes/Index'));
    $this->get(route('admin.comercial.clientes.show', $this->mundo->cliente))->assertOk();
    $this->get(route('admin.comercial.clientes.create'))->assertOk();
    $this->getJson(route('admin.comercial.buscar.variantes', ['buscar' => 'Lámpara']))
        ->assertOk()
        ->assertJsonPath('resultados.0.id', $this->mundo->variante->id)
        ->assertJsonMissingPath('resultados.0.costo_centavos');
});
