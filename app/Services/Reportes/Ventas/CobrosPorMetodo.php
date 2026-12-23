<?php

namespace App\Services\Reportes\Ventas;

use App\Enums\DireccionPago;
use App\Enums\MetodoPago;
use App\Enums\TipoPago;
use App\Services\Reportes\Columna;
use App\Services\Reportes\Filtro;
use App\Services\Reportes\FiltrosReporte;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Cobros a clientes por método de pago, por `fecha_pago`, con la regla de `IndicadoresFinancieros::cobros()`:
 * cobros (las reversas restan) − reembolsos a clientes. Σ «Neto» = cobros del tablero.
 */
class CobrosPorMetodo extends ReporteVentas
{
    public function clave(): string
    {
        return 'cobros-por-metodo';
    }

    public function titulo(): string
    {
        return 'Cobros por método de pago';
    }

    public function descripcion(): string
    {
        return 'Dinero cobrado a clientes y reembolsado, por método de pago y fecha del pago.';
    }

    public function filtros(): array
    {
        return [Filtro::rango()];
    }

    public function columnas(): array
    {
        return [
            Columna::texto('metodo', 'Método de pago', 20),
            Columna::entero('pagos', 'Movimientos', true),
            Columna::centavos('cobrado_centavos', 'Cobrado'),
            Columna::centavos('reembolsado_centavos', 'Reembolsado'),
            Columna::centavos('neto_centavos', 'Neto'),
        ];
    }

    public function notas(): array
    {
        return [
            'Un cobro no es una venta: los anticipos se cobran antes de entregar (FINANCIAL_RULES §4).',
            'Las cancelaciones de pagos restan en la fecha de su reversa.',
        ];
    }

    public function fuente(FiltrosReporte $filtros): Builder
    {
        $rango = $filtros->rangoRequerido();
        $cobro = TipoPago::CobroCliente->value;
        $reembolso = TipoPago::ReembolsoCliente->value;
        $entrada = DireccionPago::Entrada->value;
        $salida = DireccionPago::Salida->value;

        return DB::table('pagos')
            ->whereIn('tipo', [$cobro, $reembolso])
            ->where('fecha_pago', '>=', $rango->desde)->where('fecha_pago', '<', $rango->hasta)
            ->groupBy('metodo')
            ->selectRaw('metodo, COUNT(*) AS pagos, '
                .'COALESCE(SUM(CASE WHEN tipo = ? THEN (CASE WHEN direccion = ? THEN monto_centavos ELSE -monto_centavos END) ELSE 0 END), 0) AS cobrado_centavos, '
                .'COALESCE(SUM(CASE WHEN tipo = ? THEN (CASE WHEN direccion = ? THEN monto_centavos ELSE -monto_centavos END) ELSE 0 END), 0) AS reembolsado_centavos, '
                .'COALESCE(SUM(CASE WHEN tipo = ? THEN (CASE WHEN direccion = ? THEN monto_centavos ELSE -monto_centavos END) '
                .'ELSE (CASE WHEN direccion = ? THEN -monto_centavos ELSE monto_centavos END) END), 0) AS neto_centavos',
                [$cobro, $entrada, $reembolso, $salida, $cobro, $entrada, $salida])
            ->orderBy('metodo');
    }

    public function presentar(array $fila): array
    {
        if (array_key_exists('metodo', $fila)) {
            $fila['metodo'] = MetodoPago::tryFrom((string) $fila['metodo'])?->etiqueta() ?? $fila['metodo'];
        }

        return $fila;
    }
}
