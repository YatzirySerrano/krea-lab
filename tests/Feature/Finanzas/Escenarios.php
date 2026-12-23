<?php

namespace Tests\Feature\Finanzas;

use App\Actions\Comercial\CrearNotaCredito;
use App\Actions\Comercial\GestionarPedidos;
use App\Actions\Comercial\RegistrarVentaContado;
use App\Actions\Compras\GestionarOrdenesCompra;
use App\Actions\Compras\RegistrarRecepcionCompra;
use App\Actions\Finanzas\GestionarPeriodosFinancieros;
use App\Actions\Finanzas\GestionarTransferenciasInternas;
use App\Actions\Finanzas\PagarDocumento;
use App\Actions\Finanzas\RegistrarDocumentoCompra;
use App\Actions\Finanzas\RegistrarFinanciamiento;
use App\Actions\Finanzas\RegistrarGasto;
use App\Actions\Finanzas\RegistrarReembolso;
use App\Actions\Maquinaria\RegistrarUsoMaquina;
use App\Actions\Produccion\CancelarPedidoConProduccion;
use App\Actions\Produccion\CrearOrdenProduccion;
use App\Actions\Produccion\GestionarOrdenesProduccion;
use App\Enums\CanalPedido;
use App\Enums\ConceptoLinea;
use App\Enums\EstadoDocumentoSaldo;
use App\Enums\EstadoEntregaPedido;
use App\Enums\EstadoOrdenProduccion;
use App\Enums\EstadoPagoPedido;
use App\Enums\EstadoPedido;
use App\Enums\EstadoPeriodoFinanciero;
use App\Enums\MetodoPago;
use App\Enums\MotivoNotaCredito;
use App\Enums\MotivoReembolso;
use App\Enums\NaturalezaDocumento;
use App\Enums\OrigenOrdenProduccion;
use App\Enums\TipoComponenteReceta;
use App\Enums\TipoMovimientoInventario;
use App\Models\AplicacionPago;
use App\Models\CategoriaFinanciera;
use App\Models\DocumentoSaldo;
use App\Models\Impuesto;
use App\Models\LineaVenta;
use App\Models\Maquina;
use App\Models\Material;
use App\Models\MovimientoFinanciero;
use App\Models\MovimientoInventario;
use App\Models\NotaCredito;
use App\Models\OrdenCompra;
use App\Models\OrdenProduccion;
use App\Models\Pago;
use App\Models\Pedido;
use App\Models\PeriodoFinanciero;
use App\Models\Proveedor;
use App\Models\Reembolso;
use App\Models\Venta;
use App\Services\Finanzas\IndicadoresFinancieros;
use App\Services\Finanzas\RangoComercial;
use App\Services\Inventario\ServicioInventario;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;

/**
 * Escenarios de FINANCIAL_SCENARIOS §4 ejecutados con las Actions reales. Cada método verifica sus registros y los
 * deltas de indicadores de su tabla; el llamador verifica las invariantes globales.
 */
final class Escenarios
{
    public static function ejecutar(string $clave, MundoFinanciero $m): void
    {
        $metodo = lcfirst(str_replace('_', '', ucwords($clave, '_')));
        self::{$metodo}($m);
    }

    /** E01 */
    public static function ventaPosContado(MundoFinanciero $m): void
    {
        $contado = fn (): Venta => app(RegistrarVentaContado::class)->ejecutar([['variante' => $m->variante, 'cantidad' => '1']], $m->caja, MetodoPago::Efectivo, $m->usuario, 'ticket-1');

        $venta = $m->paso(['VN' => 100000, 'Cob' => 116000, 'Fop' => 116000, 'UB' => 60000, 'Inv' => -40000], $contado);
        $m->paso([], $contado);

        $linea = $venta->lineas()->sole();
        $documento = $m->documentoDe($venta);
        $salida = MovimientoInventario::query()->where('tipo', TipoMovimientoInventario::SalidaVenta)->sole();

        expect($venta->pedido_id)->toBeNull()
            ->and([$venta->subtotal_centavos, $venta->impuesto_centavos, $venta->total_centavos])->toBe([100000, 16000, 116000])
            ->and([$linea->precio_unitario_centavos, $linea->descuento_centavos])->toBe([100000, 0])
            ->and([$documento->saldo_centavos, $documento->estado])->toBe([0, EstadoDocumentoSaldo::Liquidado])
            ->and(Pago::query()->sole()->saldo_no_aplicado_centavos)->toBe(0)
            ->and(AplicacionPago::query()->sole()->monto_centavos)->toBe(116000)
            ->and(MovimientoFinanciero::query()->sole()->categoria->clave)->toBe('ventas_productos')
            ->and($salida->costo_total_centavos)->toBe(-40000)
            ->and($salida->clave_idempotencia)->toBe("venta:{$venta->id}:linea:{$linea->id}")
            ->and(Venta::query()->count())->toBe(1);
    }

