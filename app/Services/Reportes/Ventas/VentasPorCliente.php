<?php

namespace App\Services\Reportes\Ventas;

use App\Services\Reportes\Columna;
use App\Services\Reportes\FiltrosReporte;
use Illuminate\Database\Query\Builder;

/**
 * Ventas reconocidas por cliente. Los datos de contacto (correo, teléfono) son datos personales: solo viajan y se
 * exportan con `comercial.clientes.consultar`.
 */
class VentasPorCliente extends ReporteVentas
{
    public function clave(): string
    {
        return 'ventas-por-cliente';
    }

    public function titulo(): string
    {
        return 'Ventas por cliente';
    }

    public function descripcion(): string
    {
        return 'Número de ventas e importe por cliente en el periodo.';
    }

    public function columnas(): array
    {
        return [
            Columna::texto('cliente', 'Cliente', 32),
            Columna::texto('correo', 'Correo', 28)->requiere('comercial.clientes.consultar'),
            Columna::texto('telefono', 'Teléfono', 16)->requiere('comercial.clientes.consultar'),
            Columna::entero('ventas', 'Ventas', true),
            Columna::centavos('subtotal_centavos', 'Venta sin impuestos'),
            Columna::centavos('impuesto_centavos', 'Impuestos'),
            Columna::centavos('total_centavos', 'Total con impuestos'),
        ];
    }

    public function notas(): array
    {
        return ['Importes antes de devoluciones. Las ventas de mostrador sin cliente registrado aparecen como «Público en general».'];
    }

    public function fuente(FiltrosReporte $filtros): Builder
    {
        return $this->lineas($filtros)
            ->leftJoin('clientes', 'clientes.id', '=', 'ventas.cliente_id')
            ->groupBy('ventas.cliente_id', 'clientes.nombre', 'clientes.correo', 'clientes.telefono')
            ->selectRaw('clientes.nombre AS cliente, clientes.correo AS correo, clientes.telefono AS telefono, COUNT(DISTINCT ventas.id) AS ventas, '
                .'SUM(lineas_venta.subtotal_centavos) AS subtotal_centavos, SUM(lineas_venta.impuesto_centavos) AS impuesto_centavos, '
                .'SUM(lineas_venta.total_centavos) AS total_centavos')
            ->orderByDesc('subtotal_centavos');
    }

    public function presentar(array $fila): array
    {
        if (array_key_exists('cliente', $fila) && $fila['cliente'] === null) {
            $fila['cliente'] = 'Público en general';
        }

        return $fila;
    }
}
