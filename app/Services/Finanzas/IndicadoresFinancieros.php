<?php

namespace App\Services\Finanzas;

use App\Enums\ConceptoLinea;
use App\Enums\DireccionPago;
use App\Enums\EstadoAplicacion;
use App\Enums\EstadoDocumentoSaldo;
use App\Enums\EstadoPago;
use App\Enums\EstadoReembolso;
use App\Enums\NaturalezaDocumento;
use App\Enums\SeccionFlujo;
use App\Enums\TipoMovimientoFinanciero;
use App\Enums\TipoMovimientoInventario;
use App\Enums\TipoPago;
use App\Enums\TipoResultado;
use App\Models\CategoriaFinanciera;
use App\Models\CuentaFinanciera;
use App\Models\DocumentoSaldo;
use App\Models\OrdenProduccion;
use App\Models\PeriodoFinanciero;
use App\Models\Presupuesto;
use App\Models\TransferenciaInterna;
use App\Support\Decimal;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * ÚNICA fuente de fórmulas financieras (FINANCIAL_RULES §8–9). Dashboard, reportes, cierres de periodo,
 * exportaciones y API la consumen; ningún controlador ni componente recalcula.
 *
 * - Indicadores de periodo reciben un `RangoComercial` (días comerciales en America/Mexico_City → UTC, [desde, hasta)).
 * - Indicadores de saldo (CxC, anticipos, CxP, préstamos, inventario) se calculan **al corte** (instante exclusivo)
 *   reconstruyendo el saldo desde aplicaciones y reembolsos, para que la instantánea de un periodo cerrado no cambie.
 * - Todo en centavos enteros; márgenes con BCMath a escala 6.
 *
 * Decisión documentada en FINANCIAL_RULES §9: «Ventas brutas» = Σ `lineas_venta.importe_bruto_centavos` (base sin
 * impuestos antes de descuentos, redondeada por línea). Coincide con Σ cantidad × precio_unitario cuando el precio no
 * incluye impuestos y evita diferencias de un centavo cuando sí los incluye.
 */
class IndicadoresFinancieros
{
    public function ventasBrutas(RangoComercial $rango): int
    {
        return $this->sumaLineasVenta($rango, 'importe_bruto_centavos');
    }

    public function descuentos(RangoComercial $rango): int
    {
        return $this->sumaLineasVenta($rango, 'descuento_centavos');
    }

    /**
     * Ingresos por envío cobrado (incluidos en ventas; se reportan separados, §6).
     */
    public function ingresosEnvio(RangoComercial $rango): int
    {
        return (int) DB::table('lineas_venta')
            ->join('ventas', 'ventas.id', '=', 'lineas_venta.venta_id')
            ->where('lineas_venta.concepto', ConceptoLinea::Envio->value)
            ->where('ventas.reconocida_en', '>=', $rango->desde)->where('ventas.reconocida_en', '<', $rango->hasta)
            ->sum('lineas_venta.subtotal_centavos');
    }

    public function devoluciones(RangoComercial $rango): int
    {
        return (int) DB::table('lineas_nota_credito')
            ->join('notas_credito', 'notas_credito.id', '=', 'lineas_nota_credito.nota_credito_id')
            ->where('notas_credito.fecha', '>=', $rango->desde)->where('notas_credito.fecha', '<', $rango->hasta)
            ->sum('lineas_nota_credito.subtotal_centavos');
    }

    public function ventasNetas(RangoComercial $rango): int
    {
        return $this->ventasBrutas($rango) - $this->descuentos($rango) - $this->devoluciones($rango);
    }

    /**
     * Σ costo de salidas por venta − costo de devoluciones reingresadas (movimientos de inventario, §9).
     */
    public function costoVentas(RangoComercial $rango): int
    {
        $salidas = $this->costoMovimientosInventario($rango, [TipoMovimientoInventario::SalidaVenta]);
        $devoluciones = $this->costoMovimientosInventario($rango, [TipoMovimientoInventario::DevolucionCliente]);

        return -$salidas - $devoluciones;
    }

    public function utilidadBruta(RangoComercial $rango): int
    {
        return $this->ventasNetas($rango) - $this->costoVentas($rango);
    }

