<?php

use App\Actions\Comercial\EntregarPedido;
use App\Actions\Finanzas\AsegurarPeriodoAbierto;
use App\Actions\Finanzas\RegistrarCobroCliente;
use App\Enums\EstadoPago;
use App\Enums\EstadoPagoPedido;
use App\Enums\EstadoPeriodoFinanciero;
use App\Enums\EstadoProcesamientoEvento;
use App\Enums\MetodoPago;
use App\Enums\NaturalezaDocumento;
use App\Enums\PasarelaPago;
use App\Enums\TipoPago;
use App\Models\CategoriaFinanciera;
use App\Models\DocumentoSaldo;
use App\Models\EventoPasarela;
use App\Models\Pago;
use App\Models\Rol;
use App\Models\TransferenciaInterna;
use App\Models\User;
use App\Services\Finanzas\IndicadoresFinancieros;
use App\Services\Finanzas\RangoComercial;
use App\Support\Permisos\CatalogoPermisos;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Feature\Finanzas\MundoFinanciero;

if (! function_exists('personalFinanzasCon')) {
    /**
     * @param  list<string>  $permisos
     */
    function personalFinanzasCon(array $permisos): User
    {
        $nombre = 'prueba_'.Str::lower(Str::random(8));
        Rol::query()->create(['name' => $nombre, 'guard_name' => 'web', 'etiqueta' => $nombre])
            ->syncPermissions([CatalogoPermisos::ACCESO_ERP, ...$permisos]);

        return User::factory()->conRol($nombre)->create();
    }
}

beforeEach(function () {
    $this->mundo = MundoFinanciero::crear();
    $this->tesorero = personalFinanzasCon([
        'finanzas.reportes.consultar', 'finanzas.pagos.consultar', 'finanzas.pagos.registrar', 'finanzas.pagos.cancelar',
        'finanzas.cuentas.consultar', 'finanzas.transferencias.registrar', 'finanzas.transferencias.cancelar',
        'finanzas.gastos.registrar', 'finanzas.gastos.cancelar', 'finanzas.financiamiento.registrar', 'finanzas.periodos.cerrar',
    ]);
});

afterEach(fn () => Carbon::setTestNow());

test('the dashboard and the reports show exactly the figures of the single formula source (§14.14)', function () {
    $pedido = $this->mundo->pedido();
    $this->mundo->cobrar($pedido, 116000, $this->mundo->banco, MetodoPago::Transferencia, 'cobro');
    $this->mundo->entregar($pedido);

    $rango = RangoComercial::dias('2026-12-01', '2026-12-15');
    $indicadores = app(IndicadoresFinancieros::class);
    $resultados = $indicadores->estadoResultados($rango);
    $consulta = ['desde' => '2026-12-01', 'hasta' => '2026-12-15'];

    $this->actingAs($this->tesorero)
        ->get(route('admin.finanzas.tablero', $consulta))
        ->assertInertia(fn (Assert $p) => $p
            ->component('admin/finanzas/Tablero')
            ->where('resumen.ventas_netas', $resultados['ventas_netas'])
            ->where('resumen.utilidad_operativa', $resultados['utilidad_operativa'])
            ->where('resumen.cobros', $indicadores->cobros($rango))
            ->where('resumen.flujo.neto', $indicadores->flujoEfectivo($rango)['neto'])
            ->missing('resumen.margen_bruto')
            ->missing('resumen.margen_bruto_porcentaje')
            ->etc());

    $this->get(route('admin.finanzas.reportes.resultados', $consulta))
        ->assertInertia(fn (Assert $p) => $p
            ->component('admin/finanzas/reportes/Resultados')
            ->where('resultados.ventas_netas', 100000)
            ->where('resultados.costo_ventas', 40000)
            ->where('resultados.utilidad_bruta', $resultados['utilidad_bruta'])
            ->where('leyenda', fn (string $leyenda) => str_contains($leyenda, 'No es contabilidad fiscal'))
            ->etc());

    $this->get(route('admin.finanzas.reportes.flujo', $consulta))
        ->assertInertia(fn (Assert $p) => $p
            ->where('flujo.operacion', $indicadores->flujoEfectivo($rango)['operacion'])
            ->where('cobros', 116000)
            ->etc());

    $this->actingAs(personalFinanzasCon(['finanzas.reportes.consultar', 'comercial.margenes.consultar']))
        ->get(route('admin.finanzas.reportes.resultados', $consulta))
        ->assertInertia(fn (Assert $p) => $p->where('resultados.margen_bruto_porcentaje', '60.00')->etc());
});

