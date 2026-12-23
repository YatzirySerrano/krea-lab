<?php

namespace App\Services\Reportes\Ventas;

use App\Enums\CanalPedido;
use App\Enums\TipoMovimientoInventario;
use App\Services\Finanzas\IndicadoresFinancieros;
use App\Services\Reportes\Filtro;
use App\Services\Reportes\FiltrosReporte;
use App\Services\Reportes\Reporte;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Base de los reportes de ventas reconocidas. Aplica las mismas reglas que `IndicadoresFinancieros`
 * (FINANCIAL_RULES §3 y §9): la venta cuenta en su `reconocida_en`, los importes salen de `lineas_venta` y las
 * devoluciones de `lineas_nota_credito` por la fecha de la nota. Σ (subtotal − devoluciones) = ventas netas.
 */
abstract class ReporteVentas extends Reporte
{
    public function grupo(): string
    {
        return 'Ventas';
    }

    public function permisos(): array
    {
        return ['reportes.ventas.consultar'];
    }

    public function leyenda(): ?string
    {
        return self::LEYENDA_GERENCIAL;
    }

    public function filtros(): array
    {
        return [
            Filtro::rango(),
            Filtro::seleccion('canal', 'Canal', CanalPedido::opciones()),
        ];
    }

    /**
     * Líneas de venta reconocidas en el rango (con el filtro de canal).
     */
    protected function lineas(FiltrosReporte $filtros): Builder
    {
        $rango = $filtros->rangoRequerido();

        return DB::table('lineas_venta')
            ->join('ventas', 'ventas.id', '=', 'lineas_venta.venta_id')
            ->where('ventas.reconocida_en', '>=', $rango->desde)->where('ventas.reconocida_en', '<', $rango->hasta)
            ->when($filtros->valor('canal'), fn (Builder $q, string $canal) => $q->where('ventas.canal', $canal));
    }

    /**
     * Líneas de notas de crédito (devoluciones y bonificaciones) fechadas en el rango, con su línea de venta.
     */
    protected function devoluciones(FiltrosReporte $filtros): Builder
    {
        $rango = $filtros->rangoRequerido();

        return DB::table('lineas_nota_credito')
            ->join('notas_credito', 'notas_credito.id', '=', 'lineas_nota_credito.nota_credito_id')
            ->join('lineas_venta', 'lineas_venta.id', '=', 'lineas_nota_credito.linea_venta_id')
            ->join('ventas', 'ventas.id', '=', 'notas_credito.venta_id')
            ->where('notas_credito.fecha', '>=', $rango->desde)->where('notas_credito.fecha', '<', $rango->hasta)
            ->when($filtros->valor('canal'), fn (Builder $q, string $canal) => $q->where('ventas.canal', $canal));
    }

    /**
     * Costo real de cada línea: −costo de sus salidas de inventario por venta (igual que el detalle de la venta y que
     * `IndicadoresFinancieros::costoVentas`). Una línea normal descarga `venta:{id}:linea:{linea}`; un paquete
     * descarga sus componentes `venta:{id}:linea:{linea}:componente:{componente}`, que se agregan por el prefijo de la
     * línea. Las líneas sin inventario (servicios, envío) no tienen costo registrado (`salida.id` nulo).
     */
    protected function unirCosto(Builder $lineas): Builder
    {
        $clave = 'movimientos_inventario.clave_idempotencia';
        $posicion = "INSTR({$clave}, ':componente:')";
        $claveLinea = "CASE WHEN {$posicion} > 0 THEN SUBSTR({$clave}, 1, {$posicion} - 1) ELSE {$clave} END";

        $salidas = DB::table('movimientos_inventario')
            ->where('movimientos_inventario.tipo', TipoMovimientoInventario::SalidaVenta->value)
            ->where($clave, 'like', 'venta:%:linea:%')
            ->selectRaw("{$claveLinea} AS clave_linea, MIN(movimientos_inventario.id) AS id, SUM(movimientos_inventario.costo_total_centavos) AS costo_total_centavos")
            ->groupByRaw($claveLinea);

        return $lineas->leftJoinSub($salidas, 'salida', function ($join): void {
            $join->on('salida.clave_linea', '=', DB::raw(self::concatenar("'venta:'", 'ventas.id', "':linea:'", 'lineas_venta.id')));
        });
    }

    /**
     * Utilidad y margen de una fila con subtotal y costo (solo si el costo se calculó).
     *
     * @param  array<string, mixed>  $fila
     * @return array<string, mixed>
     */
    protected function conUtilidad(array $fila): array
    {
        $subtotal = self::centavosDe($fila, 'subtotal_centavos');
        $costo = self::centavosDe($fila, 'costo_centavos');

        if ($subtotal !== null && $costo !== null && array_key_exists('costo_centavos', $fila)) {
            $fila['utilidad_centavos'] = $subtotal - $costo;
            $fila['margen'] = IndicadoresFinancieros::porcentaje(IndicadoresFinancieros::margen($subtotal, $costo));
        }

        return $fila;
    }
}
