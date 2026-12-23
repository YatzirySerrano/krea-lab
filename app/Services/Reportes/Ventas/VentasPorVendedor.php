<?php

namespace App\Services\Reportes\Ventas;

use App\Services\Reportes\Columna;
use App\Services\Reportes\FiltrosReporte;
use Illuminate\Database\Query\Builder;

/**
 * Ventas por usuario que registró la venta (cajero en mostrador; quien entregó en pedidos administrativos).
 */
class VentasPorVendedor extends ReporteVentas
{
    public function clave(): string
    {
        return 'ventas-por-vendedor';
    }

    public function titulo(): string
    {
        return 'Ventas por vendedor o cajero';
    }

    public function descripcion(): string
    {
        return 'Ventas reconocidas por el usuario que las registró.';
    }

    public function columnas(): array
    {
        return [
            Columna::texto('usuario', 'Vendedor o cajero', 32),
            Columna::entero('ventas', 'Ventas', true),
            Columna::centavos('subtotal_centavos', 'Venta sin impuestos'),
            Columna::centavos('descuento_centavos', 'Descuentos'),
            Columna::centavos('total_centavos', 'Total con impuestos'),
        ];
    }

    public function notas(): array
    {
        return ['El usuario es quien registró la venta (al cobrar en mostrador o al registrar la entrega). Importes antes de devoluciones.'];
    }

    public function fuente(FiltrosReporte $filtros): Builder
    {
        return $this->lineas($filtros)
            ->leftJoin('users', 'users.id', '=', 'ventas.creado_por')
            ->groupBy('ventas.creado_por', 'users.name')
            ->selectRaw('users.name AS usuario, COUNT(DISTINCT ventas.id) AS ventas, SUM(lineas_venta.subtotal_centavos) AS subtotal_centavos, '
                .'SUM(lineas_venta.descuento_centavos) AS descuento_centavos, SUM(lineas_venta.total_centavos) AS total_centavos')
            ->orderByDesc('subtotal_centavos');
    }

    public function presentar(array $fila): array
    {
        if (array_key_exists('usuario', $fila) && $fila['usuario'] === null) {
            $fila['usuario'] = 'Sin usuario (automática)';
        }

        return $fila;
    }
}
