<?php

use App\Actions\Comercial\CalcularImportesPedido;
use App\Actions\Comercial\EntregarPedido;
use App\Actions\Comercial\GestionarPedidos;
use App\Actions\Comercial\RegistrarVentaContado;
use App\Actions\Finanzas\AplicarPago;
use App\Actions\Finanzas\CancelarPago;
use App\Actions\Finanzas\GestionarPeriodosFinancieros;
use App\Actions\Finanzas\RegistrarCobroCliente;
use App\Actions\Finanzas\RegistrarGasto;
use App\Actions\Fortify\CreateNewUser;
use App\Enums\CanalPedido;
use App\Enums\ConceptoLinea;
use App\Enums\EstadoEntregaPedido;
use App\Enums\EstadoIntentoPago;
use App\Enums\EstadoPago;
use App\Enums\EstadoPedido;
use App\Enums\MetodoIntentoPago;
use App\Enums\MetodoPago;
use App\Enums\PasarelaPago;
use App\Enums\TipoMovimientoInventario;
use App\Models\CategoriaFinanciera;
use App\Models\Cliente;
use App\Models\DocumentoSaldo;
use App\Models\Impuesto;
use App\Models\IntentoPago;
use App\Models\MovimientoFinanciero;
use App\Models\MovimientoInventario;
use App\Models\Pago;
use App\Models\PeriodoFinanciero;
use App\Models\RegistroAuditoria;
use App\Models\User;
use App\Models\Venta;
use App\Services\Finanzas\IndicadoresFinancieros;
use App\Services\Finanzas\RangoComercial;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\Feature\Finanzas\MundoFinanciero;

beforeEach(function () {
    $this->mundo = MundoFinanciero::crear();
});

afterEach(fn () => Carbon::setTestNow());

/**
 * @return array<string, mixed>
 */
function lineaServicio(int $precio, ?Impuesto $impuesto, bool $incluye = false, string $cantidad = '1'): array
{
    return ['concepto' => ConceptoLinea::Servicio, 'descripcion' => 'Servicio de grabado', 'cantidad' => $cantidad, 'precio_lista_centavos' => $precio, 'precio_incluye_impuestos' => $incluye, 'impuesto' => $impuesto];
}

test('el descuento global se prorratea por residuo mayor y el impuesto se redondea half-up por línea', function () {
    $tasa = Impuesto::factory()->create(['tasa' => '0.025000']);
    $importes = app(CalcularImportesPedido::class)->ejecutar([lineaServicio(333, $tasa), lineaServicio(333, $tasa), lineaServicio(334, $tasa)], 100);

    expect(array_column($importes['lineas'], 'descuento_prorrateado_centavos'))->toBe([33, 33, 34])
        ->and(array_column($importes['lineas'], 'subtotal_centavos'))->toBe([300, 300, 300])
        ->and(array_column($importes['lineas'], 'impuesto_centavos'))->toBe([8, 8, 8])
        ->and($importes['descuento_centavos'])->toBe(100)
        ->and($importes['total_centavos'])->toBe(array_sum(array_column($importes['lineas'], 'total_centavos')))
        ->and($importes['impuesto_centavos'])->toBe(24);

    $mitad = app(CalcularImportesPedido::class)->ejecutar([lineaServicio(20, $tasa)]);
    expect($mitad['impuesto_centavos'])->toBe(1);
});

test('con precio que incluye impuesto el total respeta al centavo el precio mostrado', function () {
    $importes = app(CalcularImportesPedido::class)->ejecutar([lineaServicio(9990, $this->mundo->iva, true, '3')]);

    expect($importes['total_centavos'])->toBe(29970)
        ->and($importes['subtotal_centavos'])->toBe(25836)
        ->and($importes['impuesto_centavos'])->toBe(4134);
});

