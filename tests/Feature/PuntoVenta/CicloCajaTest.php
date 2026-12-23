<?php

use App\Actions\Finanzas\GestionarTransferenciasInternas;
use App\Actions\PuntoVenta\CancelarVentaMostrador;
use App\Actions\PuntoVenta\GestionarSesionesCaja;
use App\Enums\EstadoSesionCaja;
use App\Enums\EstadoVentaMostrador;
use App\Enums\MetodoPago;
use App\Enums\TipoMovimientoCaja;
use App\Enums\TipoPago;
use App\Models\Caja;
use App\Models\DocumentoSaldo;
use App\Models\Existencia;
use App\Models\MovimientoCaja;
use App\Models\Pago;
use App\Models\PagoSesionCaja;
use App\Models\SesionCaja;
use App\Models\Venta;
use App\Services\Finanzas\IndicadoresFinancieros;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\Feature\PuntoVenta\MundoMostrador;

/*
| Ciclo completo de caja con efecto en indicadores financieros (FINANCIAL_SCENARIOS E01 + diferencias de caja).
| Deltas en centavos; "—" se omite.
*/

beforeEach(function () {
    $this->mundo = MundoMostrador::crear();
    $this->f = $this->mundo->finanzas;
    $this->sesiones = app(GestionarSesionesCaja::class);
});

test('full cash cycle: opening, cash and mixed sales, withdrawal and close with a shortage reconciles with financial indicators', function () {
    app(GestionarTransferenciasInternas::class)->registrar($this->f->banco, $this->f->caja, 50000, now(), 'fondo-inicial', $this->f->usuario, 'Fondo de caja');

    $sesion = $this->f->paso([], fn () => $this->mundo->abrir(50000));
    expect($sesion->estado)->toBe(EstadoSesionCaja::Abierta)
        ->and(MovimientoCaja::query()->count())->toBe(0);

    $efectivo = $this->f->paso(
        ['VN' => 100000, 'Cob' => 116000, 'Fop' => 116000, 'UB' => 60000, 'Inv' => -40000],
        fn () => $this->mundo->vender($sesion, MundoMostrador::efectivo(120000)),
    );
    $cobro = PagoSesionCaja::query()->where('venta_sesion_caja_id', $efectivo->id)->sole();
    expect($cobro->monto_centavos)->toBe(116000)
        ->and($cobro->efectivo_recibido_centavos)->toBe(120000)
        ->and($cobro->cambio_centavos)->toBe(4000)
        ->and($this->f->documentoDe($efectivo->venta)->saldo_centavos)->toBe(0);

    $mixta = $this->f->paso(
        ['VN' => 200000, 'Cob' => 232000, 'Fop' => 232000, 'UB' => 120000, 'Inv' => -80000],
        fn () => $this->mundo->vender($sesion, [
            ['metodo' => MetodoPago::Tarjeta, 'monto_centavos' => 100000, 'referencia' => 'AUT-778812'],
            ['metodo' => MetodoPago::Efectivo, 'recibido_centavos' => 132000],
        ], cantidad: '2'),
    );
    expect(PagoSesionCaja::query()->where('venta_sesion_caja_id', $mixta->id)->orderBy('id')->pluck('monto_centavos', 'metodo')->all())
        ->toBe(['tarjeta' => 100000, 'efectivo' => 132000])
        ->and((int) Pago::query()->where('tipo', TipoPago::CobroCliente)->where('cuenta_financiera_id', $this->f->banco->id)->sum('monto_centavos'))->toBe(100000);

    $this->f->paso([], fn () => $this->sesiones->registrarMovimiento($sesion, TipoMovimientoCaja::Salida, 100000, $this->f->banco, 'Depósito a banco', $this->mundo->cajero, (string) Str::uuid()));

    $esperado = 50000 + 116000 + 132000 - 100000;
    expect($this->sesiones->saldoActual($this->f->caja))->toBe($esperado);

    $cerrada = $this->f->paso(['Fop' => -500, 'GO' => 500], fn () => $this->sesiones->cerrar($sesion, $this->mundo->cajero, $esperado - 500, (string) Str::uuid()));

    expect($cerrada->estado)->toBe(EstadoSesionCaja::Cerrada)
        ->and($cerrada->efectivo_esperado_centavos)->toBe($esperado)
        ->and($cerrada->efectivo_contado_centavos)->toBe($esperado - 500)
        ->and($cerrada->diferencia_centavos)->toBe(-500)
        ->and($cerrada->caja_abierta_id)->toBeNull()
        ->and($this->sesiones->saldoActual($this->f->caja))->toBe($esperado - 500)
        ->and(DocumentoSaldo::query()->whereHas('categoria', fn ($q) => $q->where('clave', 'faltantes_caja'))->sole()->saldo_centavos)->toBe(0)
        ->and(MovimientoCaja::query()->where('tipo', TipoMovimientoCaja::Faltante)->sole()->monto_centavos)->toBe(500)
        ->and(Venta::query()->count())->toBe(2)
        ->and(app(IndicadoresFinancieros::class)->cuentasPorCobrar())->toBe(0);

    $this->f->verificarInvariantes();

    expect(fn () => $this->mundo->vender($sesion->fresh(), MundoMostrador::efectivo(116000)))->toThrow(ValidationException::class)
        ->and(fn () => $this->sesiones->cerrar($sesion->fresh(), $this->mundo->cajero, 0, (string) Str::uuid()))->toThrow(ValidationException::class)
        ->and(fn () => $sesion->fresh()->forceFill(['estado' => EstadoSesionCaja::Abierta])->save())->toThrow(LogicException::class);
});