test('an expense paid cash creates the payable and its payment, idempotently', function () {
    $categoria = CategoriaFinanciera::sistema('gastos_operativos');
    $datos = [
        'categoria_financiera_id' => $categoria->id,
        'concepto' => 'Energía eléctrica',
        'fecha' => '2026-12-15',
        'subtotal' => '1000',
        'impuesto' => '160',
        'contado' => true,
        'cuenta_financiera_id' => $this->mundo->banco->id,
        'metodo' => 'transferencia',
        'clave_idempotencia' => (string) Str::uuid(),
    ];

    $this->actingAs($this->tesorero)->post(route('admin.finanzas.gastos.store'), $datos)->assertSessionHasNoErrors();
    $this->post(route('admin.finanzas.gastos.store'), $datos)->assertSessionHasNoErrors();

    $documento = DocumentoSaldo::query()->where('naturaleza', NaturalezaDocumento::PorPagar)->sole();
    expect($documento->total_centavos)->toBe(116000)
        ->and($documento->saldo_centavos)->toBe(0)
        ->and(Pago::query()->count())->toBe(1);

    $this->get(route('admin.finanzas.documentos.show', $documento))->assertInertia(fn (Assert $p) => $p
        ->component('admin/finanzas/documentos/Detalle')
        ->where('permisos.pagar', false)
        ->has('aplicaciones', 1));

    $this->mundo->verificarInvariantes();
});

test('a payment is cancelled with a reversal and its receipt carries the non-CFDI legend', function () {
    $pedido = $this->mundo->pedido();
    $pago = $this->mundo->cobrar($pedido, 50000, $this->mundo->caja, MetodoPago::Efectivo, 'anticipo');

    $this->actingAs($this->tesorero)
        ->get(route('admin.finanzas.pagos.comprobante', $pago))
        ->assertInertia(fn (Assert $p) => $p
            ->component('admin/finanzas/pagos/Comprobante')
            ->where('leyenda', 'Este documento no es un comprobante fiscal digital (CFDI).'));

    $this->post(route('admin.finanzas.pagos.cancelar', $pago), ['motivo' => ''])->assertSessionHasErrors('motivo');
    $this->post(route('admin.finanzas.pagos.cancelar', $pago), ['motivo' => 'Capturado por error'])->assertSessionHasNoErrors();

    expect($pago->refresh()->estado)->toBe(EstadoPago::Cancelado)
        ->and(Pago::query()->where('revierte_a_id', $pago->id)->exists())->toBeTrue()
        ->and(app(IndicadoresFinancieros::class)->saldoCuenta($this->mundo->caja))->toBe($this->mundo->caja->saldo_inicial_centavos);

    $this->post(route('admin.finanzas.pagos.cancelar', $pago), ['motivo' => 'Otra vez'])->assertForbidden();
});

test('an internal transfer is neutral and can be reversed', function () {
    $this->actingAs($this->tesorero)->post(route('admin.finanzas.transferencias.store'), [
        'cuenta_origen_id' => $this->mundo->caja->id,
        'cuenta_destino_id' => $this->mundo->banco->id,
        'monto' => '500.00',
        'fecha' => '2026-12-15',
        'clave_idempotencia' => (string) Str::uuid(),
    ])->assertSessionHasNoErrors();

    $transferencia = TransferenciaInterna::query()->sole();
    $this->post(route('admin.finanzas.transferencias.cancelar', $transferencia), ['motivo' => 'Cuenta equivocada'])->assertSessionHasNoErrors();

    $indicadores = app(IndicadoresFinancieros::class);
    expect($indicadores->saldoCuenta($this->mundo->caja->refresh()))->toBe($this->mundo->caja->saldo_inicial_centavos)
        ->and($indicadores->saldoCuenta($this->mundo->banco->refresh()))->toBe($this->mundo->banco->saldo_inicial_centavos);

    $this->get(route('admin.finanzas.cuentas.show', $this->mundo->caja))->assertInertia(fn (Assert $p) => $p
        ->where('movimientos.data', fn ($movimientos) => collect($movimientos)->pluck('monto_centavos')->sort()->values()->all() === [-50000, 50000])
        ->etc());

    $this->get(route('admin.finanzas.transferencias.index'))->assertInertia(fn (Assert $p) => $p
        ->component('admin/finanzas/Transferencias')
        ->has('transferencias.data', 2));
});