    /** E02 */
    public static function ventaEnLineaPagadaOpenpay(MundoFinanciero $m): void
    {
        $pedido = $m->pedido();
        $cobro = fn (): Pago => $m->cobrar($pedido, 116000, $m->openpay, MetodoPago::Tarjeta, 'openpay:intento-1');

        $pago = $m->paso(['Cob' => 116000, 'Fop' => 116000, 'Ant' => 116000], $cobro);
        $m->paso([], $cobro);

        expect($pago->saldo_no_aplicado_centavos)->toBe(116000)
            ->and($pago->movimiento->categoria->clave)->toBe('anticipos_clientes')
            ->and(Venta::query()->count())->toBe(0)
            ->and(DocumentoSaldo::query()->count())->toBe(0)
            ->and($pedido->fresh()->estado_pago)->toBe(EstadoPagoPedido::Pagado);

        $venta = $m->paso(['VN' => 100000, 'UB' => 60000, 'Ant' => -116000, 'Inv' => -40000], fn () => $m->entregar($pedido));

        expect($venta->pedido_id)->toBe($pedido->id)
            ->and($m->documentoDe($venta)->estado)->toBe(EstadoDocumentoSaldo::Liquidado)
            ->and($pago->fresh()->saldo_no_aplicado_centavos)->toBe(0)
            ->and(MovimientoFinanciero::query()->count())->toBe(1)
            ->and($pedido->fresh()->estado)->toBe(EstadoPedido::Completado)
            ->and($pedido->fresh()->estado_entrega)->toBe(EstadoEntregaPedido::Entregado);

        $m->memoria['pedido'] = $pedido;
        $m->memoria['pago'] = $pago;
        $m->memoria['venta'] = $venta;
    }

    /** E03 */
    public static function pedidoConAnticipo(MundoFinanciero $m): void
    {
        $pedido = $m->pedido();
        $pago = $m->paso(['Cob' => 58000, 'Fop' => 58000, 'Ant' => 58000], fn () => $m->cobrar($pedido, 58000, $m->banco, MetodoPago::Transferencia, 'anticipo-1'));

        expect($pedido->fresh()->estado_pago)->toBe(EstadoPagoPedido::Anticipo)
            ->and($pago->saldo_no_aplicado_centavos)->toBe(58000)
            ->and(AplicacionPago::query()->count())->toBe(0)
            ->and(Venta::query()->count())->toBe(0);

        $m->memoria['pedido'] = $pedido;
        $m->memoria['anticipo'] = $pago;
    }

    /** E04 (continúa de E03) */
    public static function pedidoConSaldoPendiente(MundoFinanciero $m): void
    {
        self::pedidoConAnticipo($m);
        /** @var Pedido $pedido */
        $pedido = $m->memoria['pedido'];

        $venta = $m->paso(
            ['VN' => 100000, 'CxC' => 58000, 'Ant' => -58000, 'UB' => 60000, 'Inv' => -40000],
            fn () => $m->entregar($pedido, vencimiento: CarbonImmutable::now()->addDays(15)),
        );
        $documento = $m->documentoDe($venta);

        expect([$documento->saldo_centavos, $documento->estado])->toBe([58000, EstadoDocumentoSaldo::Parcial])
            ->and($documento->fecha_vencimiento?->toDateString())->toBe('2026-12-30')
            ->and($m->memoria['anticipo']->fresh()->saldo_no_aplicado_centavos)->toBe(0)
            ->and($pedido->fresh()->estado_pago)->toBe(EstadoPagoPedido::Anticipo);

        $pago = $m->paso(['Cob' => 58000, 'Fop' => 58000, 'CxC' => -58000], fn () => $m->cobrar($pedido, 58000, $m->caja, MetodoPago::Efectivo, 'saldo-1'));

        expect($documento->fresh()->estado)->toBe(EstadoDocumentoSaldo::Liquidado)
            ->and($pago->saldo_no_aplicado_centavos)->toBe(0)
            ->and($pago->movimiento->categoria->clave)->toBe('ventas_productos')
            ->and($pedido->fresh()->estado_pago)->toBe(EstadoPagoPedido::Pagado);
    }

    /** E06 */
    public static function entregaPosteriorAlCobroCruzaPeriodo(MundoFinanciero $m): void
    {
        $servicio = app(IndicadoresFinancieros::class);
        $noviembre = RangoComercial::mes(2026, 11);
        $diciembre = RangoComercial::mes(2026, 12);

        $m->viajar('2026-11-29 05:30:00');
        $pedido = $m->pedido();
        $pago = $m->paso(['Cob' => 116000, 'Fop' => 116000, 'Ant' => 116000], fn () => $m->cobrar($pedido, 116000, $m->openpay, MetodoPago::Tarjeta, 'openpay:noviembre'));

        expect(RangoComercial::diaComercial($pago->fecha_pago))->toBe('2026-11-28')
            ->and($pago->periodo->mes)->toBe(11);

        $m->viajar('2026-12-02 18:00:00');
        $periodo = app(GestionarPeriodosFinancieros::class)->cerrar(PeriodoFinanciero::query()->where('anio', 2026)->where('mes', 11)->sole(), $m->usuario);

        expect($periodo->estado)->toBe(EstadoPeriodoFinanciero::Cerrado)
            ->and($periodo->resumen['anticipos'])->toBe(116000)
            ->and($periodo->resumen['ventas_netas'])->toBe(0);

        $m->viajar('2026-12-03 18:00:00');
        $venta = $m->paso(['VN' => 100000, 'Ant' => -116000, 'UB' => 60000, 'Inv' => -40000], fn () => $m->entregar($pedido));

        expect($venta->periodo->mes)->toBe(12)
            ->and(AplicacionPago::query()->sole()->aplicado_en->toDateString())->toBe('2026-12-03')
            ->and([$servicio->ventasNetas($noviembre), $servicio->cobros($noviembre)])->toBe([0, 116000])
            ->and([$servicio->ventasNetas($diciembre), $servicio->cobros($diciembre)])->toBe([100000, 0])
            ->and($servicio->anticipos($noviembre->hasta))->toBe(116000)
            ->and($periodo->fresh()->resumen['anticipos'])->toBe(116000);
    }