test('a surplus enters the cash account without being revenue and keeps the cash flow identity', function () {
    $sesion = $this->mundo->abrir();
    $this->mundo->vender($sesion, MundoMostrador::efectivo(116000));

    $this->f->paso([], fn () => $this->sesiones->cerrar($sesion, $this->mundo->cajero, 116000 + 300, (string) Str::uuid()));

    $sobrante = Pago::query()->where('tipo', TipoPago::Otro)->sole();
    expect($sobrante->monto_centavos)->toBe(300)
        ->and($sobrante->categoria->clave)->toBe('sobrantes_caja')
        ->and(app(IndicadoresFinancieros::class)->flujoEfectivo($this->f->rango())['ninguna'])->toBe(300)
        ->and($this->sesiones->saldoActual($this->f->caja))->toBe(116300);

    $this->f->verificarInvariantes();
});

test('the counted cash can come from a denomination count that must match the declared total', function () {
    $sesion = $this->mundo->abrir();
    $this->mundo->vender($sesion, MundoMostrador::efectivo(116000));
    $arqueo = [['denominacion_centavos' => 50000, 'cantidad' => 2], ['denominacion_centavos' => 10000, 'cantidad' => 1], ['denominacion_centavos' => 2000, 'cantidad' => 3]];

    expect(fn () => $this->sesiones->cerrar($sesion, $this->mundo->cajero, 100, (string) Str::uuid(), $arqueo))->toThrow(ValidationException::class);

    $cerrada = $this->sesiones->cerrar($sesion, $this->mundo->cajero, null, (string) Str::uuid(), $arqueo);
    expect($cerrada->efectivo_contado_centavos)->toBe(116000)->and($cerrada->diferencia_centavos)->toBe(0);
});

test('opening with a fund different from the account balance requires a note and records the difference', function () {
    expect(fn () => $this->mundo->abrir(2000))->toThrow(ValidationException::class);

    $sesion = $this->f->paso([], fn () => $this->mundo->abrir(2000, notas: 'Fondo traído de la caja fuerte'));
    expect(MovimientoCaja::query()->where('sesion_caja_id', $sesion->id)->sole()->tipo)->toBe(TipoMovimientoCaja::Sobrante)
        ->and($this->sesiones->saldoActual($this->f->caja))->toBe(2000);
});

test('only one open session per register and per user, and opening is idempotent', function () {
    $clave = (string) Str::uuid();
    $sesion = $this->sesiones->abrir($this->mundo->caja, $this->mundo->cajero, 0, $clave);

    expect($this->sesiones->abrir($this->mundo->caja, $this->mundo->cajero, 0, $clave)->id)->toBe($sesion->id)
        ->and(fn () => $this->mundo->abrir(usuario: $this->f->usuario))->toThrow(ValidationException::class, 'ya tiene una sesión abierta')
        ->and(fn () => $this->mundo->abrir(caja: Caja::factory()->create()))->toThrow(ValidationException::class, 'Ya tienes una sesión');

    expect(SesionCaja::query()->count())->toBe(1);
});

test('a sale is idempotent by its ticket key and only the session cashier can sell', function () {
    $sesion = $this->mundo->abrir();
    $clave = (string) Str::uuid();
    $primera = $this->mundo->vender($sesion, MundoMostrador::efectivo(116000), clave: $clave);

    expect($this->mundo->vender($sesion, MundoMostrador::efectivo(116000), clave: $clave)->id)->toBe($primera->id)
        ->and(Venta::query()->count())->toBe(1)
        ->and(fn () => $this->mundo->vender($sesion, MundoMostrador::efectivo(116000), usuario: $this->f->usuario))->toThrow(ValidationException::class, 'cajero de la sesión');
});

