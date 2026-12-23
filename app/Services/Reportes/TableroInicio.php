<?php

namespace App\Services\Reportes;

use App\Enums\EstadoMaquina;
use App\Enums\EstadoOrdenProduccion;
use App\Enums\EstadoPedido;
use App\Enums\NaturalezaDocumento;
use App\Models\User;
use App\Services\Finanzas\IndicadoresFinancieros;
use App\Services\Finanzas\RangoComercial;
use App\Support\Decimal;
use Carbon\CarbonImmutable;

/**
 * Tablero de inicio del ERP. Cada sección existe solo si el usuario tiene el permiso del dato; todos los números
 * salen de `IndicadoresFinancieros` (financieros) o de `IndicadoresOperativos` (conteos), nunca de fórmulas propias.
 *
 * Los indicadores de periodo se comparan con el periodo inmediato anterior de la misma duración.
 */
class TableroInicio
{
    /** Permisos que dan acceso a algún conteo operativo. */
    private const array PERMISOS_OPERACION = [
        'comercial.pedidos.consultar', 'produccion.ordenes.consultar', 'maquinaria.maquinas.consultar',
        'posventa.devoluciones.consultar', 'posventa.garantias.consultar', 'punto_venta.cortes.consultar',
    ];

    public function __construct(
        private readonly IndicadoresFinancieros $financieros,
        private readonly IndicadoresOperativos $operativos,
    ) {}

    /**
     * Periodo inmediato anterior con el mismo número de días comerciales.
     */
    public static function periodoAnterior(RangoComercial $rango): RangoComercial
    {
        $dias = $rango->diasComerciales();
        $desde = CarbonImmutable::parse($dias['desde']);
        $duracion = (int) $desde->diffInDays(CarbonImmutable::parse($dias['hasta'])) + 1;

        return RangoComercial::dias($desde->subDays($duracion)->toDateString(), $desde->subDay()->toDateString());
    }

    /**
     * Qué secciones puede ver el usuario (la interfaz reserva su espacio y muestra el esqueleto mientras cargan).
     *
     * @return array{ventas: bool, margen: bool, finanzas: bool, inventario: bool, valor_inventario: bool, operacion: bool}
     */
    public function secciones(User $usuario): array
    {
        return [
            'ventas' => $usuario->can('reportes.ventas.consultar') || $usuario->can('finanzas.reportes.consultar'),
            'margen' => $usuario->can('comercial.margenes.consultar'),
            'finanzas' => $usuario->can('finanzas.reportes.consultar'),
            'inventario' => $usuario->can('inventario.existencias.consultar'),
            'valor_inventario' => $usuario->can('inventario.costos.consultar'),
            'operacion' => array_filter(self::PERMISOS_OPERACION, fn (string $permiso): bool => $usuario->can($permiso)) !== [],
        ];
    }

    /**
     * Ventas netas y cobros del periodo frente al anterior; utilidad y margen bruto solo con permiso de márgenes.
     *
     * @return array<string, mixed>|null
     */
    public function ventas(RangoComercial $rango, User $usuario): ?array
    {
        if (! $this->secciones($usuario)['ventas']) {
            return null;
        }

        $anterior = self::periodoAnterior($rango);
        $datos = [
            'ventas_netas' => $this->comparar($this->financieros->ventasNetas($rango), $this->financieros->ventasNetas($anterior)),
            'cobros' => $this->comparar($this->financieros->cobros($rango), $this->financieros->cobros($anterior)),
        ];

        if ($usuario->can('comercial.margenes.consultar')) {
            $datos['utilidad_bruta'] = $this->comparar($this->financieros->utilidadBruta($rango), $this->financieros->utilidadBruta($anterior));
            $datos['margen_bruto_porcentaje'] = IndicadoresFinancieros::porcentaje($this->financieros->margenBruto($rango));
        }

        return $datos;
    }