    /**
     * Mermas y producto dañado valuados al costo (gasto operativo del periodo, no costo de ventas).
     */
    public function mermas(RangoComercial $rango): int
    {
        return -$this->costoMovimientosInventario($rango, [TipoMovimientoInventario::Merma, TipoMovimientoInventario::ProductoDanado]);
    }

    /**
     * Depreciación gerencial por horas de uso (§2.2): por máquina, minutos de `registros_uso_maquina` vigentes
     * (no anulados) / 60 × (costo_adquisicion − valor_residual) / vida_util_horas.
     *
     * El uso cuenta en el periodo de su `inicio`. Para que Σ periodos = total sin deriva de redondeo y nunca se
     * supere lo depreciable, se calcula acumulada: dep(rango) = min(D, round(acumulado al fin)) − min(D, round(acumulado
     * al inicio)), con D = costo − residual y redondeo half-up a centavo por máquina. Máquinas sin costo o sin vida
     * útil no deprecian (no se inventa un valor). No crea documento, pago ni movimiento financiero.
     */
    public function depreciacion(RangoComercial $rango): int
    {
        $maquinas = DB::table('maquinas')
            ->whereNotNull('costo_adquisicion_centavos')
            ->where('vida_util_horas', '>', 0)
            ->get(['id', 'costo_adquisicion_centavos', 'valor_residual_centavos', 'vida_util_horas']);

        $minutosHasta = fn (CarbonInterface $corte): array => DB::table('registros_uso_maquina')
            ->whereNull('anulado_en')
            ->where('inicio', '<', $corte)
            ->groupBy('maquina_id')
            ->selectRaw('maquina_id, SUM(minutos) AS minutos')
            ->pluck('minutos', 'maquina_id')
            ->all();

        $antes = $minutosHasta($rango->desde);
        $hasta = $minutosHasta($rango->hasta);
        $total = 0;

        foreach ($maquinas as $maquina) {
            $depreciable = max(0, (int) $maquina->costo_adquisicion_centavos - (int) ($maquina->valor_residual_centavos ?? 0));
            $tasaPorMinuto = Decimal::dividir((string) $depreciable, Decimal::multiplicar((string) $maquina->vida_util_horas, '60', 8), 12);
            $acumulada = fn (array $minutos): int => min($depreciable, Decimal::redondearEntero(Decimal::multiplicar(
                Decimal::normalizar((string) ($minutos[$maquina->id] ?? '0')), $tasaPorMinuto, 8,
            )));

            $total += $acumulada($hasta) - $acumulada($antes);
        }

        return $total;
    }

    public function gastosOperativos(RangoComercial $rango): int
    {
        return $this->sumaDocumentosPorPagar($rango, [TipoResultado::GastoOperativo], 'subtotal_centavos')
            + $this->mermas($rango)
            + $this->depreciacion($rango);
    }

    public function utilidadOperativa(RangoComercial $rango): int
    {
        return $this->utilidadBruta($rango) - $this->gastosOperativos($rango);
    }

    public function gastosFinancieros(RangoComercial $rango): int
    {
        return $this->sumaDocumentosPorPagar($rango, [TipoResultado::GastoFinanciero], 'subtotal_centavos');
    }

    public function resultadoFinanciero(RangoComercial $rango): int
    {
        return -$this->gastosFinancieros($rango);
    }

    /**
     * Cobros netos: cobros a clientes (las reversas restan) − reembolsos a clientes, por `fecha_pago` (§9).
     */
    public function cobros(RangoComercial $rango): int
    {
        $suma = fn (TipoPago $tipo, DireccionPago $positiva): int => (int) DB::table('pagos')
            ->where('tipo', $tipo->value)
            ->where('fecha_pago', '>=', $rango->desde)->where('fecha_pago', '<', $rango->hasta)
            ->selectRaw('COALESCE(SUM(CASE WHEN direccion = ? THEN monto_centavos ELSE -monto_centavos END), 0) AS total', [$positiva->value])
            ->value('total');

        return $suma(TipoPago::CobroCliente, DireccionPago::Entrada) - $suma(TipoPago::ReembolsoCliente, DireccionPago::Salida);
    }