    /** E07-A */
    public static function cancelacionAntesDelCobro(MundoFinanciero $m): void
    {
        $pedido = $m->pedido();
        $m->paso([], fn () => app(GestionarPedidos::class)->cancelar($pedido, 'El cliente desistió', $m->usuario));

        expect($pedido->fresh()->estado)->toBe(EstadoPedido::Cancelado)
            ->and($pedido->fresh()->estado_entrega)->toBe(EstadoEntregaPedido::Cancelada)
            ->and(Venta::query()->count() + DocumentoSaldo::query()->count() + Pago::query()->count() + MovimientoFinanciero::query()->count())->toBe(0);

        $m->paso(['Cob' => 116000, 'Fop' => 116000, 'Ant' => 116000], fn () => $m->cobrar($pedido, 116000, $m->banco, MetodoPago::Tienda, 'tienda:tardio'));

        expect($pedido->fresh()->estado_pago)->toBe(EstadoPagoPedido::SaldoAFavor)
            ->and(Venta::query()->count())->toBe(0);
    }

    /** E08-A */
    public static function cancelacionDespuesDelCobro(MundoFinanciero $m): void
    {
        $pedido = $m->pedido();
        $pago = $m->cobrar($pedido, 116000, $m->openpay, MetodoPago::Tarjeta, 'openpay:cancelado');
        $m->paso([], fn () => app(GestionarPedidos::class)->cancelar($pedido, 'Sin existencias del color', $m->usuario));

        expect($pedido->fresh()->estado_pago)->toBe(EstadoPagoPedido::SaldoAFavor)
            ->and($pago->fresh()->saldo_no_aplicado_centavos)->toBe(116000)
            ->and(Venta::query()->count())->toBe(0);

        $m->memoria['pedido'] = $pedido;
        $m->memoria['pago'] = $pago;
    }

    /** E08-C */
    public static function cancelacionConCargo(MundoFinanciero $m): void
    {
        $pedido = $m->pedido();
        $pago = $m->cobrar($pedido, 116000, $m->openpay, MetodoPago::Tarjeta, 'openpay:cargo');

        $m->paso(['VN' => 10000, 'Ant' => -11600, 'UB' => 10000], fn () => app(GestionarPedidos::class)->cancelar(
            $pedido, 'Cancelación con cargo autorizado', $m->usuario, ['total_centavos' => 11600, 'impuesto' => $m->iva],
        ));

        $linea = LineaVenta::query()->sole();

        expect($linea->concepto)->toBe(ConceptoLinea::CargoCancelacion)
            ->and([$linea->subtotal_centavos, $linea->impuesto_centavos, $linea->total_centavos])->toBe([10000, 1600, 11600])
            ->and(DocumentoSaldo::query()->sole()->estado)->toBe(EstadoDocumentoSaldo::Liquidado)
            ->and($pago->fresh()->saldo_no_aplicado_centavos)->toBe(104400)
            ->and($pedido->fresh()->estado_pago)->toBe(EstadoPagoPedido::SaldoAFavor);
    }

    /** E09-A (continúa de E08-A) */
    public static function reembolsoTotalAntesDelReconocimiento(MundoFinanciero $m): void
    {
        self::cancelacionDespuesDelCobro($m);
        /** @var Pago $pago */
        $pago = $m->memoria['pago'];
        $reembolsar = fn (): Reembolso => app(RegistrarReembolso::class)->ejecutar($pago, 116000, MotivoReembolso::Cancelacion, $m->usuario, 'reembolso:cancelacion', idReembolsoPasarela: 'trr-1');

        $reembolso = $m->paso(['Cob' => -116000, 'Fop' => -116000, 'Ant' => -116000], $reembolsar);
        $m->paso([], $reembolsar);

        expect(Reembolso::query()->count())->toBe(1)
            ->and($reembolso->nota_credito_id)->toBeNull()
            ->and($reembolso->pagoSalida->monto_centavos)->toBe(116000)
            ->and($reembolso->pagoSalida->movimiento->categoria->clave)->toBe('anticipos_clientes')
            ->and($pago->fresh()->saldo_no_aplicado_centavos)->toBe(0)
            ->and($m->memoria['pedido']->fresh()->estado_pago)->toBe(EstadoPagoPedido::Reembolsado);
    }