test('payments must cover the total exactly and card references are required', function (array $pagos, string $mensaje) {
    $sesion = $this->mundo->abrir();

    expect(fn () => $this->mundo->vender($sesion, $pagos))->toThrow(ValidationException::class, $mensaje)
        ->and(Venta::query()->count())->toBe(0)
        ->and(Pago::query()->count())->toBe(0);
})->with([
    'efectivo insuficiente' => [[['metodo' => MetodoPago::Efectivo, 'recibido_centavos' => 115999]], 'no cubre el total'],
    'sin pagos' => [[], 'Faltan $1160.00'],
    'tarjeta excede' => [[['metodo' => MetodoPago::Tarjeta, 'monto_centavos' => 116001, 'referencia' => 'A1']], 'exceden el total'],
    'tarjeta sin referencia' => [[['metodo' => MetodoPago::Tarjeta, 'monto_centavos' => 116000, 'referencia' => '']], 'referencia'],
    'dos líneas de efectivo' => [[['metodo' => MetodoPago::Efectivo, 'recibido_centavos' => 60000], ['metodo' => MetodoPago::Efectivo, 'recibido_centavos' => 60000]], 'una sola línea'],
]);

test('manual discounts require the sensitive permission', function () {
    $sesion = $this->mundo->abrir();

    expect(fn () => $this->mundo->vender($sesion, MundoMostrador::efectivo(116000), descuentoManual: 1000))->toThrow(ValidationException::class, 'descuentos manuales');

    $this->mundo->cajero->givePermissionTo('punto_venta.descuentos.aplicar');
    $ticket = $this->mundo->vender($sesion, MundoMostrador::efectivo(115000), descuentoManual: 1000);

    expect($ticket->venta->total_centavos)->toBe(115000)->and($ticket->descuento_manual_centavos)->toBe(1000);
});

test('cancelling a sale of the day reverses it with a credit note and refunds, restocking inventory', function () {
    $sesion = $this->mundo->abrir();
    $ticket = $this->mundo->vender($sesion, [
        ['metodo' => MetodoPago::Tarjeta, 'monto_centavos' => 16000, 'referencia' => 'AUT-1'],
        ['metodo' => MetodoPago::Efectivo, 'recibido_centavos' => 100000],
    ]);
    $existencia = fn (): string => (string) Existencia::query()->where('articulo_inventario_id', $this->f->variante->articulo_inventario_id)->sum('cantidad');
    expect((float) $existencia())->toBe(9.0);

    $this->f->paso(['VN' => -100000, 'Cob' => -116000, 'Fop' => -116000, 'UB' => -60000, 'Inv' => 40000], fn () => app(CancelarVentaMostrador::class)->ejecutar($ticket, 'Cliente se arrepintió', $this->f->usuario));

    $ticket->refresh();
    expect($ticket->estado)->toBe(EstadoVentaMostrador::Cancelada)
        ->and($ticket->nota_credito_id)->not->toBeNull()
        ->and(Venta::query()->count())->toBe(1)
        ->and(PagoSesionCaja::query()->where('tipo', 'reembolso')->pluck('monto_centavos', 'metodo')->all())->toBe(['tarjeta' => 16000, 'efectivo' => 100000])
        ->and((float) $existencia())->toBe(10.0)
        ->and($this->sesiones->saldoActual($this->f->caja))->toBe(0);

    expect(app(CancelarVentaMostrador::class)->ejecutar($ticket, 'otra vez', $this->f->usuario)->id)->toBe($ticket->id)
        ->and(Pago::query()->where('tipo', TipoPago::ReembolsoCliente)->count())->toBe(2);

    $this->f->verificarInvariantes();
});

test('a sale cannot be cancelled once the session is closed or on another day', function () {
    $sesion = $this->mundo->abrir();
    $ticket = $this->mundo->vender($sesion, MundoMostrador::efectivo(116000));

    $this->f->viajar('2026-12-16 07:00:00');
    expect(fn () => app(CancelarVentaMostrador::class)->ejecutar($ticket, 'tarde', $this->f->usuario))->toThrow(ValidationException::class, 'ventas del día');

    $this->sesiones->cerrar($sesion, $this->mundo->cajero, 116000, (string) Str::uuid());
    expect(fn () => app(CancelarVentaMostrador::class)->ejecutar($ticket->fresh(), 'cerrada', $this->f->usuario))->toThrow(ValidationException::class, 'cerrada');
});

test('the last unit cannot be sold twice and a failed sale leaves no rows', function () {
    $sesion = $this->mundo->abrir();
    $this->mundo->vender($sesion, MundoMostrador::efectivo(116000 * 10), cantidad: '10');

    expect(fn () => $this->mundo->vender($sesion, MundoMostrador::efectivo(116000)))->toThrow(ValidationException::class, 'Existencias insuficientes')
        ->and(Venta::query()->count())->toBe(1)
        ->and(Pago::query()->count())->toBe(1);
});