test('margen y markup usan BCMath con los números de la regla §8', function () {
    expect(IndicadoresFinancieros::margen(10000, 6000))->toBe('0.400000')
        ->and(IndicadoresFinancieros::porcentaje(IndicadoresFinancieros::margen(10000, 6000)))->toBe('40.00')
        ->and(IndicadoresFinancieros::porcentaje(IndicadoresFinancieros::markup(10000, 6000)))->toBe('66.67')
        ->and(IndicadoresFinancieros::precioDesdeMargen(6000, '0.40'))->toBe(10000)
        ->and(IndicadoresFinancieros::precioDesdeMarkup(6000, '0.40'))->toBe(8400)
        ->and(IndicadoresFinancieros::porcentaje(IndicadoresFinancieros::margen(8400, 6000)))->toBe('28.57')
        ->and(IndicadoresFinancieros::porcentaje(IndicadoresFinancieros::margen(9000, 6000)))->toBe('33.33')
        ->and(IndicadoresFinancieros::margen(0, 6000))->toBeNull();
});

test('un cobro a las 23:30 de Ciudad de México cae en ese día comercial', function () {
    $this->mundo->viajar('2026-12-15 05:30:00');
    $pedido = $this->mundo->pedido();
    $this->mundo->cobrar($pedido, 50000, $this->mundo->banco, MetodoPago::Transferencia, 'nocturno');
    $indicadores = app(IndicadoresFinancieros::class);

    expect($indicadores->cobros(RangoComercial::dias('2026-12-14', '2026-12-14')))->toBe(50000)
        ->and($indicadores->cobros(RangoComercial::dias('2026-12-15', '2026-12-15')))->toBe(0);
});

test('un webhook duplicado del mismo intento no crea un segundo cobro', function () {
    $pedido = $this->mundo->pedido();
    $intento = IntentoPago::query()->forceCreate([
        'uuid' => (string) Str::uuid(), 'pedido_id' => $pedido->id, 'pasarela' => PasarelaPago::Simulador, 'metodo' => MetodoIntentoPago::Tarjeta,
        'orden_id_pasarela' => 'orden-1', 'estado' => EstadoIntentoPago::Completado, 'monto_centavos' => 116000, 'moneda' => 'MXN',
    ]);
    $cobrar = fn (string $clave) => app(RegistrarCobroCliente::class)->ejecutar(
        $this->mundo->openpay, MetodoPago::Tarjeta, 116000, CarbonImmutable::now(), $clave, $this->mundo->usuario, $pedido, intentoPago: $intento,
    );

    $primero = $cobrar("openpay:{$intento->uuid}");
    $segundo = $cobrar('openpay:evento-repetido');

    expect($segundo->id)->toBe($primero->id)
        ->and(Pago::query()->count())->toBe(1)
        ->and(MovimientoFinanciero::query()->count())->toBe(1);
});

test('un periodo cerrado rechaza operaciones y reabrirlo exige motivo y queda auditado', function () {
    $this->mundo->viajar('2026-11-20 18:00:00');
    $pago = $this->mundo->cobrar($this->mundo->pedido(), 10000, $this->mundo->banco, MetodoPago::Transferencia, 'noviembre-1');
    $this->mundo->viajar('2026-12-02 18:00:00');
    $periodos = app(GestionarPeriodosFinancieros::class);
    $noviembre = $periodos->cerrar(PeriodoFinanciero::query()->where('mes', 11)->sole(), $this->mundo->usuario);

    expect(fn () => app(RegistrarCobroCliente::class)->ejecutar($this->mundo->banco, MetodoPago::Efectivo, 500, CarbonImmutable::parse('2026-11-25 18:00:00'), 'retroactivo', $this->mundo->usuario))
        ->toThrow(ValidationException::class)
        ->and(fn () => app(RegistrarGasto::class)->ejecutar(CategoriaFinanciera::sistema('gastos_operativos'), 'Luz', CarbonImmutable::parse('2026-11-30 18:00:00'), 1000, 0, $this->mundo->usuario))
        ->toThrow(ValidationException::class)
        ->and(fn () => $periodos->reabrir($noviembre, '  ', $this->mundo->usuario))->toThrow(ValidationException::class);

    $reversa = app(CancelarPago::class)->ejecutar($pago, 'Depósito duplicado', $this->mundo->usuario);

    expect($reversa->periodo->mes)->toBe(11)
        ->and(Pago::query()->whereNotNull('revierte_a_id')->sole()->periodo->mes)->toBe(12);

    $periodos->reabrir($noviembre, 'Factura de proveedor recibida tarde', $this->mundo->usuario);

    expect(RegistroAuditoria::query()->where('accion', 'reabrir_periodo')->sole()->motivo)->toBe('Factura de proveedor recibida tarde');

    app(RegistrarGasto::class)->ejecutar(CategoriaFinanciera::sistema('gastos_operativos'), 'Luz', CarbonImmutable::parse('2026-11-30 18:00:00'), 1000, 0, $this->mundo->usuario);
    $noviembre = $periodos->cerrar($noviembre, $this->mundo->usuario);

    expect($noviembre->eventos()->count())->toBe(3)
        ->and($noviembre->resumen['gastos_operativos'])->toBe(1000);
});

