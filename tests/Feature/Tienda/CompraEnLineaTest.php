<?php

use App\Enums\CanalPedido;
use App\Enums\EstadoCarrito;
use App\Enums\EstadoIntentoPago;
use App\Enums\EstadoPedido;
use App\Enums\EstadoReservaInventario;
use App\Models\Carrito;
use App\Models\Existencia;
use App\Models\IntentoPago;
use App\Models\Pago;
use App\Models\Pedido;
use App\Models\ReservaInventario;
use App\Models\User;
use App\Models\VarianteProducto;
use App\Services\Pagos\SimuladorPasarela;
use Inertia\Testing\AssertableInertia as Assert;

require_once __DIR__.'/AyudasCompra.php';

/**
 * Agrega la variante al carrito del usuario y completa el checkout con recolección en tienda.
 */
function pedidoDeTienda(User $usuario, VarianteProducto $variante, int $cantidad = 1): Pedido
{
    $metodo = recogerEnTienda();
    test()->actingAs($usuario)->post(route('tienda.carrito.lineas.store'), ['variante_id' => $variante->id, 'cantidad' => $cantidad])->assertSessionHasNoErrors();
    test()->post(route('tienda.checkout.store'), [
        'telefono' => '5512345678',
        'metodo_envio_id' => $metodo->id,
        'acepta_terminos' => true,
    ])->assertSessionHasNoErrors();

    return Pedido::query()->latest('id')->firstOrFail();
}

function reservado(VarianteProducto $variante): string
{
    return Existencia::query()->where('articulo_inventario_id', $variante->articulo_inventario_id)->sole()->cantidad_reservada;
}

beforeEach(function () {
    pasarelaLista();
});

test('checkout requires a verified account and accepted terms', function () {
    $this->get(route('tienda.checkout.show'))->assertRedirect(route('login'));

    $usuario = comprador();
    $variante = varianteEnVenta(15000, '3');
    $this->actingAs($usuario)->post(route('tienda.carrito.lineas.store'), ['variante_id' => $variante->id, 'cantidad' => 1]);

    $this->post(route('tienda.checkout.store'), ['telefono' => '5512345678', 'metodo_envio_id' => recogerEnTienda()->id])
        ->assertSessionHasErrors('acepta_terminos');

    expect(Pedido::query()->count())->toBe(0);
});

test('checkout shows the server computed summary and the configured shipping options', function () {
    $usuario = comprador();
    $variante = varianteEnVenta(15000, '3');
    $metodo = recogerEnTienda();

    $this->actingAs($usuario)->post(route('tienda.carrito.lineas.store'), ['variante_id' => $variante->id, 'cantidad' => 2]);
    $this->get(route('tienda.checkout.show'))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('tienda/checkout/Show')
        ->where('resumen.totalCentavos', 30000)
        ->where('envio.opciones.0.id', $metodo->id)
        ->where('envio.opciones.0.costoCentavos', 0)
        ->where('pagosDisponibles', true));
});

