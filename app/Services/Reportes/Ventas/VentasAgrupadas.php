<?php

namespace App\Services\Reportes\Ventas;

use App\Services\Reportes\Columna;
use App\Services\Reportes\FiltrosReporte;
use Illuminate\Database\Query\Builder;

/**
 * Ventas reconocidas agrupadas por una dimensión de la línea (producto, categoría), con costo real de la salida de
 * inventario de cada línea, utilidad y margen. Importes antes de devoluciones (las devoluciones se reportan por la
 * fecha de su nota en «Ventas por canal»).
 *
 * Costo: `comercial.costos.consultar`. Utilidad y margen: `comercial.margenes.consultar`. Si alguna línea del grupo no
 * tiene salida de inventario (servicio, envío, producto sin inventario) el margen del grupo no se calcula.
 */
abstract class VentasAgrupadas extends ReporteVentas
{
    /**
     * @return list<Columna>
     */
    abstract protected function columnasDimension(): array;

    /**
     * Agrupa y selecciona las columnas de la dimensión sobre las líneas con costo.
     */
    abstract protected function agrupar(Builder $lineas, FiltrosReporte $filtros): Builder;

    public function columnas(): array
    {
        return [
            ...$this->columnasDimension(),
            Columna::cantidad('cantidad', 'Cantidad', true),
            Columna::centavos('importe_bruto_centavos', 'Ventas brutas'),
            Columna::centavos('descuento_centavos', 'Descuentos'),
            Columna::centavos('subtotal_centavos', 'Venta sin impuestos'),
            Columna::centavos('costo_centavos', 'Costo de lo vendido')->requiere('comercial.costos.consultar'),
            Columna::entero('lineas_sin_costo', 'Líneas sin costo', true)->requiere('comercial.costos.consultar'),
            Columna::centavos('utilidad_centavos', 'Utilidad bruta')->derivada()->requiere('comercial.margenes.consultar'),
            Columna::porcentaje('margen', 'Margen %')->requiere('comercial.margenes.consultar'),
        ];
    }

    public function notas(): array
    {
        return [
            'Importes sin impuestos y antes de devoluciones; las devoluciones del periodo están en «Ventas por canal».',
            'El costo es el de la salida de inventario de cada línea al costo promedio. El margen = (venta − costo) / venta; no se calcula si hay líneas sin costo.',
        ];
    }

    public function fuente(FiltrosReporte $filtros): Builder
    {
        $lineas = $this->unirCosto($this->lineas($filtros))
            ->selectRaw('SUM(lineas_venta.cantidad) AS cantidad, SUM(lineas_venta.importe_bruto_centavos) AS importe_bruto_centavos, '
                .'SUM(lineas_venta.descuento_centavos) AS descuento_centavos, SUM(lineas_venta.subtotal_centavos) AS subtotal_centavos, '
                .'-COALESCE(SUM(salida.costo_total_centavos), 0) AS costo_centavos, '
                .'SUM(CASE WHEN salida.id IS NULL THEN 1 ELSE 0 END) AS lineas_sin_costo');

        return $this->agrupar($lineas, $filtros)->orderByDesc('subtotal_centavos');
    }

    public function presentar(array $fila): array
    {
        $fila['costo_centavos'] = self::centavosDe($fila, 'costo_centavos');

        if ((int) ($fila['lineas_sin_costo'] ?? 0) > 0) {
            $subtotal = self::centavosDe($fila, 'subtotal_centavos');
            $fila['utilidad_centavos'] = $subtotal === null || $fila['costo_centavos'] === null ? null : $subtotal - $fila['costo_centavos'];
            $fila['margen'] = null;

            return $fila;
        }

        return $this->conUtilidad($fila);
    }
}