    /**
     * Saldos al momento (CxC y CxP con lo vencido, anticipos) y flujo neto del periodo.
     *
     * @return array<string, mixed>|null
     */
    public function finanzas(RangoComercial $rango, User $usuario): ?array
    {
        if (! $usuario->can('finanzas.reportes.consultar')) {
            return null;
        }

        $porCobrar = $this->financieros->antiguedadSaldos(NaturalezaDocumento::PorCobrar);
        $porPagar = $this->financieros->antiguedadSaldos(NaturalezaDocumento::PorPagar);

        return [
            'cuentas_por_cobrar' => $porCobrar['total'],
            'cuentas_por_cobrar_vencidas' => $porCobrar['total'] - $porCobrar['corriente'],
            'cuentas_por_pagar' => $porPagar['total'],
            'cuentas_por_pagar_vencidas' => $porPagar['total'] - $porPagar['corriente'],
            'anticipos' => $this->financieros->anticipos(),
            'flujo_neto' => $this->comparar(
                $this->financieros->flujoEfectivo($rango)['neto'],
                $this->financieros->flujoEfectivo(self::periodoAnterior($rango))['neto'],
            ),
        ];
    }

    /**
     * @return array{bajo_minimo: int|null, valor_centavos: int|null}|null
     */
    public function inventario(User $usuario): ?array
    {
        $existencias = $usuario->can('inventario.existencias.consultar');
        $costos = $usuario->can('inventario.costos.consultar');

        if (! $existencias && ! $costos) {
            return null;
        }

        return [
            'bajo_minimo' => $existencias ? $this->operativos->articulosBajoMinimo() : null,
            'valor_centavos' => $costos ? $this->financieros->inventario() : null,
        ];
    }

    /**
     * Conteos operativos por permiso del módulo. Null si el usuario no ve ninguno.
     *
     * @return array<string, mixed>|null
     */
    public function operacion(User $usuario, ?RangoComercial $rango = null): ?array
    {
        $datos = [];

        if ($usuario->can('comercial.pedidos.consultar')) {
            $delPeriodo = [];

            foreach ($rango === null ? [] : $this->operativos->pedidosPorEstado($rango) as $estado => $total) {
                $delPeriodo[] = ['estado' => $estado, 'etiqueta' => EstadoPedido::from($estado)->etiqueta(), 'total' => $total];
            }

            $datos['pedidos'] = ['por_entregar' => $this->operativos->pedidosPorEntregar(), 'del_periodo' => $delPeriodo];
        }

        if ($usuario->can('produccion.ordenes.consultar')) {
            $ordenes = $this->operativos->ordenesProduccionPorEstado();
            $datos['produccion'] = [
                'en_cola' => $ordenes[EstadoOrdenProduccion::EnCola->value]['ordenes'],
                'en_proceso' => $ordenes[EstadoOrdenProduccion::EnProceso->value]['ordenes'],
                'pausadas' => $ordenes[EstadoOrdenProduccion::Pausada->value]['ordenes'],
                'control_calidad' => $ordenes[EstadoOrdenProduccion::ControlCalidad->value]['ordenes'],
            ];
        }

        if ($usuario->can('maquinaria.maquinas.consultar')) {
            $maquinas = $this->operativos->maquinasPorEstado();
            $datos['maquinas'] = [
                'en_mantenimiento' => $maquinas[EstadoMaquina::EnMantenimiento->value],
                'fuera_de_servicio' => $maquinas[EstadoMaquina::FueraDeServicio->value],
            ];
        }

        if ($usuario->can('posventa.devoluciones.consultar')) {
            $datos['devoluciones_abiertas'] = $this->operativos->devolucionesAbiertas();
        }

        if ($usuario->can('posventa.garantias.consultar')) {
            $datos['reclamaciones_abiertas'] = $this->operativos->reclamacionesAbiertas();
        }

        if ($usuario->can('punto_venta.cortes.consultar')) {
            $datos['sesiones_caja_abiertas'] = $this->operativos->sesionesCajaAbiertas();
        }

        return $datos === [] ? null : $datos;
    }

    /**
     * @return array{actual: int, anterior: int, diferencia: int, variacion_porcentaje: string|null}
     */
    private function comparar(int $actual, int $anterior): array
    {
        return [
            'actual' => $actual,
            'anterior' => $anterior,
            'diferencia' => $actual - $anterior,
            'variacion_porcentaje' => $anterior === 0 ? null : IndicadoresFinancieros::porcentaje(
                Decimal::dividir((string) ($actual - $anterior), (string) abs($anterior)),
            ),
        ];
    }
}
