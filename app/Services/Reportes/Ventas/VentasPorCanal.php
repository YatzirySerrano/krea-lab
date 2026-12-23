<?php

namespace App\Services\Reportes\Ventas;

use App\Enums\CanalPedido;
use App\Services\Reportes\Columna;
use App\Services\Reportes\FiltrosReporte;

/**
 * Ventas por canal. Total de «Ventas netas» = `IndicadoresFinancieros::ventasNetas()` del mismo rango.
 */
class VentasPorCanal extends ReporteVentas
{
    public function clave(): string
    {
        return 'ventas-por-canal';
    }

    public function titulo(): string
    {
        return 'Ventas por canal';
    }

    public function descripcion(): string
    {
        return 'Ventas reconocidas (al entregar) por canal, con descuentos y devoluciones del periodo.';
    }

    public function columnas(): array
    {
        return [
            Columna::texto('canal', 'Canal', 24),
            Columna::entero('ventas', 'Ventas', true),
            Columna::centavos('importe_bruto_centavos', 'Ventas brutas'),
            Columna::centavos('descuento_centavos', 'Descuentos'),
            Columna::centavos('devoluciones_centavos', 'Devoluciones'),
            Columna::centavos('ventas_netas_centavos', 'Ventas netas'),
            Columna::centavos('impuesto_centavos', 'Impuestos trasladados'),
        ];
    }

    public function notas(): array
    {
        return [
            'Ventas netas = ventas brutas − descuentos − devoluciones, sin impuestos. Es la misma cifra del estado de resultados y del tablero.',
            'Las devoluciones cuentan en la fecha de su nota de crédito, aunque la venta sea de otro periodo.',
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function fuente(FiltrosReporte $filtros): array
    {
        $ventas = $this->lineas($filtros)
            ->groupBy('ventas.canal')
            ->selectRaw('ventas.canal AS canal, COUNT(DISTINCT ventas.id) AS ventas, SUM(lineas_venta.importe_bruto_centavos) AS bruto, '
                .'SUM(lineas_venta.descuento_centavos) AS descuento, SUM(lineas_venta.impuesto_centavos) AS impuesto')
            ->get()->keyBy('canal');

        $devoluciones = $this->devoluciones($filtros)
            ->groupBy('ventas.canal')
            ->selectRaw('ventas.canal AS canal, SUM(lineas_nota_credito.subtotal_centavos) AS subtotal, SUM(lineas_nota_credito.impuesto_centavos) AS impuesto')
            ->get()->keyBy('canal');

        $filas = [];

        foreach ($ventas->keys()->merge($devoluciones->keys())->unique()->sort()->values() as $canal) {
            $venta = $ventas->get($canal);
            $devolucion = $devoluciones->get($canal);
            $bruto = (int) ($venta->bruto ?? 0);
            $descuento = (int) ($venta->descuento ?? 0);
            $devuelto = (int) ($devolucion->subtotal ?? 0);

            $filas[] = [
                'canal' => CanalPedido::tryFrom((string) $canal)?->etiqueta() ?? (string) $canal,
                'ventas' => (int) ($venta->ventas ?? 0),
                'importe_bruto_centavos' => $bruto,
                'descuento_centavos' => $descuento,
                'devoluciones_centavos' => $devuelto,
                'ventas_netas_centavos' => $bruto - $descuento - $devuelto,
                'impuesto_centavos' => (int) ($venta->impuesto ?? 0) - (int) ($devolucion->impuesto ?? 0),
            ];
        }

        return $filas;
    }
}
