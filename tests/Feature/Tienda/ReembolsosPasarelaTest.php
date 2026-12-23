<?php

use App\Actions\Finanzas\RegistrarReembolso;
use App\Enums\EstadoReembolso;
use App\Enums\MotivoReembolso;
use App\Models\IntentoPago;
use App\Models\Pago;
use App\Models\Pedido;
use App\Models\Reembolso;
use App\Models\User;
use App\Services\Pagos\SimuladorPasarela;
use Illuminate\Validation\ValidationException;

require_once __DIR__.'/AyudasCompra.php';

beforeEach(function () {
    pasarelaLista();
});

function intentoPagadoConTarjeta(): IntentoPago
{
    test()->actingAs(comprador())->post(route('tienda.carrito.lineas.store'), ['variante_id' => varianteEnVenta(15000, '3')->id, 'cantidad' => 1])->assertSessionHasNoErrors();
    test()->post(route('tienda.checkout.store'), ['telefono' => '5512345678', 'metodo_envio_id' => recogerEnTienda()->id, 'acepta_terminos' => true])->assertSessionHasNoErrors();
    $pedido = Pedido::query()->latest('id')->firstOrFail();
    test()->post(route('tienda.pagos.store', $pedido->id), ['metodo' => 'tarjeta', 'token_id' => SimuladorPasarela::TOKEN_APROBADA, 'device_session_id' => str_repeat('0', 32)]);

    return IntentoPago::query()->where('pedido_id', $pedido->id)->sole();
}

test('the erp refunds a card charge in the gateway and records the attempt and the gateway refund id', function () {
    $intento = intentoPagadoConTarjeta();
    $finanzas = User::factory()->conRol('finanzas')->create();

    $this->actingAs($finanzas)->post(route('admin.tienda.intentos.reembolsar', $intento), [
        'monto_centavos' => 15000, 'motivo' => MotivoReembolso::Cancelacion->value, 'descripcion' => 'Cliente canceló',
    ])->assertSessionHasNoErrors();

    $reembolso = Reembolso::query()->sole();

    expect($reembolso->intento_pago_id)->toBe($intento->id)
        ->and($reembolso->id_reembolso_pasarela)->toStartWith('simref')
        ->and($reembolso->estado)->toBe(EstadoReembolso::Procesado)
        ->and($reembolso->pago_origen_id)->toBe(Pago::query()->where('intento_pago_id', $intento->id)->sole()->id);

    // Un segundo reembolso del mismo cargo se rechaza antes de llamar a la pasarela.
    $this->post(route('admin.tienda.intentos.reembolsar', $intento), [
        'monto_centavos' => 100, 'motivo' => MotivoReembolso::Cancelacion->value, 'descripcion' => 'Otra vez',
    ])->assertSessionHasErrors('monto');

    expect(Reembolso::query()->count())->toBe(1);
});

test('refunding in the gateway requires the refund permission', function () {
    $intento = intentoPagadoConTarjeta();

    $this->actingAs(User::factory()->conRol('ventas')->create())->post(route('admin.tienda.intentos.reembolsar', $intento), [
        'monto_centavos' => 15000, 'motivo' => MotivoReembolso::Cancelacion->value, 'descripcion' => 'Sin permiso',
    ])->assertForbidden();

    expect(Reembolso::query()->count())->toBe(0);
});

test('a refund is idempotent by gateway refund id and rejects an attempt that is not the charge of the payment', function () {
    $intento = intentoPagadoConTarjeta();
    $otro = intentoPagadoConTarjeta();
    $pago = Pago::query()->where('intento_pago_id', $intento->id)->sole();
    $finanzas = User::factory()->conRol('finanzas')->create();
    $registrar = app(RegistrarReembolso::class);

    expect(fn () => $registrar->ejecutar($pago, 15000, MotivoReembolso::Cancelacion, $finanzas, 'r-1', idReembolsoPasarela: 'tr-1', intentoPago: $otro))
        ->toThrow(ValidationException::class);

    $primero = $registrar->ejecutar($pago, 15000, MotivoReembolso::Cancelacion, $finanzas, 'r-1', idReembolsoPasarela: 'tr-1', intentoPago: $intento);
    $repetido = $registrar->ejecutar($pago, 15000, MotivoReembolso::Cancelacion, $finanzas, 'r-2', idReembolsoPasarela: 'tr-1', intentoPago: $intento);

    expect($repetido->id)->toBe($primero->id)
        ->and($primero->intento_pago_id)->toBe($intento->id)
        ->and(Reembolso::query()->count())->toBe(1);
});