test('closing a period requires its permission and reopening requires the sensitive permission and a reason', function () {
    $this->mundo->viajar('2027-01-05 18:00:00');
    $periodo = app(AsegurarPeriodoAbierto::class)->resolver(CarbonImmutable::parse('2026-12-15 18:00:00'));

    $this->actingAs(personalFinanzasCon(['finanzas.reportes.consultar']))
        ->post(route('admin.finanzas.periodos.cerrar', $periodo))
        ->assertForbidden();

    $this->actingAs($this->tesorero)->post(route('admin.finanzas.periodos.cerrar', $periodo))->assertSessionHasNoErrors();
    expect($periodo->refresh()->estado)->toBe(EstadoPeriodoFinanciero::Cerrado);

    $this->post(route('admin.finanzas.periodos.reabrir', $periodo), ['motivo' => 'Ajuste'])->assertForbidden();

    $auditor = personalFinanzasCon(['finanzas.reportes.consultar', 'finanzas.periodos.reabrir']);
    $this->actingAs($auditor)->post(route('admin.finanzas.periodos.reabrir', $periodo), ['motivo' => ''])->assertSessionHasErrors('motivo');
    $this->post(route('admin.finanzas.periodos.reabrir', $periodo), ['motivo' => 'Factura recibida tarde'])->assertSessionHasNoErrors();

    expect($periodo->refresh()->estado)->toBe(EstadoPeriodoFinanciero::Reabierto);

    $this->get(route('admin.finanzas.periodos.show', $periodo))->assertInertia(fn (Assert $p) => $p
        ->component('admin/finanzas/periodos/Detalle')
        ->has('eventos', 2)
        ->missing('periodo.resumen.margen_bruto'));
});

test('a user without finance permissions cannot read or act on finance screens', function () {
    $pago = $this->mundo->cobrar($this->mundo->pedido(), 1000, $this->mundo->caja, MetodoPago::Efectivo, 'x');
    $ajeno = personalFinanzasCon(['comercial.pedidos.consultar']);

    $this->actingAs($ajeno);
    $this->get(route('admin.finanzas.tablero'))->assertForbidden();
    $this->get(route('admin.finanzas.pagos.index'))->assertForbidden();
    $this->get(route('admin.finanzas.pagos.show', $pago))->assertForbidden();
    $this->get(route('admin.finanzas.documentos.index'))->assertForbidden();
    $this->get(route('admin.finanzas.cuentas.index'))->assertForbidden();
    $this->post(route('admin.finanzas.cuentas.store'), [])->assertForbidden();
    $this->post(route('admin.finanzas.pagos.cancelar', $pago), ['motivo' => 'No autorizado'])->assertForbidden();
    $this->post(route('admin.finanzas.financiamiento.store'), [])->assertForbidden();

    expect($pago->refresh()->estado)->toBe(EstadoPago::Registrado);
});

test('the finance screens render for an authorized user', function () {
    $pedido = $this->mundo->pedido();
    $pago = $this->mundo->cobrar($pedido, 116000, $this->mundo->openpay, MetodoPago::Tarjeta, 'tarjeta');
    $documento = $this->mundo->documentoDe($this->mundo->entregar($pedido));
    $this->actingAs($this->mundo->usuario);

    $this->get(route('admin.finanzas.cuentas.index'))->assertInertia(fn (Assert $p) => $p->component('admin/finanzas/cuentas/Index')->has('cuentas', 3));
    $this->get(route('admin.finanzas.cuentas.show', $this->mundo->openpay))->assertInertia(fn (Assert $p) => $p->where('cuenta.saldo_centavos', 116000)->etc());
    $this->get(route('admin.finanzas.cuentas.create'))->assertOk();
    $this->get(route('admin.finanzas.cuentas.edit', $this->mundo->openpay))->assertInertia(fn (Assert $p) => $p->where('conMovimientos', true)->etc());
    $this->get(route('admin.finanzas.pagos.index'))->assertInertia(fn (Assert $p) => $p->has('pagos.data', 1));
    $this->get(route('admin.finanzas.pagos.show', $pago))->assertInertia(fn (Assert $p) => $p->has('aplicaciones', 1));
    $this->get(route('admin.finanzas.documentos.index', ['naturaleza' => 'por_cobrar']))->assertOk();
    $this->get(route('admin.finanzas.documentos.show', $documento))->assertOk();
    $this->get(route('admin.finanzas.gastos.create'))->assertOk();
    $this->get(route('admin.finanzas.financiamiento.index'))->assertOk();
    $this->get(route('admin.finanzas.periodos.index'))->assertInertia(fn (Assert $p) => $p->component('admin/finanzas/periodos/Index'));
});

