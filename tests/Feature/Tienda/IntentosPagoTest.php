<?php

use App\Actions\Tienda\ConfirmarIntentoPago;
use App\Actions\Tienda\IniciarPagoPedido;
use App\Enums\EstadoIntentoPago;
use App\Models\EventoPedido;
use App\Models\IntentoPago;
use App\Models\Pago;
use App\Models\Pedido;
use App\Models\RegistroAuditoria;
use App\Services\Pagos\PasarelaPagos;
use App\Services\Pagos\SimuladorPasarela;
use Illuminate\Support\Str;

require_once __DIR__.'/AyudasCompra.php';

/*
| Un pedido no abre un segundo intento de pago mientras otro sigue vivo; si aun así llegan dos cobros completos, el
| segundo queda como cobro duplicado visible en el ERP.
*/

beforeEach(function () {
    pasarelaLista();
});

function pedidoPorPagar(): Pedido
{
    test()->actingAs(comprador())->post(route('tienda.carrito.lineas.store'), ['variante_id' => varianteEnVenta(15000, '3')->id, 'cantidad' => 1])->assertSessionHasNoErrors();
    test()->post(route('tienda.checkout.store'), ['telefono' => '5512345678', 'metodo_envio_id' => recogerEnTienda()->id, 'acepta_terminos' => true])->assertSessionHasNoErrors();

    return Pedido::query()->latest('id')->firstOrFail();
}

/**
 * @return array<string, string>
 */
function conTarjeta(string $token): array
{
    return ['metodo' => 'tarjeta', 'token_id' => $token, 'device_session_id' => str_repeat('0', 32)];
}

test('a card attempt waiting for 3d secure blocks a new payment, is expired explicitly later and a late approval is a visible duplicate charge', function () {
    $pedido = pedidoPorPagar();

    $this->post(route('tienda.pagos.store', $pedido->id), conTarjeta(SimuladorPasarela::TOKEN_3DS));
    $con3ds = IntentoPago::query()->where('pedido_id', $pedido->id)->sole();
    expect($con3ds->estado)->toBe(EstadoIntentoPago::RequiereAutenticacion);

    $this->post(route('tienda.pagos.store', $pedido->id), conTarjeta(SimuladorPasarela::TOKEN_APROBADA))
        ->assertSessionHasErrors(['pago' => 'Tu pago con tarjeta espera la verificación de tu banco. Termínala o espera unos minutos para intentar de nuevo.']);
    expect(IntentoPago::query()->where('pedido_id', $pedido->id)->count())->toBe(1);

    $this->travel(IniciarPagoPedido::MINUTOS_EN_CURSO + 1)->minutes();
    $this->post(route('tienda.pagos.store', $pedido->id), conTarjeta(SimuladorPasarela::TOKEN_APROBADA));

    expect($con3ds->fresh()->estado)->toBe(EstadoIntentoPago::Expirado)
        ->and(IntentoPago::query()->where('pedido_id', $pedido->id)->where('estado', EstadoIntentoPago::Completado)->count())->toBe(1)
        ->and(RegistroAuditoria::query()->where('accion', 'expirar_intento_pago')->count())->toBe(1);

    // El banco autoriza tarde el primer cargo: el dinero entró, se registra y queda señalado como duplicado.
    app(PasarelaPagos::class)->capturarCargo((string) $con3ds->id_cargo_pasarela);
    app(ConfirmarIntentoPago::class)->ejecutar($con3ds->fresh());

    expect(Pago::query()->where('pedido_id', $pedido->id)->count())->toBe(2)
        ->and(RegistroAuditoria::query()->where('accion', 'cobro_duplicado')->count())->toBe(1)
        ->and(EventoPedido::query()->where('pedido_id', $pedido->id)->where('descripcion', 'like', 'Cobro duplicado%')->count())->toBe(1);
});

test('a live payment reference is reused and an attempt being created blocks a second one', function () {
    $pedido = pedidoPorPagar();

    $this->post(route('tienda.pagos.store', $pedido->id), ['metodo' => 'spei'])->assertSessionHasNoErrors();
    $this->post(route('tienda.pagos.store', $pedido->id), ['metodo' => 'tienda'])->assertSessionHasNoErrors();

    expect(IntentoPago::query()->where('pedido_id', $pedido->id)->count())->toBe(1);

    // Un intento sin cargo todavía (otra solicitud a medio crear) impide abrir otro.
    $otro = pedidoPorPagar();
    IntentoPago::query()->forceCreate([
        'uuid' => $uuid = (string) Str::uuid(), 'pedido_id' => $otro->id, 'pasarela' => app(PasarelaPagos::class)->nombre(), 'metodo' => 'spei',
        'orden_id_pasarela' => 'KL-'.$uuid, 'estado' => EstadoIntentoPago::Pendiente, 'monto_centavos' => $otro->total_centavos, 'moneda' => 'MXN', 'usa_3ds' => false,
    ]);

    $this->post(route('tienda.pagos.store', $otro->id), ['metodo' => 'spei'])
        ->assertSessionHasErrors(['pago' => 'Ya estamos procesando un pago de este pedido. Espera unos segundos y revisa el estado antes de intentar otra vez.']);

    expect(IntentoPago::query()->where('pedido_id', $otro->id)->count())->toBe(1);
});