    /**
     * Flujo de efectivo por sección desde `movimientos_financieros`. En vista consolidada (sin cuenta) se excluyen
     * las transferencias internas; por cuenta se incluyen.
     *
     * @return array{operacion: int, inversion: int, financiamiento: int, ninguna: int, neto: int}
     */
    public function flujoEfectivo(RangoComercial $rango, ?CuentaFinanciera $cuenta = null): array
    {
        $filas = DB::table('movimientos_financieros')
            ->join('categorias_financieras', 'categorias_financieras.id', '=', 'movimientos_financieros.categoria_financiera_id')
            ->where('fecha_movimiento', '>=', $rango->desde)->where('fecha_movimiento', '<', $rango->hasta)
            ->when($cuenta, fn (Builder $q, CuentaFinanciera $c) => $q->where('cuenta_financiera_id', $c->id))
            ->when($cuenta === null, fn (Builder $q) => $q->where('origen_type', '!=', (new TransferenciaInterna)->getMorphClass()))
            ->groupBy('categorias_financieras.seccion_flujo')
            ->selectRaw('categorias_financieras.seccion_flujo AS seccion, SUM(CASE WHEN movimientos_financieros.tipo = ? THEN monto_centavos ELSE -monto_centavos END) AS total', [TipoMovimientoFinanciero::Entrada->value])
            ->pluck('total', 'seccion');

        $resultado = [];

        foreach (SeccionFlujo::cases() as $seccion) {
            $resultado[$seccion->value] = (int) ($filas[$seccion->value] ?? 0);
        }

        $resultado['neto'] = array_sum($resultado);

        return $resultado;
    }

    /**
     * Flujo de operación por la fórmula de conciliación de §9 (identidad G4). Debe coincidir con
     * `flujoEfectivo()['operacion']` cuando todos los hechos pasan por este modelo.
     */
    public function flujoOperacionConciliado(RangoComercial $rango): int
    {
        $delta = fn (callable $saldo): int => $saldo($rango->hasta) - $saldo($rango->desde);

        return $this->utilidadOperativa($rango)
            + $this->depreciacion($rango)
            - $delta(fn (CarbonInterface $c): int => $this->cuentasPorCobrar($c))
            + $delta(fn (CarbonInterface $c): int => $this->anticipos($c))
            + $delta(fn (CarbonInterface $c): int => $this->cuentasPorPagar($c, soloOperativas: true))
            - $delta(fn (CarbonInterface $c): int => $this->inventario($c))
            + $this->impuestosTrasladados($rango)
            - $this->impuestosAcreditables($rango);
    }

    public function impuestosTrasladados(RangoComercial $rango): int
    {
        $ventas = (int) DB::table('ventas')->where('reconocida_en', '>=', $rango->desde)->where('reconocida_en', '<', $rango->hasta)->sum('impuesto_centavos');
        $notas = (int) DB::table('notas_credito')->where('fecha', '>=', $rango->desde)->where('fecha', '<', $rango->hasta)->sum('impuesto_centavos');

        return $ventas - $notas;
    }

    /**
     * Impuestos de documentos por pagar de operación (sin activo fijo ni gasto financiero).
     */
    public function impuestosAcreditables(RangoComercial $rango): int
    {
        return $this->sumaDocumentosPorPagar($rango, [TipoResultado::GastoOperativo, TipoResultado::Inventario, TipoResultado::Costo], 'impuesto_centavos');
    }

    public function cuentasPorCobrar(?CarbonInterface $corte = null): int
    {
        return $this->saldoDocumentosAlCorte(NaturalezaDocumento::PorCobrar, $corte ?? $this->ahora());
    }

    public function cuentasPorPagar(?CarbonInterface $corte = null, bool $soloOperativas = false): int
    {
        return $this->saldoDocumentosAlCorte(NaturalezaDocumento::PorPagar, $corte ?? $this->ahora(), $soloOperativas);
    }

    public function prestamos(?CarbonInterface $corte = null): int
    {
        return $this->saldoDocumentosAlCorte(NaturalezaDocumento::Prestamo, $corte ?? $this->ahora());
    }

