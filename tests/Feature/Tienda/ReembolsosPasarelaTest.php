<?php

use App\Actions\Comercial\CrearNotaCredito;
use App\Actions\Comercial\EntregarPedido;
use App\Actions\Finanzas\RegistrarReembolso;
use App\Actions\Tienda\ReembolsarPagoEnPasarela;
use App\Enums\EstadoProcesamientoEvento;
use App\Enums\EstadoReembolso;
use App\Enums\MotivoNotaCredito;
use App\Enums\MotivoReembolso;
use App\Jobs\ProcesarEventoPasarela;
use App\Models\DocumentoSaldo;
use App\Models\EventoPasarela;
use App\Models\IntentoPago;
use App\Models\Pago;
use App\Models\Pedido;
use App\Models\Reembolso;
use App\Models\RegistroAuditoria;
use App\Models\User;
use App\Services\Pagos\ErrorPasarela;
use App\Services\Pagos\PasarelaPagos;
use App\Services\Pagos\ResultadoCargo;
use App\Services\Pagos\ResultadoReembolso;
use App\Services\Pagos\SimuladorPasarela;
use App\Services\Pagos\SolicitudCargoReferencia;
use App\Services\Pagos\SolicitudCargoTarjeta;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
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

    $this->actingAs($finanzas)->post(route('admin.tienda.intentos.reembolsar', $intento), solicitudReembolso())->assertSessionHasNoErrors();

    $reembolso = Reembolso::query()->sole();

    expect($reembolso->intento_pago_id)->toBe($intento->id)
        ->and($reembolso->id_reembolso_pasarela)->toStartWith('simref')
        ->and($reembolso->estado)->toBe(EstadoReembolso::Procesado)
        ->and($reembolso->pago_origen_id)->toBe(Pago::query()->where('intento_pago_id', $intento->id)->sole()->id);

    // Un segundo reembolso del mismo cargo se rechaza antes de llamar a la pasarela.
    $this->post(route('admin.tienda.intentos.reembolsar', $intento), solicitudReembolso(100))->assertSessionHasErrors('pago');

    expect(Reembolso::query()->count())->toBe(1);
});

