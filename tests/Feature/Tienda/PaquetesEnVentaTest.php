<?php

use App\Actions\Comercial\CrearNotaCredito;
use App\Actions\Comercial\EntregarPedido;
use App\Actions\Comercial\RegistrarVentaContado;
use App\Actions\Posventa\MovimientosInventarioPosventa;
use App\Enums\CondicionDevolucion;
use App\Enums\EstadoReservaInventario;
use App\Enums\MetodoPago;
use App\Enums\MotivoNotaCredito;
use App\Enums\TipoMovimientoInventario;
use App\Enums\TipoProducto;
use App\Models\ComponentePaquete;
use App\Models\CuentaFinanciera;
use App\Models\Existencia;
use App\Models\MovimientoInventario;
use App\Models\Pedido;
use App\Models\Producto;
use App\Models\ReservaInventario;
use App\Models\UbicacionAlmacen;
use App\Models\User;
use App\Models\VarianteProducto;
use App\Services\Inventario\ServicioInventario;
use App\Services\Pagos\SimuladorPasarela;

require_once __DIR__.'/AyudasCompra.php';

/*
| Un paquete no tiene existencias propias: al reconocer la venta salen sus componentes, el costo de ventas es la
| suma de los componentes y se consumen las reservas del pedido por componente.
*/

beforeEach(function () {
    pasarelaLista();
    // Componentes con costo de entrada de $10.00 por pieza (varianteEnVenta registra el inventario inicial a 10 centavos).
    $this->taza = varianteEnVenta(5000, '6');
    $this->playera = varianteEnVenta(8000, '10');
    $this->paquete = Producto::factory()->publicado()->create(['tipo' => TipoProducto::Paquete]);
    $this->variantePaquete = VarianteProducto::factory()->create(['producto_id' => $this->paquete->id, 'precio_centavos' => 20000]);
    ComponentePaquete::query()->forceCreate(['producto_id' => $this->paquete->id, 'variante_producto_id' => $this->taza->id, 'cantidad' => '2', 'orden' => 0]);
    ComponentePaquete::query()->forceCreate(['producto_id' => $this->paquete->id, 'variante_producto_id' => $this->playera->id, 'cantidad' => '1', 'orden' => 1]);
});

function existenciaComponente(VarianteProducto $variante): Existencia
{
    return Existencia::query()->where('articulo_inventario_id', $variante->articulo_inventario_id)->sole();
}

test('delivering an online package order ships its components, consumes their reservations and costs their sum', function () {
    $usuario = comprador();
    $this->actingAs($usuario)->post(route('tienda.carrito.lineas.store'), ['variante_id' => $this->variantePaquete->id, 'cantidad' => 2])->assertSessionHasNoErrors();
    $this->post(route('tienda.checkout.store'), ['telefono' => '5512345678', 'metodo_envio_id' => recogerEnTienda()->id, 'acepta_terminos' => true])->assertSessionHasNoErrors();
    $pedido = Pedido::query()->latest('id')->firstOrFail();

    expect(existenciaComponente($this->taza)->cantidad_reservada)->toBe('4.0000')
        ->and(existenciaComponente($this->playera)->cantidad_reservada)->toBe('2.0000');

    $this->post(route('tienda.pagos.store', $pedido->id), ['metodo' => 'tarjeta', 'token_id' => SimuladorPasarela::TOKEN_APROBADA, 'device_session_id' => str_repeat('0', 32)]);

    $venta = app(EntregarPedido::class)->ejecutar($pedido->refresh(), User::factory()->conRol('administrador')->create(), 'entrega-1');
    $salidas = MovimientoInventario::query()->where('tipo', TipoMovimientoInventario::SalidaVenta)->where('origen_id', $venta->id)->get();

    expect($salidas)->toHaveCount(2)
        ->and(existenciaComponente($this->taza)->cantidad)->toBe('2.0000')
        ->and(existenciaComponente($this->taza)->cantidad_reservada)->toBe('0.0000')
        ->and(existenciaComponente($this->playera)->cantidad)->toBe('8.0000')
        ->and(existenciaComponente($this->playera)->cantidad_reservada)->toBe('0.0000')
        ->and(ReservaInventario::query()->where('pedido_id', $pedido->id)->pluck('estado')->unique()->all())->toBe([EstadoReservaInventario::Consumida])
        // 4 tazas + 2 playeras a 10 centavos cada una.
        ->and(-(int) $salidas->sum('costo_total_centavos'))->toBe(60);

    // Reintentar la entrega no duplica salidas.
    app(EntregarPedido::class)->ejecutar($pedido->refresh(), User::factory()->conRol('administrador')->create(), 'entrega-1');
    expect(MovimientoInventario::query()->where('tipo', TipoMovimientoInventario::SalidaVenta)->count())->toBe(2);
});

