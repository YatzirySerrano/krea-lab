<?php

use App\Enums\EstadoCargoPasarela;
use App\Models\ConfiguracionPasarela;
use App\Services\Pagos\DatosClientePasarela;
use App\Services\Pagos\ErrorPasarela;
use App\Services\Pagos\Openpay\OpenpayPasarela;
use App\Services\Pagos\SolicitudCargoReferencia;
use App\Services\Pagos\SolicitudCargoTarjeta;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

/*
| Adaptador de Openpay con el cliente HTTP de Laravel (sin SDK). Ninguna prueba sale a la red: Http::fake.
*/

beforeEach(function () {
    Http::preventStrayRequests();
    config([
        'pagos.openpay.merchant_id' => 'mzdtln0bmtms6o3kck8f',
        'pagos.openpay.llave_privada' => 'sk_prueba_privada',
        'pagos.openpay.llave_publica' => 'pk_prueba_publica',
    ]);
});

function adaptadorOpenpay(): OpenpayPasarela
{
    return new OpenpayPasarela(ConfiguracionPasarela::vigente(), '203.0.113.7');
}

test('card charge sends the exact request with basic auth, client IP and the amount in pesos', function () {
    Http::fake(['sandbox-api.openpay.mx/*' => Http::response('{"id":"tr123","order_id":"KL-1","status":"completed","amount":1234.50,"currency":"MXN","method":"card"}', 200)]);

    $cargo = adaptadorOpenpay()->crearCargoTarjeta(new SolicitudCargoTarjeta(
        ordenId: 'KL-1',
        montoCentavos: 123450,
        descripcion: 'Pedido PED-1',
        tokenId: 'tok_abc',
        idSesionDispositivo: str_repeat('d', 32),
        cliente: DatosClientePasarela::desdeNombreCompleto('Ana López Ruiz', 'ana@example.com', '55 1234 5678'),
        ipCliente: '198.51.100.4',
        usar3ds: false,
        urlRegreso: 'https://tienda.test/regreso',
    ));

    Http::assertSent(function (Request $request): bool {
        return $request->method() === 'POST'
            && $request->url() === 'https://sandbox-api.openpay.mx/v1/mzdtln0bmtms6o3kck8f/charges'
            && $request->header('Authorization')[0] === 'Basic '.base64_encode('sk_prueba_privada:')
            && $request->header('X-Forwarded-For')[0] === '198.51.100.4'
            && str_contains($request->body(), '"amount":1234.50,')
            && $request['method'] === 'card'
            && $request['source_id'] === 'tok_abc'
            && $request['currency'] === 'MXN'
            && $request['order_id'] === 'KL-1'
            && $request['device_session_id'] === str_repeat('d', 32)
            && $request['customer'] === ['name' => 'Ana', 'last_name' => 'López Ruiz', 'email' => 'ana@example.com', 'phone_number' => '5512345678']
            && ! isset($request['use_3d_secure']);
    });

    expect($cargo->estado)->toBe(EstadoCargoPasarela::Completado)
        ->and($cargo->montoCentavos)->toBe(123450)
        ->and($cargo->ordenId)->toBe('KL-1');
});

test('3d secure requests send the return url and expose the bank url', function () {
    Http::fake(['*' => Http::response(['id' => 'tr9', 'order_id' => 'KL-2', 'status' => 'charge_pending', 'amount' => 10, 'currency' => 'MXN', 'payment_method' => ['type' => 'redirect', 'url' => 'https://sandbox-api.openpay.mx/3ds/x']])]);

    $cargo = adaptadorOpenpay()->crearCargoTarjeta(new SolicitudCargoTarjeta('KL-2', 1000, 'Pedido', 'tok', str_repeat('a', 32), DatosClientePasarela::desdeNombreCompleto('Ana', 'a@example.com', null), '198.51.100.4', true, 'https://tienda.test/regreso'));

    Http::assertSent(fn (Request $request): bool => $request['use_3d_secure'] === true && $request['redirect_url'] === 'https://tienda.test/regreso' && str_contains($request->body(), '"amount":10.00,'));
    expect($cargo->estado)->toBe(EstadoCargoPasarela::PendienteCargo)
        ->and($cargo->urlRedireccion3ds)->toBe('https://sandbox-api.openpay.mx/3ds/x')
        ->and($cargo->montoCentavos)->toBe(1000);
});