    /**
     * Anticipos y saldos a favor al corte: monto − aplicaciones − reembolsos sin nota de crédito, de los cobros
     * vigentes a esa fecha.
     */
    public function anticipos(?CarbonInterface $corte = null): int
    {
        $corte ??= $this->ahora();
        $vigentes = fn (Builder $q): Builder => $q
            ->where('pagos.tipo', TipoPago::CobroCliente->value)
            ->where('pagos.direccion', DireccionPago::Entrada->value)
            ->whereNull('pagos.revierte_a_id')
            ->where('pagos.fecha_pago', '<', $corte)
            ->where(fn (Builder $q) => $q->where('pagos.estado', EstadoPago::Registrado->value)->orWhere('pagos.cancelado_en', '>=', $corte));

        $cobrado = (int) $vigentes(DB::table('pagos'))->sum('pagos.monto_centavos');

        $aplicado = (int) $vigentes(DB::table('aplicaciones_pago')->join('pagos', 'pagos.id', '=', 'aplicaciones_pago.pago_id'))
            ->where('aplicaciones_pago.estado', EstadoAplicacion::Activa->value)
            ->where('aplicaciones_pago.aplicado_en', '<', $corte)
            ->sum('aplicaciones_pago.monto_centavos');

        $reembolsado = (int) $vigentes(DB::table('reembolsos')->join('pagos', 'pagos.id', '=', 'reembolsos.pago_origen_id'))
            ->join('pagos AS salida', 'salida.id', '=', 'reembolsos.pago_salida_id')
            ->whereNull('reembolsos.nota_credito_id')
            ->where('reembolsos.estado', EstadoReembolso::Procesado->value)
            ->where('salida.fecha_pago', '<', $corte)
            ->sum('reembolsos.monto_centavos');

        return $cobrado - $aplicado - $reembolsado;
    }

    /**
     * Valor del inventario al corte: Σ costo con signo de los movimientos de inventario + producción en proceso.
     */
    public function inventario(?CarbonInterface $corte = null): int
    {
        $corte ??= $this->ahora();

        return (int) DB::table('movimientos_inventario')->where('created_at', '<', $corte)->sum('costo_total_centavos')
            + $this->produccionEnProceso($corte);
    }

    /**
     * Producción en proceso al corte (§9, PRODUCTION.md §10.2-4): material que salió del almacén hacia OP que a esa
     * fecha no estaban finalizadas = − Σ costo de los movimientos de inventario originados por esas OP (consumos,
     * ajustes y reintegros) hasta el corte. Equivale a Σ `consumos_orden_produccion.costo_total_centavos` de las OP
     * no finales, pero reconstruido desde los movimientos para que un corte histórico no cambie.
     */
    public function produccionEnProceso(?CarbonInterface $corte = null): int
    {
        $corte ??= $this->ahora();

        return -(int) DB::table('movimientos_inventario')
            ->join('ordenes_produccion', 'ordenes_produccion.id', '=', 'movimientos_inventario.origen_id')
            ->where('movimientos_inventario.origen_type', (new OrdenProduccion)->getMorphClass())
            ->where('movimientos_inventario.created_at', '<', $corte)
            ->where(fn (Builder $q) => $q->whereNull('ordenes_produccion.finalizada_en')->orWhere('ordenes_produccion.finalizada_en', '>=', $corte))
            ->sum('movimientos_inventario.costo_total_centavos');
    }

    public function saldoCuenta(CuentaFinanciera $cuenta, ?CarbonInterface $corte = null): int
    {
        $movimientos = (int) DB::table('movimientos_financieros')
            ->where('cuenta_financiera_id', $cuenta->id)
            ->where('fecha_movimiento', '<', $corte ?? $this->ahora())
            ->selectRaw('COALESCE(SUM(CASE WHEN tipo = ? THEN monto_centavos ELSE -monto_centavos END), 0) AS total', [TipoMovimientoFinanciero::Entrada->value])
            ->value('total');

        return $cuenta->saldo_inicial_centavos + $movimientos;
    }

    /**
     * Margen bruto sobre ventas netas (fracción decimal escala 6), null si no hubo ventas.
     */
    public function margenBruto(RangoComercial $rango): ?string
    {
        return self::margen($this->ventasNetas($rango), $this->costoVentas($rango));
    }

    /**
     * margen = (precio neto − costo) / precio neto (§8). Fracción con escala 6; null si el precio es 0.
     */
    public static function margen(int $precioNetoCentavos, int $costoCentavos): ?string
    {
        return $precioNetoCentavos === 0 ? null : Decimal::dividir((string) ($precioNetoCentavos - $costoCentavos), (string) $precioNetoCentavos);
    }