test('a counter sale of a package ships its components and the line cost is shown as their sum', function () {
    $administrador = User::factory()->conRol('administrador')->create();
    $venta = app(RegistrarVentaContado::class)->ejecutar(
        [['variante' => $this->variantePaquete, 'cantidad' => '1']],
        CuentaFinanciera::factory()->caja()->create(), MetodoPago::Efectivo, $administrador, 'ticket-paquete', almacen: almacenTienda(),
    );

    expect(existenciaComponente($this->taza)->cantidad)->toBe('4.0000')
        ->and(existenciaComponente($this->playera)->cantidad)->toBe('9.0000')
        ->and(MovimientoInventario::query()->where('clave_idempotencia', 'like', "venta:{$venta->id}:linea:%:componente:%")->count())->toBe(2);

    $this->actingAs($administrador)->get(route('admin.comercial.ventas.show', $venta))->assertOk()
        ->assertInertia(fn ($page) => $page->where('lineas.0.costo_centavos', 30));
});

test('returning a package through a credit note restocks its components in the proportion they shipped', function () {
    $administrador = User::factory()->conRol('administrador')->create();
    $venta = app(RegistrarVentaContado::class)->ejecutar(
        [['variante' => $this->variantePaquete, 'cantidad' => '2']],
        CuentaFinanciera::factory()->caja()->create(), MetodoPago::Efectivo, $administrador, 'ticket-paquete-dev', almacen: almacenTienda(),
    );
    $linea = $venta->lineas()->sole();

    expect(existenciaComponente($this->taza)->cantidad)->toBe('2.0000')
        ->and(existenciaComponente($this->playera)->cantidad)->toBe('8.0000');

    $nota = app(CrearNotaCredito::class)->ejecutar($venta, MotivoNotaCredito::Devolucion, [
        ['linea_venta_id' => $linea->id, 'cantidad' => '1', 'revendible' => true],
    ], $administrador, 'devolucion-paquete');

    expect(existenciaComponente($this->taza)->cantidad)->toBe('4.0000')
        ->and(existenciaComponente($this->playera)->cantidad)->toBe('9.0000')
        ->and(MovimientoInventario::query()->where('tipo', TipoMovimientoInventario::DevolucionCliente)->where('origen_id', $nota->id)->count())->toBe(2);

    // Reintentar no duplica el reingreso.
    app(CrearNotaCredito::class)->ejecutar($venta, MotivoNotaCredito::Devolucion, [
        ['linea_venta_id' => $linea->id, 'cantidad' => '1', 'revendible' => true],
    ], $administrador, 'devolucion-paquete');
    expect(existenciaComponente($this->taza)->cantidad)->toBe('4.0000');
});

test('posventa restocking and replacement of a package move its components', function () {
    $administrador = User::factory()->conRol('administrador')->create();
    $venta = app(RegistrarVentaContado::class)->ejecutar(
        [['variante' => $this->variantePaquete, 'cantidad' => '1']],
        CuentaFinanciera::factory()->caja()->create(), MetodoPago::Efectivo, $administrador, 'ticket-paquete-pv', almacen: almacenTienda(),
    );
    $linea = $venta->lineas()->sole();
    $movimientos = app(MovimientosInventarioPosventa::class);

    $movimientos->reingresar($linea, '1', CondicionDevolucion::Revendible, $venta, 'pv:prueba', $administrador, 'DEV-PRUEBA');
    expect(existenciaComponente($this->taza)->cantidad)->toBe('6.0000')
        ->and(existenciaComponente($this->playera)->cantidad)->toBe('10.0000');

    $movimientos->reponer($linea, '1', $venta, 'pv:prueba', $administrador, 'DEV-PRUEBA');
    expect(existenciaComponente($this->taza)->cantidad)->toBe('4.0000')
        ->and(existenciaComponente($this->playera)->cantidad)->toBe('9.0000');
});

test('posventa returns and replacements use the shelf the sale shipped from', function () {
    $administrador = User::factory()->conRol('administrador')->create();
    $variante = varianteEnVenta(5000, null);
    $estante = UbicacionAlmacen::factory()->create(['almacen_id' => almacenTienda()->id]);
    app(ServicioInventario::class)->registrar($variante->articulo, almacenTienda(), TipoMovimientoInventario::InventarioInicial, '4', '10', ubicacion: $estante);
    $venta = app(RegistrarVentaContado::class)->ejecutar(
        [['variante' => $variante, 'cantidad' => '2']],
        CuentaFinanciera::factory()->caja()->create(), MetodoPago::Efectivo, $administrador, 'ticket-estante', almacen: almacenTienda(),
    );
    $linea = $venta->lineas()->sole();
    $enEstante = fn (): string => Existencia::query()->where('articulo_inventario_id', $variante->articulo_inventario_id)->where('ubicacion_almacen_id', $estante->id)->sole()->cantidad;

    expect($enEstante())->toBe('2.0000');

    $movimientos = app(MovimientosInventarioPosventa::class);
    $movimientos->reingresar($linea, '1', CondicionDevolucion::Revendible, $venta, 'pv:estante', $administrador, 'DEV-ESTANTE');
    expect($enEstante())->toBe('3.0000');

    $movimientos->reponer($linea, '1', $venta, 'pv:estante', $administrador, 'DEV-ESTANTE');
    $movimientos->reponer($linea, '1', $venta, 'pv:estante', $administrador, 'DEV-ESTANTE');
    expect($enEstante())->toBe('2.0000')
        ->and(Existencia::query()->where('articulo_inventario_id', $variante->articulo_inventario_id)->whereNull('ubicacion_almacen_id')->sum('cantidad'))->toEqual(0);
});
