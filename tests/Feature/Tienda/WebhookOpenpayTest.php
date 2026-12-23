<?php

use App\Enums\EstadoIntentoPago;
use App\Enums\EstadoPedido;
use App\Enums\EstadoProcesamientoEvento;
use App\Enums\MetodoIntentoPago;
use App\Enums\PasarelaPago;
use App\Models\ConfiguracionPasarela;
use App\Models\EventoPasarela;
use App\Models\IntentoPago;
use App\Models\Pago;
use App\Models\Pedido;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;

require_once __DIR__.'/AyudasCompra.php';

/*
| Webhook de Openpay con el adaptador real (Http::fake): autenticación, idempotencia y confirmación consultando
| el cargo al API.
*/

beforeEach(function () {
    Http::preventStrayRequests();
    config([
        'pagos.pasarela' => 'openpay',
        'pagos.openpay.merchant_id' => 'mprueba',
        'pagos.openpay.llave_privada' => 'sk_prueba',
        'pagos.openpay.llave_publica' => 'pk_prueba',
        'pagos.openpay.webhook_usuario' => 'openpay',
        'pagos.openpay.webhook_password' => 'una-contrasena-larga-de-webhook',
    ]);
    pasarelaLista();
});

/**
 * Pedido de la tienda con un intento de Openpay pendiente (referencia en tienda) de 150.00 MXN.
 */
function intentoOpenpayPendiente(): IntentoPago
{
    $usuario = comprador();
    $variante = varianteEnVenta(15000, '3');
    $metodo = recogerEnTienda();
    test()->actingAs($usuario)->post(route('tienda.carrito.lineas.store'), ['variante_id' => $variante->id, 'cantidad' => 1]);
    test()->post(route('tienda.checkout.store'), ['telefono' => '5512345678', 'metodo_envio_id' => $metodo->id, 'acepta_terminos' => true])->assertSessionHasNoErrors();
    $pedido = Pedido::query()->sole();
    $uuid = (string) Str::uuid();

    return IntentoPago::query()->forceCreate([
        'uuid' => $uuid,
        'pedido_id' => $pedido->id,
        'pasarela' => PasarelaPago::Openpay,
        'metodo' => MetodoIntentoPago::Tienda,
        'orden_id_pasarela' => 'KL-'.$uuid,
        'id_cargo_pasarela' => 'trxyz',
        'estado' => EstadoIntentoPago::Pendiente,
        'monto_centavos' => 15000,
        'moneda' => 'MXN',
        'usa_3ds' => false,
    ]);
}

/**
 * @return array<string, mixed>
 */
function eventoCargo(string $tipo, string $estado, string $fecha = '2026-12-22T10:00:00-06:00'): array
{
    return ['type' => $tipo, 'event_date' => $fecha, 'transaction' => ['id' => 'trxyz', 'status' => $estado, 'amount' => 999999, 'method' => 'store']];
}

function enviarWebhook(array $carga, string $usuario = 'openpay', string $password = 'una-contrasena-larga-de-webhook'): TestResponse
{
    return test()->withHeaders(['Authorization' => 'Basic '.base64_encode("{$usuario}:{$password}")])
        ->postJson(route('tienda.webhooks.openpay'), $carga);
}

test('invalid basic auth is rejected with 401 and nothing is stored', function () {
    enviarWebhook(eventoCargo('charge.succeeded', 'completed'), password: 'incorrecta')->assertUnauthorized();
    test()->postJson(route('tienda.webhooks.openpay'), eventoCargo('charge.succeeded', 'completed'))->assertUnauthorized();

    expect(EventoPasarela::query()->count())->toBe(0);
});

test('the verification event stores its code for the openpay panel', function () {
    enviarWebhook(['type' => 'verification', 'verification_code' => 'ABC123', 'id' => 'whk'])->assertOk();

    expect(ConfiguracionPasarela::vigente()->codigo_verificacion_webhook)->toBe('ABC123');
});