    /** E09-B (continúa de E02), mercancía revendible */
    public static function reembolsoTotalPorDevolucion(MundoFinanciero $m, bool $revendible = true): void
    {
        self::ventaEnLineaPagadaOpenpay($m);
        /** @var Venta $venta */
        $venta = $m->memoria['venta'];
        /** @var Pago $pago */
        $pago = $m->memoria['pago'];

        expect(fn () => app(RegistrarReembolso::class)->ejecutar($pago, 116000, MotivoReembolso::Devolucion, $m->usuario, 'reembolso:sin-nota'))
            ->toThrow(ValidationException::class);

        $esperadoNota = $revendible
            ? ['VN' => -100000, 'CxC' => -116000, 'UB' => -60000, 'Inv' => 40000]
            : ['VN' => -100000, 'CxC' => -116000, 'UB' => -60000, 'GO' => 40000];

        $nota = $m->paso($esperadoNota, fn () => app(CrearNotaCredito::class)->ejecutar(
            $venta, MotivoNotaCredito::Devolucion, [['linea_venta_id' => $venta->lineas()->sole()->id, 'cantidad' => '1', 'revendible' => $revendible]], $m->usuario, 'devolucion-1',
        ));
        $documentoNota = DocumentoSaldo::query()->where('origen_type', 'nota_credito')->sole();

        expect([$nota->subtotal_centavos, $nota->impuesto_centavos, $nota->total_centavos])->toBe([100000, 16000, 116000])
            ->and([$documentoNota->total_centavos, $documentoNota->saldo_centavos])->toBe([-116000, -116000])
            ->and(MovimientoInventario::query()->where('tipo', TipoMovimientoInventario::DevolucionCliente)->sole()->costo_total_centavos)->toBe(40000)
            ->and(MovimientoInventario::query()->where('tipo', TipoMovimientoInventario::Merma)->count())->toBe($revendible ? 0 : 1)
            ->and([$venta->fresh()->total_centavos, $venta->fresh()->subtotal_centavos])->toBe([116000, 100000]);

        $m->paso(['Cob' => -116000, 'Fop' => -116000, 'CxC' => 116000], fn () => app(RegistrarReembolso::class)->ejecutar(
            $pago, 116000, MotivoReembolso::Devolucion, $m->usuario, 'reembolso:devolucion', $nota, idReembolsoPasarela: 'trr-2',
        ));

        expect($documentoNota->fresh()->estado)->toBe(EstadoDocumentoSaldo::Liquidado)
            ->and(Reembolso::query()->sole()->pagoSalida->movimiento->categoria->clave)->toBe('ventas_productos')
            ->and($m->memoria['pedido']->fresh()->estado_pago)->toBe(EstadoPagoPedido::Reembolsado);
    }

    /** E09-B, variante no revendible */
    public static function devolucionNoRevendible(MundoFinanciero $m): void
    {
        self::reembolsoTotalPorDevolucion($m, revendible: false);
    }

    /** E10-A (continúa de E02) */
    public static function reembolsoParcialBonificacion(MundoFinanciero $m): void
    {
        self::ventaEnLineaPagadaOpenpay($m);
        /** @var Venta $venta */
        $venta = $m->memoria['venta'];

        $nota = $m->paso(['VN' => -30000, 'CxC' => -34800, 'UB' => -30000], fn (): NotaCredito => app(CrearNotaCredito::class)->ejecutar(
            $venta, MotivoNotaCredito::Bonificacion, [['linea_venta_id' => $venta->lineas()->sole()->id, 'total_centavos' => 34800]], $m->usuario, 'bonificacion-1',
        ));

        expect([$nota->subtotal_centavos, $nota->impuesto_centavos, $nota->total_centavos])->toBe([30000, 4800, 34800])
            ->and(MovimientoInventario::query()->where('tipo', TipoMovimientoInventario::DevolucionCliente)->count())->toBe(0);

        $m->paso(['Cob' => -34800, 'Fop' => -34800, 'CxC' => 34800], fn () => app(RegistrarReembolso::class)->ejecutar(
            $m->memoria['pago'], 34800, MotivoReembolso::Bonificacion, $m->usuario, 'reembolso:bonificacion', $nota,
        ));

        expect(DocumentoSaldo::query()->where('origen_type', 'nota_credito')->sole()->saldo_centavos)->toBe(0);
    }

    /** E10-B */
    public static function reembolsoParcialAntesDeEntregar(MundoFinanciero $m): void
    {
        $pedido = $m->pedido();
        $pago = $m->cobrar($pedido, 116000, $m->openpay, MetodoPago::Tarjeta, 'openpay:descuento');
        app(GestionarPedidos::class)->ajustarDescuentoLinea($pedido->lineas()->sole(), 34800, $m->usuario);

        $m->paso(['Cob' => -34800, 'Fop' => -34800, 'Ant' => -34800], fn () => app(RegistrarReembolso::class)->ejecutar(
            $pago, 34800, MotivoReembolso::Bonificacion, $m->usuario, 'reembolso:previo',
        ));

        expect($pago->fresh()->saldo_no_aplicado_centavos)->toBe(81200);

        $venta = $m->paso(['VN' => 70000, 'Ant' => -81200, 'UB' => 30000, 'Inv' => -40000], fn () => $m->entregar($pedido));
        $linea = $venta->lineas()->sole();

        expect([$linea->importe_bruto_centavos, $linea->descuento_centavos, $linea->subtotal_centavos, $linea->impuesto_centavos, $linea->total_centavos])
            ->toBe([100000, 30000, 70000, 11200, 81200])
            ->and(AplicacionPago::query()->sole()->monto_centavos)->toBe(81200)
            ->and($pedido->fresh()->estado_pago)->toBe(EstadoPagoPedido::Pagado);
    }

    /** E11 */
    public static function ordenDeCompraSinEfectoFinanciero(MundoFinanciero $m): void
    {
        $material = $m->filamento;
        $orden = $m->paso([], fn (): OrdenCompra => self::ordenCompra($m, $material, '10000'));

        expect($orden->total_centavos)->toBe(406000)
            ->and(DocumentoSaldo::query()->count() + Pago::query()->count() + MovimientoFinanciero::query()->count())->toBe(0)
            ->and(MovimientoInventario::query()->where('articulo_inventario_id', $material->articulo_inventario_id)->count())->toBe(1);

        $m->memoria['material'] = $material;
        $m->memoria['orden'] = $orden;
    }