test('a loan, a capital contribution and a withdrawal are registered outside the income statement', function () {
    foreach (['prestamo', 'aportacion', 'retiro'] as $tipo) {
        $this->actingAs($this->tesorero)->post(route('admin.finanzas.financiamiento.store'), [
            'tipo' => $tipo,
            'cuenta_financiera_id' => $this->mundo->banco->id,
            'metodo' => 'transferencia',
            'monto' => $tipo === 'retiro' ? '100' : '1000',
            'fecha' => '2026-12-15',
            'concepto' => 'Banco ejemplo',
            'clave_idempotencia' => (string) Str::uuid(),
        ])->assertSessionHasNoErrors();
    }

    $rango = RangoComercial::dias('2026-12-01', '2026-12-31');
    $indicadores = app(IndicadoresFinancieros::class);

    expect($indicadores->utilidadOperativa($rango))->toBe(0)
        ->and($indicadores->flujoEfectivo($rango)['financiamiento'])->toBe(100000 + 100000 - 10000)
        ->and($indicadores->prestamos())->toBe(100000);
});

test('collecting a sale receivable from the document screen updates the order and the excess pays a later partial delivery', function () {
    $pedido = $this->mundo->pedido('2');
    $linea = $pedido->lineas()->sole();
    $primera = app(EntregarPedido::class)->ejecutar($pedido, $this->mundo->usuario, 'parcial-1', [$linea->id => '1']);
    $documento = $this->mundo->documentoDe($primera);

    $this->actingAs($this->tesorero)->post(route('admin.finanzas.documentos.pagar', $documento), [
        'cuenta_financiera_id' => $this->mundo->banco->id,
        'metodo' => 'transferencia',
        'monto' => '2320.00',
        'fecha' => '2026-12-15',
        'clave_idempotencia' => (string) Str::uuid(),
    ])->assertSessionHasNoErrors();

    $pago = Pago::query()->where('tipo', TipoPago::CobroCliente)->sole();

    expect($pago->pedido_id)->toBe($pedido->id)
        ->and($documento->fresh()->saldo_centavos)->toBe(0)
        ->and($pago->saldo_no_aplicado_centavos)->toBe(116000)
        ->and($pedido->fresh()->estado_pago)->toBe(EstadoPagoPedido::Pagado);

    $segunda = app(EntregarPedido::class)->ejecutar($pedido, $this->mundo->usuario, 'parcial-2');

    expect($this->mundo->documentoDe($segunda)->saldo_centavos)->toBe(0)
        ->and($pago->fresh()->saldo_no_aplicado_centavos)->toBe(0);
    $this->mundo->verificarInvariantes();
});

test('a period with unapplied payments or gateway events pending reconciliation cannot be closed', function () {
    // Un anticipo de un pedido es un pasivo identificado: no bloquea. Un cobro sin pedido ni cliente sí.
    $this->mundo->cobrar($this->mundo->pedido(), 30000, $this->mundo->caja, MetodoPago::Efectivo, 'anticipo');
    $sinIdentificar = app(RegistrarCobroCliente::class)->ejecutar($this->mundo->banco, MetodoPago::Transferencia, 5000, CarbonImmutable::now(), 'deposito-sin-identificar', $this->mundo->usuario);
    $evento = EventoPasarela::query()->forceCreate([
        'pasarela' => PasarelaPago::Openpay, 'clave_idempotencia' => 'evento-error', 'tipo' => 'charge.refunded',
        'fecha_evento' => CarbonImmutable::now(), 'estado_procesamiento' => EstadoProcesamientoEvento::Error, 'error' => 'Sin pago local',
    ]);

    $this->mundo->viajar('2027-01-05 18:00:00');
    $periodo = app(AsegurarPeriodoAbierto::class)->resolver(CarbonImmutable::parse('2026-12-15 18:00:00'));

    $this->actingAs($this->tesorero)->post(route('admin.finanzas.periodos.cerrar', $periodo))->assertSessionHasErrors('estado');
    expect($periodo->refresh()->estado)->not->toBe(EstadoPeriodoFinanciero::Cerrado);

    $sinIdentificar->forceFill(['saldo_no_aplicado_centavos' => 0])->saveQuietly();
    $this->post(route('admin.finanzas.periodos.cerrar', $periodo))->assertSessionHasErrors('estado');

    $evento->forceFill(['estado_procesamiento' => EstadoProcesamientoEvento::Procesado])->save();
    $this->post(route('admin.finanzas.periodos.cerrar', $periodo))->assertSessionHasNoErrors();
    expect($periodo->refresh()->estado)->toBe(EstadoPeriodoFinanciero::Cerrado);
});