    /**
     * markup = (precio neto − costo) / costo (§8). Fracción con escala 6; null si el costo es 0.
     */
    public static function markup(int $precioNetoCentavos, int $costoCentavos): ?string
    {
        return $costoCentavos === 0 ? null : Decimal::dividir((string) ($precioNetoCentavos - $costoCentavos), (string) $costoCentavos);
    }

    /**
     * Precio desde margen objetivo: costo / (1 − margen), half-up a centavo.
     */
    public static function precioDesdeMargen(int $costoCentavos, string $margen): int
    {
        return Decimal::redondearEntero(Decimal::dividir((string) $costoCentavos, Decimal::restar('1', $margen, Decimal::ESCALA_COSTO)));
    }

    /**
     * Precio desde markup objetivo: costo × (1 + markup), half-up a centavo.
     */
    public static function precioDesdeMarkup(int $costoCentavos, string $markup): int
    {
        return Decimal::redondearEntero(Decimal::multiplicar((string) $costoCentavos, Decimal::sumar('1', $markup, Decimal::ESCALA_COSTO)));
    }

    /**
     * Fracción decimal → porcentaje con 2 decimales para presentación (half-up): "0.400000" → "40.00".
     */
    public static function porcentaje(?string $fraccion): ?string
    {
        if ($fraccion === null) {
            return null;
        }

        $valor = Decimal::multiplicar($fraccion, '100', 6);

        return Decimal::sumar($valor, str_starts_with($valor, '-') ? '-0.005' : '0.005', 2);
    }

    /**
     * Estado de resultados gerencial del rango (no es contabilidad fiscal).
     *
     * @return array<string, int|string|null|array<string, int>>
     */
    public function estadoResultados(RangoComercial $rango): array
    {
        $ventasNetas = $this->ventasNetas($rango);
        $costo = $this->costoVentas($rango);
        $utilidadBruta = $ventasNetas - $costo;
        $gastos = $this->gastosOperativos($rango);
        $utilidadOperativa = $utilidadBruta - $gastos;
        $resultadoFinanciero = $this->resultadoFinanciero($rango);

        return [
            'ventas_brutas' => $this->ventasBrutas($rango),
            'descuentos' => $this->descuentos($rango),
            'devoluciones' => $this->devoluciones($rango),
            'ventas_netas' => $ventasNetas,
            'ingresos_envio' => $this->ingresosEnvio($rango),
            'costo_ventas' => $costo,
            'utilidad_bruta' => $utilidadBruta,
            'gastos_operativos' => $gastos,
            'gastos_operativos_detalle' => $this->gastosPorCategoria($rango, [TipoResultado::GastoOperativo]) + ['mermas' => $this->mermas($rango), 'depreciacion' => $this->depreciacion($rango)],
            'utilidad_operativa' => $utilidadOperativa,
            'gastos_financieros' => $this->gastosFinancieros($rango),
            'resultado_financiero' => $resultadoFinanciero,
            'resultado_gerencial' => $utilidadOperativa + $resultadoFinanciero,
            'margen_bruto' => self::margen($ventasNetas, $costo),
        ];
    }

    /**
     * Resumen de indicadores del rango y saldos al cierre del rango. Lo usan el tablero, los reportes y la
     * instantánea de cierre de periodo.
     *
     * @return array<string, mixed>
     */
    public function resumen(RangoComercial $rango): array
    {
        $flujo = $this->flujoEfectivo($rango);
        $corte = $rango->hasta->isFuture() ? $this->ahora() : $rango->hasta;

        return [
            'rango' => $rango->diasComerciales(),
            ...$this->estadoResultados($rango),
            'cobros' => $this->cobros($rango),
            'flujo' => $flujo,
            'cuentas_por_cobrar' => $this->cuentasPorCobrar($corte),
            'anticipos' => $this->anticipos($corte),
            'cuentas_por_pagar' => $this->cuentasPorPagar($corte),
            'prestamos' => $this->prestamos($corte),
            'inventario' => $this->inventario($corte),
            'produccion_en_proceso' => $this->produccionEnProceso($corte),
        ];
    }

