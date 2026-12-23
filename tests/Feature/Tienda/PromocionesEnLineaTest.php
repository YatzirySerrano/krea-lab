<?php

use App\Actions\Comercial\GestionarPedidos;
use App\Enums\AlcancePromocion;
use App\Enums\EstadoIntentoPago;
use App\Enums\EstadoPedido;
use App\Enums\EstadoUsoPromocion;
use App\Enums\TipoObjetivoPromocion;
use App\Models\AplicacionPromocion;
use App\Models\Carrito;
use App\Models\CategoriaProducto;
use App\Models\Cupon;
use App\Models\IntentoPago;
use App\Models\LineaPedido;
use App\Models\Pago;
use App\Models\Pedido;
use App\Models\Promocion;
use App\Models\User;
use App\Models\UsoCupon;
use App\Models\VarianteProducto;
use App\Services\Pagos\SimuladorPasarela;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;

require_once __DIR__.'/AyudasCompra.php';

/*
| Promociones y cupones en la tienda en línea: evaluados en el servidor (canal tienda_en_linea), reflejados en las
| líneas del pedido, con el uso reservado al crear el pedido, aplicado al confirmarse el pago y liberado si el
| pedido se cancela o vence sin pago. Importes ilustrativos (precio con IVA incluido).
*/

beforeEach(function () {
    pasarelaLista();
    $this->recoger = recogerEnTienda();
});

function alCarrito(User $usuario, VarianteProducto $variante, int $cantidad = 1, ?string $cupon = null): void
{
    test()->actingAs($usuario)->post(route('tienda.carrito.lineas.store'), ['variante_id' => $variante->id, 'cantidad' => $cantidad])->assertSessionHasNoErrors();

    if ($cupon !== null) {
        test()->post(route('tienda.carrito.cupon.store'), ['codigo' => $cupon])->assertSessionHasNoErrors();
    }
}

/**
 * @param  array<string, mixed>  $extra
 */
function finalizarCompra(array $extra = []): Pedido
{
    test()->post(route('tienda.checkout.store'), [
        'telefono' => '5512345678', 'metodo_envio_id' => test()->recoger->id, 'acepta_terminos' => true, ...$extra,
    ])->assertSessionHasNoErrors();

    return Pedido::query()->latest('id')->firstOrFail();
}

function pagarConTarjeta(Pedido $pedido): TestResponse
{
    return test()->post(route('tienda.pagos.store', $pedido->id), ['metodo' => 'tarjeta', 'token_id' => SimuladorPasarela::TOKEN_APROBADA, 'device_session_id' => str_repeat('0', 32)]);
}

function cuponDe(int $montoCentavos, array $cupon = []): Cupon
{
    $creado = Cupon::factory()->create(['codigo' => 'BIENVENIDA', ...$cupon]);
    $creado->promocion->update(['tipo_descuento' => 'monto_fijo', 'porcentaje' => null, 'monto_centavos' => $montoCentavos]);

    return $creado;
}

test('a coupon captured in the cart is evaluated on the server and shown with its discount', function () {
    cuponDe(5000);
    $usuario = comprador();
    alCarrito($usuario, varianteEnVenta(20000, '5'), 2, ' bienvenida ');

    expect(Carrito::query()->sole()->codigo_cupon)->toBe('BIENVENIDA');

    $this->get(route('tienda.carrito.index'))->assertInertia(fn (Assert $page) => $page
        ->where('carrito.subtotalCentavos', 40000)
        ->where('carrito.descuentoCentavos', 5000)
        ->where('carrito.totalCentavos', 35000)
        ->where('carrito.cupon.aplicado', true)
        ->where('carrito.lineas.0.descuentoCentavos', 5000)
        ->where('carrito.promociones.0.codigoCupon', 'BIENVENIDA'));

    $this->delete(route('tienda.carrito.cupon.destroy'));
    $this->get(route('tienda.carrito.index'))->assertInertia(fn (Assert $page) => $page
        ->where('carrito.totalCentavos', 40000)
        ->where('carrito.cupon', null));
});

test('an unknown or inactive coupon is rejected without being saved', function () {
    $inactivo = Cupon::factory()->create(['codigo' => 'APAGADO', 'activo' => false]);
    $soloMostrador = Cupon::factory()->create(['codigo' => 'MOSTRADOR']);
    $soloMostrador->promocion->update(['canal_tienda_en_linea' => false]);
    alCarrito(comprador(), varianteEnVenta(20000, '5'));

    foreach (['NOEXISTE', $inactivo->codigo, $soloMostrador->codigo] as $codigo) {
        $this->post(route('tienda.carrito.cupon.store'), ['codigo' => $codigo])->assertSessionHasErrors('codigo');
    }

    expect(Carrito::query()->sole()->codigo_cupon)->toBeNull();
});