test('a full card payment with the simulator confirms the order, applies the payment and fixes the reservation', function () {
    $usuario = comprador();
    $variante = varianteEnVenta(15000, '3');
    $pedido = pedidoDeTienda($usuario, $variante, 2);

    expect($pedido->canal)->toBe(CanalPedido::TiendaEnLinea)
        ->and($pedido->estado)->toBe(EstadoPedido::Borrador)
        ->and($pedido->total_centavos)->toBe(30000)
        ->and($pedido->contacto['telefono'])->toBe('5512345678')
        ->and($pedido->terminos_aceptados_en)->not->toBeNull()
        ->and($pedido->envio()->sole()->costo_centavos)->toBe(0)
        ->and(ReservaInventario::query()->where('pedido_id', $pedido->id)->sole()->estado)->toBe(EstadoReservaInventario::Activa)
        ->and(reservado($variante))->toBe('2.0000')
        ->and(Carrito::query()->where('usuario_id', $usuario->id)->sole()->estado)->toBe(EstadoCarrito::Convertido);

    $this->get(route('tienda.pagos.show', $pedido->id))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('tienda/checkout/Pago')
        ->where('simulado', true)
        ->has('metodos', 3));

    $respuesta = $this->post(route('tienda.pagos.store', $pedido->id), [
        'metodo' => 'tarjeta',
        'token_id' => SimuladorPasarela::TOKEN_APROBADA,
        'device_session_id' => str_repeat('0', 32),
    ]);

    $intento = IntentoPago::query()->sole();
    $respuesta->assertRedirect(route('tienda.pagos.resultado', ['pedido' => $pedido->id, 'intento' => $intento->id]));

    expect($intento->estado)->toBe(EstadoIntentoPago::Completado)
        ->and($intento->orden_id_pasarela)->toBe('KL-'.$intento->uuid)
        ->and(Pago::query()->where('intento_pago_id', $intento->id)->sole()->monto_centavos)->toBe(30000)
        ->and($pedido->refresh()->estado)->toBe(EstadoPedido::Confirmado)
        ->and(ReservaInventario::query()->where('pedido_id', $pedido->id)->sole()->estado)->toBe(EstadoReservaInventario::Confirmada);

    // Reintentar el pago de un pedido ya pagado no crea otro cargo.
    $this->post(route('tienda.pagos.store', $pedido->id), ['metodo' => 'tarjeta', 'token_id' => SimuladorPasarela::TOKEN_APROBADA, 'device_session_id' => str_repeat('0', 32)])
        ->assertSessionHasErrors('pedido');
    expect(IntentoPago::query()->count())->toBe(1)->and(Pago::query()->count())->toBe(1);
});

test('a declined card leaves the order unpaid and the reservation active', function () {
    $usuario = comprador();
    $variante = varianteEnVenta(15000, '3');
    $pedido = pedidoDeTienda($usuario, $variante);

    $this->post(route('tienda.pagos.store', $pedido->id), ['metodo' => 'tarjeta', 'token_id' => SimuladorPasarela::TOKEN_RECHAZADA, 'device_session_id' => str_repeat('0', 32)])
        ->assertSessionHasErrors('pago');

    expect(IntentoPago::query()->sole()->estado)->toBe(EstadoIntentoPago::Fallido)
        ->and(Pago::query()->count())->toBe(0)
        ->and($pedido->refresh()->estado)->toBe(EstadoPedido::Borrador)
        ->and(reservado($variante))->toBe('1.0000');
});

test('3d secure redirects to the bank and is confirmed only after querying the charge', function () {
    $usuario = comprador();
    $pedido = pedidoDeTienda($usuario, varianteEnVenta(15000, '3'));

    $respuesta = $this->post(route('tienda.pagos.store', $pedido->id), ['metodo' => 'tarjeta', 'token_id' => SimuladorPasarela::TOKEN_3DS, 'device_session_id' => str_repeat('0', 32)], ['X-Inertia' => 'true']);
    $intento = IntentoPago::query()->sole();
    $respuesta->assertStatus(409)->assertHeader('X-Inertia-Location', route('tienda.simulador-pagos.autenticacion', ['cargo' => $intento->id_cargo_pasarela]));
    expect($intento->estado)->toBe(EstadoIntentoPago::RequiereAutenticacion);

    // Volver a la URL de regreso sin autenticar no paga nada.
    $this->get(route('tienda.pagos.regreso', ['pedido' => $pedido->id, 'id' => $intento->id_cargo_pasarela]));
    expect($intento->refresh()->estado)->toBe(EstadoIntentoPago::RequiereAutenticacion);

    $this->post(route('tienda.simulador-pagos.autenticacion.resolver', ['cargo' => $intento->id_cargo_pasarela]), ['resultado' => 'aprobar'])
        ->assertRedirect();
    $this->get(route('tienda.pagos.regreso', ['pedido' => $pedido->id, 'id' => $intento->id_cargo_pasarela]))
        ->assertRedirect(route('tienda.pagos.resultado', ['pedido' => $pedido->id, 'intento' => $intento->id]));

    expect($intento->refresh()->estado)->toBe(EstadoIntentoPago::Completado)
        ->and($pedido->refresh()->estado)->toBe(EstadoPedido::Confirmado);
});