    /**
     * Antigüedad de saldos abiertos por naturaleza, en días vencidos (vencimiento o, si no hay, fecha del documento).
     *
     * @return array{corriente: int, d1_30: int, d31_60: int, d61_90: int, mas_90: int, total: int, documentos: list<array<string, mixed>>}
     */
    public function antiguedadSaldos(NaturalezaDocumento $naturaleza, ?CarbonInterface $hoy = null): array
    {
        $hoyComercial = CarbonImmutable::parse(RangoComercial::diaComercial($hoy ?? $this->ahora()));
        $grupos = ['corriente' => 0, 'd1_30' => 0, 'd31_60' => 0, 'd61_90' => 0, 'mas_90' => 0];
        $documentos = [];

        $abiertos = DocumentoSaldo::query()
            ->with('contraparte')
            ->where('naturaleza', $naturaleza)
            ->whereNull('revierte_a_id')
            ->whereIn('estado', [EstadoDocumentoSaldo::Pendiente, EstadoDocumentoSaldo::Parcial])
            ->where('saldo_centavos', '!=', 0)
            ->orderBy('fecha_documento')
            ->get();

        foreach ($abiertos as $documento) {
            $referencia = $documento->fecha_vencimiento !== null
                ? CarbonImmutable::parse($documento->fecha_vencimiento->toDateString())
                : CarbonImmutable::parse(RangoComercial::diaComercial($documento->fecha_documento));
            $dias = (int) $referencia->diffInDays($hoyComercial, false);
            $grupo = match (true) {
                $dias <= 0 => 'corriente',
                $dias <= 30 => 'd1_30',
                $dias <= 60 => 'd31_60',
                $dias <= 90 => 'd61_90',
                default => 'mas_90',
            };
            $grupos[$grupo] += $documento->saldo_centavos;
            $contraparte = $documento->contraparte;
            $documentos[] = [
                'id' => $documento->id,
                'folio' => $documento->folio,
                'concepto' => $documento->concepto,
                'contraparte' => $contraparte?->getAttribute('nombre') ?? $contraparte?->getAttribute('nombre_comercial'),
                'fecha_documento' => RangoComercial::diaComercial($documento->fecha_documento),
                'fecha_vencimiento' => $documento->fecha_vencimiento?->toDateString(),
                'dias_vencido' => max(0, $dias),
                'grupo' => $grupo,
                'total_centavos' => $documento->total_centavos,
                'saldo_centavos' => $documento->saldo_centavos,
            ];
        }

        return [...$grupos, 'total' => array_sum($grupos), 'documentos' => $documentos];
    }

    /**
     * Presupuesto contra real por categoría en un periodo. Real = Σ subtotal de documentos de la categoría.
     *
     * @return list<array{categoria_id: int, categoria: string, tipo_resultado: string, presupuesto_centavos: int, real_centavos: int, diferencia_centavos: int}>
     */
    public function presupuestoContraReal(PeriodoFinanciero $periodo): array
    {
        $rango = RangoComercial::mes($periodo->anio, $periodo->mes);

        return array_values(Presupuesto::query()->with('categoria')->where('periodo_financiero_id', $periodo->id)->get()
            ->map(function (Presupuesto $presupuesto) use ($rango): array {
                $real = (int) DB::table('documentos_saldo')
                    ->where('categoria_financiera_id', $presupuesto->categoria_financiera_id)
                    ->where('estado', '!=', EstadoDocumentoSaldo::Borrador->value)
                    ->where('fecha_documento', '>=', $rango->desde)->where('fecha_documento', '<', $rango->hasta)
                    ->sum('subtotal_centavos');

                return [
                    'categoria_id' => $presupuesto->categoria_financiera_id,
                    'categoria' => $presupuesto->categoria->nombre,
                    'tipo_resultado' => $presupuesto->categoria->tipo_resultado->etiqueta(),
                    'presupuesto_centavos' => $presupuesto->monto_centavos,
                    'real_centavos' => $real,
                    'diferencia_centavos' => $real - $presupuesto->monto_centavos,
                ];
            })->all());
    }

    private function ahora(): CarbonImmutable
    {
        return CarbonImmutable::now()->addSecond();
    }

    private function sumaLineasVenta(RangoComercial $rango, string $columna): int
    {
        return (int) DB::table('lineas_venta')
            ->join('ventas', 'ventas.id', '=', 'lineas_venta.venta_id')
            ->where('ventas.reconocida_en', '>=', $rango->desde)->where('ventas.reconocida_en', '<', $rango->hasta)
            ->sum("lineas_venta.{$columna}");
    }