    /** E12 (continúa de E11), recepción parcial de 6 000 g y final de 4 000 g */
    public static function recepcionDeMateriales(MundoFinanciero $m): void
    {
        self::ordenDeCompraSinEfectoFinanciero($m);
        /** @var Material $material */
        $material = $m->memoria['material'];
        /** @var OrdenCompra $orden */
        $orden = $m->memoria['orden'];
        $linea = $orden->lineas()->sole();

        $recibir = function (string $cantidad) use ($m, $orden, $linea): DocumentoSaldo {
            $recepcion = app(RegistrarRecepcionCompra::class)->ejecutar($orden, [['linea_orden_compra_id' => $linea->id, 'cantidad' => $cantidad]], $m->almacen, '2026-12-15', $m->usuario);

            return app(RegistrarDocumentoCompra::class)->ejecutar($recepcion, $m->usuario);
        };

        $parcial = $m->paso(['CxP' => 243600, 'Inv' => 210000], fn () => $recibir('6000'));
        $final = $m->paso(['CxP' => 162400, 'Inv' => 140000], fn () => $recibir('4000'));
        $m->paso([], fn () => app(RegistrarDocumentoCompra::class)->ejecutar($final->origen, $m->usuario));

        expect([$parcial->subtotal_centavos, $parcial->impuesto_centavos, $parcial->total_centavos])->toBe([210000, 33600, 243600])
            ->and($parcial->naturaleza)->toBe(NaturalezaDocumento::PorPagar)
            ->and($parcial->categoria->clave)->toBe('inventario_materiales')
            ->and($parcial->total_centavos + $final->total_centavos)->toBe(406000)
            ->and($material->articulo->fresh()->costo_promedio)->toBe('35.833333')
            ->and(DocumentoSaldo::query()->count())->toBe(2);

        $m->memoria['documentos_compra'] = [$parcial, $final];
    }

    /** E13 (continúa de E12), pago parcial y final */
    public static function pagoPosteriorAlProveedor(MundoFinanciero $m): void
    {
        self::recepcionDeMateriales($m);
        [$parcial, $final] = $m->memoria['documentos_compra'];
        $pagar = fn (DocumentoSaldo $documento, int $monto, string $clave): Pago => app(PagarDocumento::class)->ejecutar($documento, $m->banco, MetodoPago::Transferencia, $monto, CarbonImmutable::now(), $clave, $m->usuario);

        $m->paso(['Fop' => -200000, 'CxP' => -200000], fn () => $pagar($parcial, 200000, 'proveedor-1'));

        expect([$parcial->fresh()->estado, $parcial->fresh()->saldo_centavos])->toBe([EstadoDocumentoSaldo::Parcial, 43600])
            ->and(fn () => $pagar($parcial, 43601, 'proveedor-excedente'))->toThrow(ValidationException::class)
            ->and(Pago::query()->count())->toBe(1);

        $pago = $m->paso(['Fop' => -206000, 'CxP' => -206000], function () use ($pagar, $parcial, $final): Pago {
            $pagar($parcial, 43600, 'proveedor-2');

            return $pagar($final, 162400, 'proveedor-3');
        });

        expect($final->fresh()->estado)->toBe(EstadoDocumentoSaldo::Liquidado)
            ->and($pago->movimiento->categoria->clave)->toBe('inventario_materiales');
    }

    /** E14 (continúa de E02) */
    public static function comisionOpenpayAlConciliar(MundoFinanciero $m): void
    {
        self::ventaEnLineaPagadaOpenpay($m);
        $registrar = fn (): DocumentoSaldo => app(RegistrarGasto::class)->ejecutar(
            CategoriaFinanciera::sistema('comisiones_pasarela'), 'Comisión del cargo openpay:intento-1', CarbonImmutable::now(), 3614, 578, $m->usuario,
            pagoContado: ['cuenta' => $m->openpay, 'metodo' => MetodoPago::Otro, 'clave_idempotencia' => 'conciliacion:linea-1:pago'],
            claveIdempotencia: 'conciliacion:linea-1',
        );

        $documento = $m->paso(['Fop' => -4192, 'GO' => 3614], $registrar);
        $m->paso([], $registrar);

        expect($documento->estado)->toBe(EstadoDocumentoSaldo::Liquidado)
            ->and(app(IndicadoresFinancieros::class)->cobros($m->rango()))->toBe(116000)
            ->and(app(IndicadoresFinancieros::class)->ventasNetas($m->rango()))->toBe(100000);
    }

    /** E15 (continúa de E02 + E14) */
    public static function liquidacionOpenpayABanco(MundoFinanciero $m): void
    {
        self::comisionOpenpayAlConciliar($m);
        $m->paso([], fn () => app(GestionarTransferenciasInternas::class)->registrar($m->openpay, $m->banco, 111808, CarbonImmutable::now(), 'liquidacion-1', $m->usuario));
        $servicio = app(IndicadoresFinancieros::class);

        expect($servicio->saldoCuenta($m->openpay))->toBe(0)
            ->and($servicio->saldoCuenta($m->banco))->toBe(111808)
            ->and($servicio->cobros($m->rango()))->toBe(116000)
            ->and($servicio->flujoEfectivo($m->rango(), $m->openpay)['ninguna'])->toBe(-111808);
    }