test('refunding in the gateway requires the refund permission', function () {
    $intento = intentoPagadoConTarjeta();

    $this->actingAs(User::factory()->conRol('ventas')->create())->post(route('admin.tienda.intentos.reembolsar', $intento), solicitudReembolso())->assertForbidden();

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

/**
 * Espía sobre el simulador: cuenta reembolsos enviados, puede fallar o ejecutar algo justo después de que la pasarela
 * confirma (para simular un registro local que falla con el dinero ya fuera).
 */
final class PasarelaEspiaReembolsos implements PasarelaPagos
{
    public int $reembolsos = 0;

    public ?ErrorPasarela $error = null;

    public ?Closure $despuesDeReembolsar = null;

    public function __construct(private readonly SimuladorPasarela $real) {}

    public function crearCargoTarjeta(SolicitudCargoTarjeta $solicitud): ResultadoCargo
    {
        return $this->real->crearCargoTarjeta($solicitud);
    }

    public function crearCargoTienda(SolicitudCargoReferencia $solicitud): ResultadoCargo
    {
        return $this->real->crearCargoTienda($solicitud);
    }

    public function crearCargoSpei(SolicitudCargoReferencia $solicitud): ResultadoCargo
    {
        return $this->real->crearCargoSpei($solicitud);
    }

    public function obtenerCargo(string $idCargoPasarela): ResultadoCargo
    {
        return $this->real->obtenerCargo($idCargoPasarela);
    }

    public function buscarCargoPorOrden(string $ordenId): ?ResultadoCargo
    {
        return $this->real->buscarCargoPorOrden($ordenId);
    }

    public function capturarCargo(string $idCargoPasarela, ?int $montoCentavos = null): ResultadoCargo
    {
        return $this->real->capturarCargo($idCargoPasarela, $montoCentavos);
    }

    public function reembolsarCargo(string $idCargoPasarela, ?int $montoCentavos, string $motivo): ResultadoReembolso
    {
        $this->reembolsos++;

        if ($this->error !== null) {
            throw $this->error;
        }

        $resultado = $this->real->reembolsarCargo($idCargoPasarela, $montoCentavos, $motivo);

        if ($this->despuesDeReembolsar !== null) {
            ($this->despuesDeReembolsar)();
        }

        return $resultado;
    }

    public function nombre(): string
    {
        return $this->real->nombre();
    }

    public function disponible(): bool
    {
        return $this->real->disponible();
    }
}

function espiarPasarela(): PasarelaEspiaReembolsos
{
    $espia = new PasarelaEspiaReembolsos(app(SimuladorPasarela::class));
    app()->instance(PasarelaPagos::class, $espia);

    return $espia;
}

/**
 * @param  array<string, mixed>  $extra
 * @return array<string, mixed>
 */
function solicitudReembolso(int $monto = 15000, array $extra = []): array
{
    return ['monto_centavos' => $monto, 'motivo' => MotivoReembolso::Cancelacion->value, 'descripcion' => 'Cliente canceló', 'clave_idempotencia' => (string) Str::uuid(), ...$extra];
}

test('a refund whose advance was already applied to the sale is rejected before calling the gateway and needs the credit note', function () {
    $intento = intentoPagadoConTarjeta();
    $finanzas = User::factory()->conRol('finanzas')->create();
    $venta = app(EntregarPedido::class)->ejecutar($intento->pedido, $finanzas, 'total');
    $espia = espiarPasarela();

    $this->actingAs($finanzas)->post(route('admin.tienda.intentos.reembolsar', $intento), solicitudReembolso())
        ->assertSessionHasErrors('monto');

    expect($espia->reembolsos)->toBe(0)
        ->and(Reembolso::query()->count())->toBe(0);

    $nota = app(CrearNotaCredito::class)->ejecutar($venta, MotivoNotaCredito::Devolucion, [['linea_venta_id' => $venta->lineas()->where('concepto', 'producto')->sole()->id, 'cantidad' => '1', 'revendible' => true]], $finanzas, 'devolucion');

    $this->post(route('admin.tienda.intentos.reembolsar', $intento), solicitudReembolso($nota->total_centavos, ['nota_credito_id' => $nota->id]))
        ->assertSessionHasNoErrors();

    $reembolso = Reembolso::query()->sole();

    expect($espia->reembolsos)->toBe(1)
        ->and($reembolso->estado)->toBe(EstadoReembolso::Procesado)
        ->and($reembolso->nota_credito_id)->toBe($nota->id)
        ->and(DocumentoSaldo::query()->where('origen_type', $nota->getMorphClass())->where('origen_id', $nota->id)->sole()->saldo_centavos)->toBe(0);
});

test('a credit note of another sale cannot be settled with a gateway charge', function () {
    $intento = intentoPagadoConTarjeta();
    $otro = intentoPagadoConTarjeta();
    $finanzas = User::factory()->conRol('finanzas')->create();
    $ventaAjena = app(EntregarPedido::class)->ejecutar($otro->pedido, $finanzas, 'total');
    $notaAjena = app(CrearNotaCredito::class)->ejecutar($ventaAjena, MotivoNotaCredito::Bonificacion, [['linea_venta_id' => $ventaAjena->lineas()->first()->id, 'total_centavos' => 1000]], $finanzas, 'bonificacion');
    $espia = espiarPasarela();

    $this->actingAs($finanzas)->post(route('admin.tienda.intentos.reembolsar', $intento), solicitudReembolso(1000, ['nota_credito_id' => $notaAjena->id]))
        ->assertSessionHasErrors('nota_credito_id');

    expect($espia->reembolsos)->toBe(0)->and(Reembolso::query()->count())->toBe(0);
});

test('when the gateway refunds but the local record fails the refund stays pending with its gateway id and is completed without refunding again', function () {
    $intento = intentoPagadoConTarjeta();
    $pago = Pago::query()->where('intento_pago_id', $intento->id)->sole();
    $finanzas = User::factory()->conRol('finanzas')->create();
    $espia = espiarPasarela();
    // Justo después de que la pasarela confirma, el anticipo deja de estar disponible (p. ej. se aplicó a una venta).
    $espia->despuesDeReembolsar = fn () => DB::table('pagos')->where('id', $pago->id)->update(['saldo_no_aplicado_centavos' => 0]);

    $this->actingAs($finanzas)->post(route('admin.tienda.intentos.reembolsar', $intento), solicitudReembolso())
        ->assertSessionHasErrors(['monto_centavos' => __('La pasarela aplicó el reembolso #:id, pero no se pudo registrar: El reembolso excede el anticipo disponible del cobro. Si la venta ya se reconoció, emite primero una nota de crédito por el mismo importe. Quedó pendiente; complétalo desde Pagos en línea cuando se corrija.', ['id' => Reembolso::query()->value('id')])]);

    $pendiente = Reembolso::query()->sole();

    expect($pendiente->estado)->toBe(EstadoReembolso::Solicitado)
        ->and($pendiente->pago_salida_id)->toBeNull()
        ->and($pendiente->id_reembolso_pasarela)->toStartWith('simref')
        ->and(RegistroAuditoria::query()->where('accion', 'reembolso_pendiente_registro')->count())->toBe(1);

    // Una nueva solicitud no vuelve a la pasarela: completa el pendiente (y aquí sigue sin anticipo).
    $this->post(route('admin.tienda.intentos.reembolsar', $intento), solicitudReembolso())->assertSessionHasErrors('monto_centavos');
    expect($espia->reembolsos)->toBe(1);

    DB::table('pagos')->where('id', $pago->id)->update(['saldo_no_aplicado_centavos' => 15000]);
    $espia->despuesDeReembolsar = null;

    $this->post(route('admin.tienda.intentos.reembolsos.completar', $intento))->assertSessionHasNoErrors();

    expect($pendiente->fresh()->estado)->toBe(EstadoReembolso::Procesado)
        ->and($pendiente->fresh()->pago_salida_id)->not->toBeNull()
        ->and($pago->fresh()->saldo_no_aplicado_centavos)->toBe(0)
        ->and($espia->reembolsos)->toBe(1);
});

test('a repeated request with the same key and a concurrent second request never reach the gateway twice', function () {
    $intento = intentoPagadoConTarjeta();
    $finanzas = User::factory()->conRol('finanzas')->create();
    $espia = espiarPasarela();
    $solicitud = solicitudReembolso();

    $this->actingAs($finanzas)->post(route('admin.tienda.intentos.reembolsar', $intento), $solicitud)->assertSessionHasNoErrors();
    $this->post(route('admin.tienda.intentos.reembolsar', $intento), $solicitud)->assertSessionHasNoErrors();

    expect($espia->reembolsos)->toBe(1)->and(Reembolso::query()->count())->toBe(1);

    // Otra solicitud mientras una sigue en curso (reservada sin respuesta) se rechaza sin llamar.
    $otro = intentoPagadoConTarjeta();
    $espia->error = new ErrorPasarela('Tiempo agotado', recuperable: true);
    $this->actingAs($finanzas)->post(route('admin.tienda.intentos.reembolsar', $otro), solicitudReembolso())->assertSessionHasErrors('monto_centavos');
    $espia->error = null;
    $this->post(route('admin.tienda.intentos.reembolsar', $otro), solicitudReembolso())
        ->assertSessionHasErrors(['monto_centavos' => 'Ya hay un reembolso de este cargo en proceso. Espera unos minutos y vuelve a consultar: no se enviará otro a la pasarela.']);

    expect($espia->reembolsos)->toBe(2);

    // Pasado el tiempo en curso se consulta el cargo: la pasarela no lo reembolsó, así que el pendiente falla.
    $this->travel(ReembolsarPagoEnPasarela::MINUTOS_EN_PROCESO + 1)->minutes();
    $this->post(route('admin.tienda.intentos.reembolsar', $otro), solicitudReembolso())->assertSessionHasErrors('monto_centavos');
    $this->post(route('admin.tienda.intentos.reembolsar', $otro), solicitudReembolso())->assertSessionHasNoErrors();

    expect($espia->reembolsos)->toBe(3)
        ->and(Reembolso::query()->where('estado', EstadoReembolso::Fallido)->count())->toBe(1)
        ->and(Reembolso::query()->where('estado', EstadoReembolso::Procesado)->count())->toBe(2);
});

test('a definitive gateway rejection marks the refund as failed and allows a new request', function () {
    $intento = intentoPagadoConTarjeta();
    $finanzas = User::factory()->conRol('finanzas')->create();
    $espia = espiarPasarela();
    $espia->error = new ErrorPasarela('Rechazado', codigoError: '1001', codigoHttp: 400);

    $this->actingAs($finanzas)->post(route('admin.tienda.intentos.reembolsar', $intento), solicitudReembolso())
        ->assertSessionHasErrors(['monto_centavos' => 'La pasarela no aplicó el reembolso (código 1001).']);

    expect(Reembolso::query()->sole()->estado)->toBe(EstadoReembolso::Fallido);

    $espia->error = null;
    $this->post(route('admin.tienda.intentos.reembolsar', $intento), solicitudReembolso())->assertSessionHasNoErrors();

    expect(Reembolso::query()->where('estado', EstadoReembolso::Procesado)->count())->toBe(1);
});

test('the refunded charge webhook completes a refund whose local record was pending', function () {
    $intento = intentoPagadoConTarjeta();
    $pago = Pago::query()->where('intento_pago_id', $intento->id)->sole();
    $finanzas = User::factory()->conRol('finanzas')->create();
    $espia = espiarPasarela();
    $espia->despuesDeReembolsar = fn () => DB::table('pagos')->where('id', $pago->id)->update(['saldo_no_aplicado_centavos' => 0]);
    $this->actingAs($finanzas)->post(route('admin.tienda.intentos.reembolsar', $intento), solicitudReembolso())->assertSessionHasErrors('monto_centavos');
    DB::table('pagos')->where('id', $pago->id)->update(['saldo_no_aplicado_centavos' => 15000]);

    $evento = EventoPasarela::query()->forceCreate([
        'pasarela' => $intento->pasarela->value,
        'clave_idempotencia' => hash('sha256', 'refund-'.$intento->id),
        'tipo' => 'charge.refunded',
        'id_cargo_pasarela' => $intento->id_cargo_pasarela,
        'carga_util' => ['type' => 'charge.refunded', 'transaction' => ['id' => $intento->id_cargo_pasarela, 'order_id' => $intento->orden_id_pasarela]],
        'estado_procesamiento' => EstadoProcesamientoEvento::Pendiente,
    ]);
    ProcesarEventoPasarela::dispatchSync($evento->id);

    expect($evento->fresh()->estado_procesamiento)->toBe(EstadoProcesamientoEvento::Procesado)
        ->and(Reembolso::query()->sole()->estado)->toBe(EstadoReembolso::Procesado);
});