test('a store reference is reused while pending and its payment arrives through a gateway event', function () {
    $usuario = comprador();
    $variante = varianteEnVenta(15000, '3');
    $pedido = pedidoDeTienda($usuario, $variante);

    $this->post(route('tienda.pagos.store', $pedido->id), ['metodo' => 'tienda'])->assertRedirect();
    $this->post(route('tienda.pagos.store', $pedido->id), ['metodo' => 'spei'])->assertRedirect();

    $intento = IntentoPago::query()->sole();
    expect($intento->estado)->toBe(EstadoIntentoPago::Pendiente)
        ->and($intento->referencia_pago['referencia'])->toStartWith('SIMULADA')
        ->and($intento->vence_en)->not->toBeNull()
        ->and(ReservaInventario::query()->sole()->vence_en?->greaterThan(now()->addHours(47)))->toBeTrue();

    $this->get(route('cuenta.pagos.index'))->assertInertia(fn (Assert $page) => $page
        ->component('cuenta/pagos/Index')
        ->where('pagos.0.referencia.referencia', $intento->referencia_pago['referencia']));

    $this->post(route('tienda.simulador-pagos.referencias.pagar', $intento->id))->assertRedirect();

    expect($intento->refresh()->estado)->toBe(EstadoIntentoPago::Completado)
        ->and($pedido->refresh()->estado)->toBe(EstadoPedido::Confirmado)
        ->and(Pago::query()->where('intento_pago_id', $intento->id)->exists())->toBeTrue();
});

test('the last unit cannot be reserved twice', function () {
    $variante = varianteEnVenta(15000, '1');
    pedidoDeTienda(comprador(), $variante);

    $segundo = comprador();
    $this->actingAs($segundo)->post(route('tienda.carrito.lineas.store'), ['variante_id' => $variante->id, 'cantidad' => 1])
        ->assertSessionHasErrors('cantidad');

    expect(Pedido::query()->count())->toBe(1)->and(reservado($variante))->toBe('1.0000');
});

test('expired reservations are released by the scheduled command and the order can be retried', function () {
    $usuario = comprador();
    $variante = varianteEnVenta(15000, '2');
    $pedido = pedidoDeTienda($usuario, $variante);

    $this->travel(31)->minutes();
    $this->artisan('krea:liberar-reservas')->assertSuccessful();

    expect(ReservaInventario::query()->sole()->estado)->toBe(EstadoReservaInventario::Expirada)
        ->and(reservado($variante))->toBe('0.0000');

    $this->actingAs($usuario)->post(route('tienda.pagos.store', $pedido->id), ['metodo' => 'tarjeta', 'token_id' => SimuladorPasarela::TOKEN_APROBADA, 'device_session_id' => str_repeat('0', 32)]);

    expect($pedido->refresh()->estado)->toBe(EstadoPedido::Confirmado)
        ->and(ReservaInventario::query()->where('estado', EstadoReservaInventario::Confirmada)->count())->toBe(1)
        ->and(reservado($variante))->toBe('1.0000');
});

test('another customer cannot see or pay an order', function () {
    $pedido = pedidoDeTienda(comprador(), varianteEnVenta(15000, '3'));
    $intruso = comprador();

    $this->actingAs($intruso)->get(route('tienda.pagos.show', $pedido->id))->assertNotFound();
    $this->post(route('tienda.pagos.store', $pedido->id), ['metodo' => 'tienda'])->assertNotFound();
    $this->get(route('cuenta.pedidos.show', $pedido->id))->assertNotFound();
    $this->get(route('cuenta.pedidos.comprobante', $pedido->id))->assertNotFound();

    expect(IntentoPago::query()->count())->toBe(0);
});