test('los registros financieros no se borran ni cambian importes; cancelar crea una reversa', function () {
    $pago = $this->mundo->cobrar($this->mundo->pedido(), 10000, $this->mundo->banco, MetodoPago::Transferencia, 'inmutable');

    expect(fn () => $pago->forceFill(['monto_centavos' => 1])->save())->toThrow(LogicException::class)
        ->and(fn () => Pago::query()->whereKey($pago->id)->delete())->toThrow(LogicException::class)
        ->and(fn () => $pago->fresh()->delete())->toThrow(LogicException::class)
        ->and(fn () => DB::table('pagos')->where('id', $pago->id)->update(['monto_centavos' => 1]))->toThrow(QueryException::class)
        ->and(fn () => DB::table('pagos')->where('id', $pago->id)->delete())->toThrow(QueryException::class)
        ->and(fn () => DB::table('movimientos_financieros')->update(['monto_centavos' => 5]))->toThrow(QueryException::class)
        ->and(fn () => DB::table('eventos_pedido')->delete())->toThrow(QueryException::class);

    app(CancelarPago::class)->ejecutar($pago, 'Captura errónea', $this->mundo->usuario);
    $reversa = Pago::query()->where('revierte_a_id', $pago->id)->sole();

    expect($pago->fresh()->estado)->toBe(EstadoPago::Cancelado)
        ->and($reversa->monto_centavos)->toBe(10000)
        ->and(MovimientoFinanciero::query()->count())->toBe(2)
        ->and(app(IndicadoresFinancieros::class)->saldoCuenta($this->mundo->banco))->toBe(0)
        ->and(app(IndicadoresFinancieros::class)->anticipos())->toBe(0)
        ->and(fn () => app(CancelarPago::class)->ejecutar($pago->fresh(), 'Otra vez', $this->mundo->usuario))->toThrow(ValidationException::class);
});

test('no se sobreaplica un pago ni un documento', function () {
    $venta = app(RegistrarVentaContado::class)->ejecutar([lineaServicio(10000, null)], $this->mundo->caja, MetodoPago::Efectivo, $this->mundo->usuario, 'ticket-x');
    $documento = $this->mundo->documentoDe($venta);
    $anticipo = $this->mundo->cobrar($this->mundo->pedido(), 5000, $this->mundo->banco, MetodoPago::Transferencia, 'anticipo-x');

    expect(fn () => app(AplicarPago::class)->ejecutar($anticipo, $documento, 1))->toThrow(ValidationException::class);

    $otraVenta = app(RegistrarVentaContado::class)->ejecutar([lineaServicio(20000, null)], $this->mundo->caja, MetodoPago::Efectivo, $this->mundo->usuario, 'ticket-y');
    $cobroCorto = Pago::query()->where('clave_idempotencia', 'contado:ticket-y:cobro')->sole();

    expect(fn () => app(AplicarPago::class)->ejecutar($anticipo, $this->mundo->documentoDe($otraVenta), 5001))->toThrow(ValidationException::class)
        ->and($cobroCorto->saldo_no_aplicado_centavos)->toBe(0)
        ->and(DocumentoSaldo::query()->sum('saldo_centavos'))->toBe(0);
});

test('un cobro mayor al saldo queda como saldo a favor sin sobreaplicar', function () {
    $pedido = $this->mundo->pedido();
    $this->mundo->entregar($pedido);
    $pago = $this->mundo->cobrar($pedido, 120000, $this->mundo->caja, MetodoPago::Efectivo, 'excedente');

    expect($pago->saldo_no_aplicado_centavos)->toBe(4000)
        ->and(app(IndicadoresFinancieros::class)->cuentasPorCobrar())->toBe(0)
        ->and(app(IndicadoresFinancieros::class)->anticipos())->toBe(4000);
});