test('store and spei charges send their method and due date and return the reference', function () {
    Http::fakeSequence()
        ->push(['id' => 'trS', 'order_id' => 'KL-3', 'status' => 'in_progress', 'amount' => 299.9, 'currency' => 'MXN', 'payment_method' => ['type' => 'store', 'reference' => '1010101', 'barcode_url' => 'https://sandbox-api.openpay.mx/barcode/1010101']])
        ->push(['id' => 'trB', 'order_id' => 'KL-4', 'status' => 'in_progress', 'amount' => 299.9, 'currency' => 'MXN', 'payment_method' => ['type' => 'bank_transfer', 'clabe' => '000000000000000001', 'agreement' => '1411217', 'name' => 'REF123', 'bank' => 'BBVA']]);

    $vence = CarbonImmutable::parse('2026-12-24 18:00:00', 'UTC');
    $cliente = DatosClientePasarela::desdeNombreCompleto('Ana', 'a@example.com', null);
    $tienda = adaptadorOpenpay()->crearCargoTienda(new SolicitudCargoReferencia('KL-3', 29990, 'Pedido', $cliente, '198.51.100.4', $vence));
    $spei = adaptadorOpenpay()->crearCargoSpei(new SolicitudCargoReferencia('KL-4', 29990, 'Pedido', $cliente, '198.51.100.4', $vence));

    $enviadas = Http::recorded();
    expect($enviadas[0][0]['method'])->toBe('store')
        ->and($enviadas[0][0]['due_date'])->toBe('2026-12-24T18:00:00')
        ->and($enviadas[0][0]->body())->toContain('"amount":299.90,')
        ->and($enviadas[1][0]['method'])->toBe('bank_account')
        ->and($tienda->montoCentavos)->toBe(29990)
        ->and($tienda->referenciaPago())->toBe(['referencia' => '1010101', 'url_codigo_barras' => 'https://sandbox-api.openpay.mx/barcode/1010101'])
        ->and($spei->referenciaPago())->toBe(['clabe' => '000000000000000001', 'convenio_cie' => '1411217', 'referencia_spei' => 'REF123', 'banco' => 'BBVA']);
});

test('api errors carry the openpay code and request id without leaking credentials', function () {
    Http::fake(['*' => Http::response(['category' => 'gateway', 'error_code' => 3001, 'description' => 'The card was declined', 'request_id' => 'req-77', 'http_code' => 402], 402)]);

    try {
        adaptadorOpenpay()->obtenerCargo('tr1');
        $this->fail('Se esperaba ErrorPasarela');
    } catch (ErrorPasarela $error) {
        expect($error->codigoError)->toBe('3001')
            ->and($error->idPeticion)->toBe('req-77')
            ->and($error->recuperable)->toBeFalse()
            ->and($error->getMessage())->not->toContain('sk_prueba');
    }
});

test('the charge is looked up by order id for recovery after a timeout', function () {
    Http::fake(['*' => Http::response([['id' => 'tr5', 'order_id' => 'KL-5', 'status' => 'completed', 'amount' => 50, 'currency' => 'MXN']])]);

    $cargo = adaptadorOpenpay()->buscarCargoPorOrden('KL-5');

    Http::assertSent(fn (Request $request): bool => $request->method() === 'GET' && str_contains($request->url(), '/charges?order_id=KL-5'));
    expect($cargo?->idCargoPasarela)->toBe('tr5')->and($cargo?->montoCentavos)->toBe(5000);
});

test('without credentials the adapter refuses to call the api', function () {
    config(['pagos.openpay.llave_privada' => null]);
    Http::fake();

    expect(fn () => adaptadorOpenpay()->obtenerCargo('tr1'))->toThrow(ErrorPasarela::class);
    Http::assertNothingSent();
});