    /**
     * @param  list<TipoMovimientoInventario>  $tipos
     */
    private function costoMovimientosInventario(RangoComercial $rango, array $tipos): int
    {
        return (int) DB::table('movimientos_inventario')
            ->whereIn('tipo', array_map(fn (TipoMovimientoInventario $t): string => $t->value, $tipos))
            ->where('created_at', '>=', $rango->desde)->where('created_at', '<', $rango->hasta)
            ->sum('costo_total_centavos');
    }

    /**
     * Documentos por pagar devengados en el rango (incluye reversas con signo contrario, excluye borradores).
     *
     * @param  list<TipoResultado>  $tipos
     */
    private function sumaDocumentosPorPagar(RangoComercial $rango, array $tipos, string $columna): int
    {
        return (int) $this->documentosPorPagar($rango, $tipos)->sum("documentos_saldo.{$columna}");
    }

    /**
     * @param  list<TipoResultado>  $tipos
     * @return array<string, int>
     */
    private function gastosPorCategoria(RangoComercial $rango, array $tipos): array
    {
        return $this->documentosPorPagar($rango, $tipos)
            ->groupBy('categorias_financieras.clave')
            ->selectRaw('categorias_financieras.clave AS clave, SUM(documentos_saldo.subtotal_centavos) AS total')
            ->pluck('total', 'clave')
            ->map(fn (mixed $total): int => (int) $total)
            ->all();
    }

    /**
     * @param  list<TipoResultado>  $tipos
     */
    private function documentosPorPagar(RangoComercial $rango, array $tipos): Builder
    {
        return DB::table('documentos_saldo')
            ->join('categorias_financieras', 'categorias_financieras.id', '=', 'documentos_saldo.categoria_financiera_id')
            ->where('documentos_saldo.naturaleza', NaturalezaDocumento::PorPagar->value)
            ->where('documentos_saldo.estado', '!=', EstadoDocumentoSaldo::Borrador->value)
            ->whereIn('categorias_financieras.tipo_resultado', array_map(fn (TipoResultado $t): string => $t->value, $tipos))
            ->where('documentos_saldo.fecha_documento', '>=', $rango->desde)
            ->where('documentos_saldo.fecha_documento', '<', $rango->hasta);
    }

    /**
     * Saldo con signo al corte: total − signo × Σ aplicaciones previas al corte, de documentos vigentes a esa fecha
     * (las reversas se excluyen y el original cuenta hasta su cancelación).
     */
    private function saldoDocumentosAlCorte(NaturalezaDocumento $naturaleza, CarbonInterface $corte, bool $soloOperativas = false): int
    {
        $excluidas = $soloOperativas
            ? CategoriaFinanciera::query()->whereIn('tipo_resultado', [TipoResultado::ActivoFijo, TipoResultado::GastoFinanciero])->pluck('id')->all()
            : [];

        $vigentes = fn (Builder $q): Builder => $q
            ->where('documentos_saldo.naturaleza', $naturaleza->value)
            ->whereNull('documentos_saldo.revierte_a_id')
            ->where('documentos_saldo.estado', '!=', EstadoDocumentoSaldo::Borrador->value)
            ->where('documentos_saldo.fecha_documento', '<', $corte)
            ->where(fn (Builder $q) => $q->whereNull('documentos_saldo.cancelado_en')->orWhere('documentos_saldo.cancelado_en', '>=', $corte))
            ->when($excluidas !== [], fn (Builder $q) => $q->whereNotIn('documentos_saldo.categoria_financiera_id', $excluidas));

        $total = (int) $vigentes(DB::table('documentos_saldo'))->sum('documentos_saldo.total_centavos');

        $aplicado = (int) $vigentes(DB::table('aplicaciones_pago')->join('documentos_saldo', 'documentos_saldo.id', '=', 'aplicaciones_pago.documento_saldo_id'))
            ->where('aplicaciones_pago.estado', EstadoAplicacion::Activa->value)
            ->where('aplicaciones_pago.aplicado_en', '<', $corte)
            ->selectRaw('COALESCE(SUM(CASE WHEN documentos_saldo.total_centavos < 0 THEN -aplicaciones_pago.monto_centavos ELSE aplicaciones_pago.monto_centavos END), 0) AS total')
            ->value('total');

        return $total - $aplicado;
    }
}