test('checkout writes the discount in the order lines, reserves the coupon use and the payment applies it', function () {
    $cupon = cuponDe(5000);
    $usuario = comprador();
    alCarrito($usuario, varianteEnVenta(20000, '5'), 2, 'BIENVENIDA');
    $pedido = finalizarCompra();
    $linea = LineaPedido::query()->where('pedido_id', $pedido->id)->sole();

    expect($pedido->total_centavos)->toBe(35000)
        ->and($linea->descuento_linea_centavos)->toBe(5000)
        ->and($linea->total_centavos)->toBe(35000)
        ->and(AplicacionPromocion::query()->sole()->only(['promocion_id', 'cupon_id', 'pedido_id', 'linea_pedido_id', 'venta_id', 'descuento_centavos', 'estado']))
        ->toBe(['promocion_id' => $cupon->promocion_id, 'cupon_id' => $cupon->id, 'pedido_id' => $pedido->id, 'linea_pedido_id' => $linea->id, 'venta_id' => null, 'descuento_centavos' => 5000, 'estado' => EstadoUsoPromocion::Reservado])
        ->and(UsoCupon::query()->sole()->estado)->toBe(EstadoUsoPromocion::Reservado);

    pagarConTarjeta($pedido);

    expect(Pago::query()->sole()->monto_centavos)->toBe(35000)
        ->and($pedido->refresh()->estado)->toBe(EstadoPedido::Confirmado)
        ->and(AplicacionPromocion::query()->sole()->estado)->toBe(EstadoUsoPromocion::Aplicado)
        ->and(UsoCupon::query()->sole()->estado)->toBe(EstadoUsoPromocion::Aplicado);
});

test('the price never comes from the client', function () {
    $usuario = comprador();
    $variante = varianteEnVenta(20000, '5');

    $this->actingAs($usuario)->post(route('tienda.carrito.lineas.store'), [
        'variante_id' => $variante->id, 'cantidad' => 1, 'precio_centavos' => 1, 'total_centavos' => 1, 'descuento_centavos' => 19999,
    ])->assertSessionHasNoErrors();
    $pedido = finalizarCompra(['total_centavos' => 1, 'descuento_centavos' => 19999, 'lineas' => [['precio_lista_centavos' => 1]], 'promociones' => [['descuento_centavos' => 19999]]]);

    expect($pedido->total_centavos)->toBe(20000)
        ->and(LineaPedido::query()->where('pedido_id', $pedido->id)->sole()->descuento_centavos)->toBe(0)
        ->and(AplicacionPromocion::query()->count())->toBe(0);

    pagarConTarjeta($pedido);
    expect(IntentoPago::query()->sole()->monto_centavos)->toBe(20000);
});

test('a single use coupon reserved by a pending order cannot be used by another buyer until the order expires', function () {
    cuponDe(5000, ['limite_usos' => 1]);
    $primero = comprador();
    alCarrito($primero, varianteEnVenta(20000, '5'), 1, 'BIENVENIDA');
    $pedido = finalizarCompra();

    $segundo = comprador();
    alCarrito($segundo, varianteEnVenta(20000, '5'), 1, 'BIENVENIDA');
    $this->get(route('tienda.carrito.index'))->assertInertia(fn (Assert $page) => $page
        ->where('carrito.cupon.aplicado', false)
        ->where('carrito.cupon.mensaje', 'Se agotaron los usos disponibles.'));
    $this->post(route('tienda.checkout.store'), ['telefono' => '5512345678', 'metodo_envio_id' => $this->recoger->id, 'acepta_terminos' => true])
        ->assertSessionHasErrors('cupon');

    $this->travel(31)->minutes();
    $this->artisan('krea:liberar-reservas')->assertSuccessful();

    expect(UsoCupon::query()->sole()->estado)->toBe(EstadoUsoPromocion::Revertido)
        ->and(AplicacionPromocion::query()->sole()->estado)->toBe(EstadoUsoPromocion::Revertido);

    // Ya liberado, el segundo comprador lo usa; el primero ya no puede pagar con ese precio.
    $pedidoSegundo = finalizarCompra();
    expect($pedidoSegundo->total_centavos)->toBe(15000);

    $this->actingAs($primero);
    pagarConTarjeta($pedido)->assertSessionHasErrors('pedido');
    expect(IntentoPago::query()->where('pedido_id', $pedido->id)->count())->toBe(0);
});