    /** E16 */
    public static function transferenciaInterna(MundoFinanciero $m): void
    {
        $transferencias = app(GestionarTransferenciasInternas::class);
        $transferencia = $m->paso([], fn () => $transferencias->registrar($m->banco, $m->caja, 500000, CarbonImmutable::now(), 'fondo-caja', $m->usuario));
        $servicio = app(IndicadoresFinancieros::class);

        expect($transferencia->movimientos()->count())->toBe(2)
            ->and([$servicio->saldoCuenta($m->banco), $servicio->saldoCuenta($m->caja)])->toBe([-500000, 500000])
            ->and(fn () => $transferencias->registrar($m->caja, $m->caja, 100, CarbonImmutable::now(), 'misma', $m->usuario))->toThrow(ValidationException::class);

        $m->paso([], fn () => $transferencias->cancelar($transferencia, 'Captura duplicada', $m->usuario));

        expect(MovimientoFinanciero::query()->whereNotNull('revierte_a_id')->count())->toBe(2)
            ->and([$servicio->saldoCuenta($m->banco), $servicio->saldoCuenta($m->caja)])->toBe([0, 0]);
    }

    /** E17 */
    public static function aportacionDeCapital(MundoFinanciero $m): void
    {
        $pago = $m->paso(['Ffin' => 10000000], fn () => app(RegistrarFinanciamiento::class)->registrarAportacion($m->banco, 10000000, CarbonImmutable::now(), 'aportacion-1', $m->usuario));

        expect($pago->saldo_no_aplicado_centavos)->toBe(0)
            ->and(DocumentoSaldo::query()->count())->toBe(0);
    }

    /** E18 */
    public static function prestamoRecepcionInteresesYAbono(MundoFinanciero $m): void
    {
        $prestamo = $m->paso(['Ffin' => 5000000, 'Pres' => 5000000], fn () => app(RegistrarFinanciamiento::class)->recibirPrestamo(
            $m->banco, 5000000, CarbonImmutable::now(), 'Crédito simple', 'prestamo-1', $m->usuario,
        ));

        expect($prestamo->naturaleza)->toBe(NaturalezaDocumento::Prestamo)
            ->and($prestamo->origen)->toBeInstanceOf(Pago::class);

        $m->paso(['Ffin' => -62500, 'RF' => -62500], fn () => app(RegistrarGasto::class)->ejecutar(
            CategoriaFinanciera::sistema('intereses_prestamos'), 'Intereses de diciembre', CarbonImmutable::now(), 62500, 0, $m->usuario,
            pagoContado: ['cuenta' => $m->banco, 'metodo' => MetodoPago::Transferencia, 'clave_idempotencia' => 'intereses-1'],
        ));

        $m->paso(['Ffin' => -500000, 'Pres' => -500000], fn () => app(PagarDocumento::class)->ejecutar($prestamo, $m->banco, MetodoPago::Transferencia, 500000, CarbonImmutable::now(), 'abono-1', $m->usuario));

        expect([$prestamo->fresh()->saldo_centavos, $prestamo->fresh()->estado])->toBe([4500000, EstadoDocumentoSaldo::Parcial])
            ->and(app(IndicadoresFinancieros::class)->cuentasPorPagar())->toBe(0);
    }

    /** E19 T1 (la depreciación de T2 depende del módulo de maquinaria) */
    public static function compraDeMaquinaria(MundoFinanciero $m): void
    {
        $documento = $m->paso(['Finv' => -1740000], fn () => app(RegistrarGasto::class)->ejecutar(
            CategoriaFinanciera::sistema('maquinaria'), 'Láser CO2', CarbonImmutable::now(), 1500000, 240000, $m->usuario,
            pagoContado: ['cuenta' => $m->banco, 'metodo' => MetodoPago::Transferencia, 'clave_idempotencia' => 'laser-1'],
        ));

        expect($documento->estado)->toBe(EstadoDocumentoSaldo::Liquidado);
    }

    /** E21-A */
    public static function mermaDeAlmacen(MundoFinanciero $m): void
    {
        $acrilico = $m->acrilico;

        $m->paso(['GO' => 12000, 'Inv' => -12000], fn () => app(ServicioInventario::class)->registrar($acrilico->articulo, $m->almacen, TipoMovimientoInventario::Merma, '1', motivo: 'Lámina rayada'));

        expect(DocumentoSaldo::query()->count() + MovimientoFinanciero::query()->count())->toBe(0);
    }