test('entregas parciales: importes proporcionales, remanente exacto e idempotencia', function () {
    $pedido = app(GestionarPedidos::class)->crear($this->mundo->cliente, CanalPedido::Administrativo, [lineaServicio(10000, $this->mundo->iva, true, '3')], 0, $this->mundo->usuario);
    $pedido = app(GestionarPedidos::class)->confirmar($pedido, $this->mundo->usuario);
    $linea = $pedido->lineas()->sole();
    $entregar = fn (string $clave, string $cantidad) => app(EntregarPedido::class)->ejecutar($pedido, $this->mundo->usuario, $clave, [$linea->id => $cantidad]);

    $primera = $entregar('e1', '1');
    $repetida = $entregar('e1', '1');

    expect($repetida->id)->toBe($primera->id)
        ->and($pedido->fresh()->estado_entrega)->toBe(EstadoEntregaPedido::Parcial)
        ->and(fn () => $entregar('e2', '2.5'))->toThrow(ValidationException::class);

    $segunda = $entregar('e2', '2');

    expect($primera->total_centavos + $segunda->total_centavos)->toBe($linea->total_centavos)
        ->and($primera->subtotal_centavos + $segunda->subtotal_centavos)->toBe($linea->subtotal_centavos)
        ->and($pedido->fresh()->estado)->toBe(EstadoPedido::Completado)
        ->and(fn () => $entregar('e3', '1'))->toThrow(ValidationException::class);
});

test('las máquinas de estado del pedido rechazan transiciones inválidas', function () {
    $pedidos = app(GestionarPedidos::class);
    $borrador = $pedidos->crear($this->mundo->cliente, CanalPedido::Administrativo, [['variante' => $this->mundo->variante, 'cantidad' => '1']], 0, $this->mundo->usuario);

    expect(fn () => $this->mundo->entregar($borrador))->toThrow(ValidationException::class);

    $confirmado = $pedidos->confirmar($borrador, $this->mundo->usuario);
    expect(fn () => $pedidos->confirmar($confirmado, $this->mundo->usuario))->not->toThrow(ValidationException::class);

    $this->mundo->entregar($confirmado);

    expect(fn () => $pedidos->cancelar($confirmado->fresh(), 'Tarde', $this->mundo->usuario))->toThrow(ValidationException::class)
        ->and($confirmado->fresh()->eventos()->count())->toBeGreaterThanOrEqual(3);
});

test('una venta de contado que falla no deja filas parciales', function () {
    $this->mundo->caja->forceFill(['activa' => false])->save();

    expect(fn () => app(RegistrarVentaContado::class)->ejecutar([['variante' => $this->mundo->variante, 'cantidad' => '1']], $this->mundo->caja, MetodoPago::Efectivo, $this->mundo->usuario, 'falla'))
        ->toThrow(ValidationException::class)
        ->and(Venta::query()->count() + DocumentoSaldo::query()->count() + Pago::query()->count())->toBe(0)
        ->and(MovimientoInventario::query()->where('tipo', TipoMovimientoInventario::SalidaVenta)->count())->toBe(0);
});

test('los descuentos requieren autorización', function () {
    $vendedor = User::factory()->conRol('ventas')->create();

    expect(fn () => app(GestionarPedidos::class)->crear($this->mundo->cliente, CanalPedido::Administrativo, [['variante' => $this->mundo->variante, 'cantidad' => '1']], 500, $vendedor))
        ->toThrow(ValidationException::class);
});

test('el registro público crea el cliente ligado a la cuenta', function () {
    $usuario = app(CreateNewUser::class)->create(['name' => 'Ana Pérez', 'email' => 'ana@example.com', 'password' => 'Contrasena-Segura-2026', 'password_confirmation' => 'Contrasena-Segura-2026']);

    expect(Cliente::query()->where('usuario_id', $usuario->id)->sole()->correo)->toBe('ana@example.com');
});