test('a completed charge is confirmed by querying the api, never trusting the body, and duplicates are ignored', function () {
    $intento = intentoOpenpayPendiente();
    Http::fake(['sandbox-api.openpay.mx/v1/mprueba/charges/trxyz' => Http::response(['id' => 'trxyz', 'order_id' => $intento->orden_id_pasarela, 'status' => 'completed', 'amount' => 150.00, 'currency' => 'MXN'])]);

    enviarWebhook(eventoCargo('charge.succeeded', 'completed'))->assertOk();
    enviarWebhook(eventoCargo('charge.succeeded', 'completed'))->assertOk();

    Http::assertSentCount(1);
    expect(EventoPasarela::query()->sole()->estado_procesamiento)->toBe(EstadoProcesamientoEvento::Procesado)
        ->and($intento->refresh()->estado)->toBe(EstadoIntentoPago::Completado)
        ->and(Pago::query()->where('intento_pago_id', $intento->id)->sole()->monto_centavos)->toBe(15000)
        ->and($intento->pedido->estado)->toBe(EstadoPedido::Confirmado);
});

test('a charge whose amount does not match is not applied and the event stays in error', function () {
    $intento = intentoOpenpayPendiente();
    Http::fake(['*' => Http::response(['id' => 'trxyz', 'order_id' => $intento->orden_id_pasarela, 'status' => 'completed', 'amount' => 1.00, 'currency' => 'MXN'])]);

    enviarWebhook(eventoCargo('charge.succeeded', 'completed'))->assertOk();

    $evento = EventoPasarela::query()->sole();
    expect($evento->estado_procesamiento)->toBe(EstadoProcesamientoEvento::Error)
        ->and($evento->error)->toContain('monto')
        ->and($intento->refresh()->estado)->toBe(EstadoIntentoPago::Pendiente)
        ->and(Pago::query()->count())->toBe(0);
});

test('a different order id is a discrepancy as well', function () {
    $intento = intentoOpenpayPendiente();
    Http::fake(['*' => Http::response(['id' => 'trxyz', 'order_id' => 'KL-otro', 'status' => 'completed', 'amount' => 150.00, 'currency' => 'MXN'])]);

    enviarWebhook(eventoCargo('charge.succeeded', 'completed'))->assertOk();

    expect(EventoPasarela::query()->sole()->error)->toContain('order_id')
        ->and($intento->refresh()->estado)->toBe(EstadoIntentoPago::Pendiente);
});

test('only a completed charge pays even if the event claims otherwise', function () {
    $intento = intentoOpenpayPendiente();
    Http::fake(['*' => Http::response(['id' => 'trxyz', 'order_id' => $intento->orden_id_pasarela, 'status' => 'in_progress', 'amount' => 150.00, 'currency' => 'MXN'])]);

    enviarWebhook(eventoCargo('charge.succeeded', 'completed'))->assertOk();

    expect($intento->refresh()->estado)->toBe(EstadoIntentoPago::Pendiente)
        ->and(Pago::query()->count())->toBe(0)
        ->and($intento->pedido->estado)->toBe(EstadoPedido::Borrador);
});

test('the reconciliation command applies payments whose webhook was lost', function () {
    $intento = intentoOpenpayPendiente();
    Http::fake(['*' => Http::response(['id' => 'trxyz', 'order_id' => $intento->orden_id_pasarela, 'status' => 'completed', 'amount' => 150.00, 'currency' => 'MXN'])]);

    $this->artisan('krea:conciliar-pagos')->expectsOutputToContain('completados: 1')->assertSuccessful();

    expect($intento->refresh()->estado)->toBe(EstadoIntentoPago::Completado)
        ->and(Pago::query()->where('intento_pago_id', $intento->id)->count())->toBe(1);
});

test('unknown events and events without a local attempt are acknowledged and ignored', function () {
    Http::fake();
    enviarWebhook(['type' => 'payout.created', 'event_date' => '2026-12-22T10:00:00-06:00'])->assertOk();
    enviarWebhook(['type' => 'charge.succeeded', 'event_date' => '2026-12-22T11:00:00-06:00', 'transaction' => ['id' => 'trdesconocido', 'status' => 'completed']])->assertOk();

    expect(EventoPasarela::query()->pluck('estado_procesamiento')->all())->toBe([EstadoProcesamientoEvento::Ignorado, EstadoProcesamientoEvento::Ignorado]);
    Http::assertNothingSent();
});