    /** E05 */
    public static function pedidoPagadoAntesDeFabricar(MundoFinanciero $m): void
    {
        $pedido = self::pedidoFabricado($m);
        $pago = $m->paso(['Cob' => 116000, 'Fop' => 116000, 'Ant' => 116000], fn (): Pago => $m->cobrar($pedido, 116000, $m->openpay, MetodoPago::Tarjeta, 'openpay:intento-p'));
        $linea = $pedido->lineas()->sole();

        $orden = $m->paso([], function () use ($m, $linea): OrdenProduccion {
            $crear = app(CrearOrdenProduccion::class);
            $ordenes = app(GestionarOrdenesProduccion::class);
            $orden = $crear->desdeLineaPedido($linea, $m->usuario);
            $ordenes->planificar($orden, $m->usuario);
            $ordenes->liberar($orden, $m->usuario);
            $ordenes->iniciar($orden, $m->usuario);
            $ordenes->enviarAControlCalidad($orden, '1', [], $m->usuario);

            return $ordenes->terminar($orden, '1', $m->usuario);
        });

        expect(app(CrearOrdenProduccion::class)->desdeLineaPedido($linea, $m->usuario)->id)->toBe($orden->id)
            ->and([$orden->origen, $orden->linea_pedido_id, $orden->numero_division, $orden->estado])->toBe([OrigenOrdenProduccion::LineaPedido, $linea->id, 1, EstadoOrdenProduccion::Terminada])
            ->and((int) $orden->consumos()->sum('costo_total_centavos'))->toBe(40000)
            ->and((int) MovimientoInventario::query()->where('tipo', TipoMovimientoInventario::ConsumoProduccion)->sum('costo_total_centavos'))->toBe(-40000)
            ->and(MovimientoInventario::query()->where('clave_idempotencia', "op:{$orden->id}:entrada")->sole()->costo_total_centavos)->toBe(40000)
            ->and(Venta::query()->count() + DocumentoSaldo::query()->count())->toBe(0)
            ->and($pago->fresh()->saldo_no_aplicado_centavos)->toBe(116000);

        $venta = $m->paso(['VN' => 100000, 'UB' => 60000, 'Ant' => -116000, 'Inv' => -40000], fn () => $m->entregar($pedido->fresh()));

        expect($m->documentoDe($venta)->estado)->toBe(EstadoDocumentoSaldo::Liquidado)
            ->and(MovimientoInventario::query()->where('tipo', TipoMovimientoInventario::SalidaVenta)->sole()->costo_total_centavos)->toBe(-40000);
    }

    /** E07-B */
    public static function cancelacionConProduccionEnProceso(MundoFinanciero $m): void
    {
        $pedido = self::pedidoFabricado($m);
        $ordenes = app(GestionarOrdenesProduccion::class);

        $orden = $m->paso([], function () use ($m, $pedido, $ordenes): OrdenProduccion {
            $orden = app(CrearOrdenProduccion::class)->desdeLineaPedido($pedido->lineas()->sole(), $m->usuario);
            $ordenes->planificar($orden, $m->usuario);
            $ordenes->liberar($orden, $m->usuario);

            return $ordenes->iniciar($orden, $m->usuario);
        });

        expect(app(IndicadoresFinancieros::class)->produccionEnProceso())->toBe(40000);

        $m->paso(['GO' => 40000, 'Inv' => -40000], fn () => app(CancelarPedidoConProduccion::class)->ejecutar($pedido, 'Cliente desistió', $m->usuario));

        expect($pedido->fresh()->estado)->toBe(EstadoPedido::Cancelado)
            ->and($orden->fresh()->estado)->toBe(EstadoOrdenProduccion::Cancelada)
            ->and((int) MovimientoInventario::query()->where('tipo', TipoMovimientoInventario::Merma)->sum('costo_total_centavos'))->toBe(-40000)
            ->and(MovimientoInventario::query()->where('clave_idempotencia', "op:{$orden->id}:merma:1")->exists())->toBeTrue()
            ->and(Venta::query()->count() + DocumentoSaldo::query()->count() + Pago::query()->count() + MovimientoFinanciero::query()->count())->toBe(0);
    }

    /** E19 T1 + T2: 6 000 min de uso = 100 h × (1350000 / 5000). */
    public static function compraDeMaquinariaYDepreciacion(MundoFinanciero $m): void
    {
        self::compraDeMaquinaria($m);
        $maquina = Maquina::factory()->create(['costo_adquisicion_centavos' => 1500000, 'valor_residual_centavos' => 150000, 'vida_util_horas' => '5000']);
        $conteo = DocumentoSaldo::query()->count() + Pago::query()->count() + MovimientoFinanciero::query()->count();

        $m->paso(['GO' => 27000], fn () => app(RegistrarUsoMaquina::class)->ejecutar($maquina, CarbonImmutable::now()->subMinutes(6000), CarbonImmutable::now()));

        expect(app(IndicadoresFinancieros::class)->depreciacion($m->rango()))->toBe(27000)
            ->and(DocumentoSaldo::query()->count() + Pago::query()->count() + MovimientoFinanciero::query()->count())->toBe($conteo);
    }

    /** E20: la OP de 10 Q consume 1 260 g × 35 + 10 × 800 al iniciar y registra 1 300 g reales antes del cierre. */
    public static function consumoDeInventarioEnProduccion(MundoFinanciero $m): void
    {
        $ordenes = app(GestionarOrdenesProduccion::class);

        $orden = $m->paso([], function () use ($m, $ordenes): OrdenProduccion {
            $orden = app(CrearOrdenProduccion::class)->paraStock($m->fabricadoQ, '10', $m->almacen, $m->usuario);
            $ordenes->planificar($orden, $m->usuario);
            $ordenes->liberar($orden, $m->usuario);

            return $ordenes->iniciar($orden, $m->usuario);
        });
        $filamento = $orden->consumos()->where('tipo', TipoComponenteReceta::Material)->sole();

        expect(MovimientoInventario::query()->where('tipo', TipoMovimientoInventario::ConsumoProduccion)->orderBy('id')->pluck('costo_total_centavos')->all())->toBe([-44100, -8000])
            ->and([$filamento->cantidad_estimada, $filamento->costo_unitario_centavos, $filamento->costo_total_centavos])->toBe(['1260.0000', '35.000000', 44100])
            ->and(fn () => $ordenes->iniciar($orden, $m->usuario))->toThrow(ValidationException::class);

        $m->paso([], fn () => $ordenes->registrarConsumoReal($orden, [$filamento->id => '1300'], $m->usuario));

        expect(MovimientoInventario::query()->where('clave_idempotencia', "op:{$orden->id}:ajuste:{$filamento->componente_receta_id}")->sole()->costo_total_centavos)->toBe(-1400)
            ->and([$filamento->fresh()->cantidad_real, $filamento->fresh()->costo_total_centavos])->toBe(['1300.0000', 45500])
            ->and(app(IndicadoresFinancieros::class)->produccionEnProceso())->toBe(53500)
            ->and(DocumentoSaldo::query()->count() + MovimientoFinanciero::query()->count())->toBe(0);

        $m->memoria['orden_q'] = $orden;
    }