test('an expired reservation is taken again with its limit when the coupon is still available', function () {
    cuponDe(5000, ['limite_usos' => 1]);
    $usuario = comprador();
    alCarrito($usuario, varianteEnVenta(20000, '5'), 1, 'BIENVENIDA');
    $pedido = finalizarCompra();

    $this->travel(31)->minutes();
    $this->artisan('krea:liberar-reservas')->assertSuccessful();
    expect(UsoCupon::query()->sole()->estado)->toBe(EstadoUsoPromocion::Revertido);

    $this->actingAs($usuario);
    pagarConTarjeta($pedido)->assertSessionHasNoErrors();

    expect(IntentoPago::query()->sole()->estado)->toBe(EstadoIntentoPago::Completado)
        ->and(UsoCupon::query()->sole()->estado)->toBe(EstadoUsoPromocion::Aplicado);
});

test('a promotion that ended after checkout blocks the payment', function () {
    $promocion = Promocion::factory()->create(['termina_en' => now()->addMinutes(10)]);
    $usuario = comprador();
    alCarrito($usuario, varianteEnVenta(20000, '5'));
    $pedido = finalizarCompra();
    expect($pedido->total_centavos)->toBe(18000);

    $this->travel(11)->minutes();
    pagarConTarjeta($pedido)->assertSessionHasErrors('pedido');

    expect(IntentoPago::query()->count())->toBe(0)
        ->and(AplicacionPromocion::query()->sole()->promocion_id)->toBe($promocion->id);
});

test('cancelling an order releases its coupon use', function () {
    cuponDe(5000, ['limite_usos' => 1]);
    alCarrito(comprador(), varianteEnVenta(20000, '5'), 1, 'BIENVENIDA');
    $pedido = finalizarCompra();

    app(GestionarPedidos::class)->cancelar($pedido, 'El cliente ya no lo quiere', User::factory()->conRol('administrador')->create());

    expect(UsoCupon::query()->sole()->estado)->toBe(EstadoUsoPromocion::Revertido)
        ->and(AplicacionPromocion::query()->sole()->estado)->toBe(EstadoUsoPromocion::Revertido);
});

test('a per customer limit stops the same customer from using the coupon twice', function () {
    cuponDe(5000, ['limite_usos_por_cliente' => 1]);
    $usuario = comprador();
    alCarrito($usuario, varianteEnVenta(20000, '5'), 1, 'BIENVENIDA');
    pagarConTarjeta(finalizarCompra());

    alCarrito($usuario, varianteEnVenta(20000, '5'), 1, 'BIENVENIDA');
    $this->post(route('tienda.checkout.store'), ['telefono' => '5512345678', 'metodo_envio_id' => $this->recoger->id, 'acepta_terminos' => true])
        ->assertSessionHasErrors('cupon');

    // Otro cliente sí puede usarlo.
    alCarrito(comprador(), varianteEnVenta(20000, '5'), 1, 'BIENVENIDA');
    expect(finalizarCompra()->total_centavos)->toBe(15000);
});

test('a category promotion also applies to products of its subcategories and only in the online channel', function () {
    $raiz = CategoriaProducto::factory()->create();
    $hija = CategoriaProducto::factory()->create(['categoria_padre_id' => $raiz->id]);
    $nieta = CategoriaProducto::factory()->create(['categoria_padre_id' => $hija->id]);
    $otra = CategoriaProducto::factory()->create();
    $promocion = Promocion::factory()->create(['alcance' => AlcancePromocion::Categorias, 'porcentaje' => '10', 'canal_punto_venta' => false]);
    $promocion->reglas()->create(['tipo_objetivo' => TipoObjetivoPromocion::Categoria, 'objetivo_id' => $raiz->id]);
    Promocion::factory()->create(['porcentaje' => '50', 'canal_tienda_en_linea' => false]);

    $usuario = comprador();
    alCarrito($usuario, varianteEnVenta(20000, '5', producto: ['categoria_producto_id' => $nieta->id]));
    alCarrito($usuario, varianteEnVenta(10000, '5', producto: ['categoria_producto_id' => $otra->id]));
    $pedido = finalizarCompra();
    $lineas = LineaPedido::query()->where('pedido_id', $pedido->id)->orderBy('orden')->get();

    expect($lineas[0]->descuento_linea_centavos)->toBe(2000)
        ->and($lineas[1]->descuento_linea_centavos)->toBe(0)
        ->and($pedido->total_centavos)->toBe(28000);
});