    /** E21 A + B: además de la lámina, la OP de E20 se cancela en proceso con 53500 consumidos. */
    public static function mermaDeAlmacenYDeProduccion(MundoFinanciero $m): void
    {
        self::mermaDeAlmacen($m);
        self::consumoDeInventarioEnProduccion($m);
        /** @var OrdenProduccion $orden */
        $orden = $m->memoria['orden_q'];

        $m->paso(['GO' => 53500, 'Inv' => -53500], fn () => app(GestionarOrdenesProduccion::class)->cancelar($orden, 'Falla de calidad irrecuperable', $m->usuario));

        expect($orden->fresh()->costo_merma_centavos)->toBe(53500)
            ->and(app(IndicadoresFinancieros::class)->produccionEnProceso())->toBe(0)
            ->and(DocumentoSaldo::query()->count() + MovimientoFinanciero::query()->count())->toBe(0);
    }

    /** E22 (terminación): entra el producto terminado al costo capitalizable real; con E20 forma R11. */
    public static function produccionTerminada(MundoFinanciero $m): void
    {
        if (! isset($m->memoria['orden_q'])) {
            self::consumoDeInventarioEnProduccion($m);
        }

        /** @var OrdenProduccion $orden */
        $orden = $m->memoria['orden_q'];
        $ordenes = app(GestionarOrdenesProduccion::class);
        $m->paso([], function () use ($m, $orden, $ordenes): OrdenProduccion {
            $ordenes->enviarAControlCalidad($orden, '10', [], $m->usuario);

            return $ordenes->terminar($orden, '10', $m->usuario);
        });
        $entrada = MovimientoInventario::query()->where('clave_idempotencia', "op:{$orden->id}:entrada")->sole();

        expect([$entrada->tipo, $entrada->cantidad, $entrada->costo_unitario, $entrada->costo_total_centavos])->toBe([TipoMovimientoInventario::EntradaProduccion, '10.0000', '5350.000000', 53500])
            ->and([$orden->fresh()->estado, $orden->fresh()->cantidad_aprobada])->toBe([EstadoOrdenProduccion::Terminada, '10.0000'])
            ->and(app(IndicadoresFinancieros::class)->produccionEnProceso())->toBe(0);
    }

    /** E22 completo: terminación y venta de 1 Q de contado en CAJA (como E01). */
    public static function costoDeProduccionCapitalizable(MundoFinanciero $m): void
    {
        self::produccionTerminada($m);

        $venta = $m->paso(['VN' => 10000, 'Cob' => 11600, 'Fop' => 11600, 'UB' => 4650, 'Inv' => -5350], fn (): Venta => app(RegistrarVentaContado::class)->ejecutar(
            [['variante' => $m->fabricadoQ, 'cantidad' => '1']], $m->caja, MetodoPago::Efectivo, $m->usuario, 'ticket-q',
        ));

        expect([$venta->subtotal_centavos, $venta->impuesto_centavos, $venta->total_centavos])->toBe([10000, 1600, 11600])
            ->and(MovimientoInventario::query()->where('tipo', TipoMovimientoInventario::SalidaVenta)->sole()->costo_total_centavos)->toBe(-5350);
    }

    /** Pedido confirmado de 1 P (fabricado sobre pedido). */
    private static function pedidoFabricado(MundoFinanciero $m): Pedido
    {
        $pedidos = app(GestionarPedidos::class);

        return $pedidos->confirmar($pedidos->crear($m->cliente, CanalPedido::TiendaEnLinea, [['variante' => $m->fabricadoP, 'cantidad' => '1']], 0, $m->usuario), $m->usuario);
    }

    /** E12 de apoyo: 10 000 g a 35 centavos/g con impuesto de 16 %. */
    private static function ordenCompra(MundoFinanciero $m, Material $material, string $cantidad): OrdenCompra
    {
        $ordenes = app(GestionarOrdenesCompra::class);
        $orden = $ordenes->crear([
            'proveedor_id' => Proveedor::factory()->create()->id,
            'almacen_id' => $m->almacen->id,
            'fecha_emision' => '2026-12-14',
            'lineas' => [[
                'articulo_inventario_id' => $material->articulo_inventario_id,
                'cantidad' => $cantidad,
                'costo_unitario' => '35',
                'impuesto_id' => Impuesto::factory()->create(['tasa' => '0.160000'])->id,
            ]],
        ], $m->usuario);
        $ordenes->enviar($orden);

        return $orden->fresh();
    }
}
