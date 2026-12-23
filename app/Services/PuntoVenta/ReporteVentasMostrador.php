<?php

namespace App\Services\PuntoVenta;

use App\Enums\EstadoVentaMostrador;
use App\Enums\MetodoPago;
use App\Enums\TipoPagoMostrador;
use App\Services\Finanzas\RangoComercial;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use stdClass;

/**
 * Reporte operativo del mostrador por sesión, cajero y forma de pago (importes con impuestos, como se cobraron).
 * No es un indicador financiero: ventas netas, utilidad y flujo se consultan en `IndicadoresFinancieros`.
 *
 * - Vendido: Σ `ventas.total_centavos` de los tickets de la sesión, por `reconocida_en`.
 * - Cancelado: Σ total de los tickets cancelados (la reversa vive en notas de crédito y reembolsos).
 * - Por forma de pago: Σ cobros − Σ reembolsos de `pagos_sesion_caja`, por `pagos.fecha_pago`.
 */
class ReporteVentasMostrador
{
    /**
     * @return array{
     *     por_sesion: list<array{sesion_id: int, folio: string, caja: string, cajero: string, tickets: int, vendido_centavos: int, cancelado_centavos: int, neto_centavos: int}>,
     *     por_cajero: list<array{usuario_id: int, cajero: string, tickets: int, vendido_centavos: int, cancelado_centavos: int, neto_centavos: int}>,
     *     por_metodo: list<array{metodo: string, etiqueta: string, cobrado_centavos: int, reembolsado_centavos: int, neto_centavos: int}>,
     *     totales: array{tickets: int, vendido_centavos: int, cancelado_centavos: int, neto_centavos: int}
     * }
     */
    public function resumen(RangoComercial $rango, ?int $cajaId = null, ?int $usuarioId = null): array
    {
        $cancelada = EstadoVentaMostrador::Cancelada->value;
        $tickets = fn (): Builder => DB::table('ventas_sesion_caja')
            ->join('sesiones_caja', 'sesiones_caja.id', '=', 'ventas_sesion_caja.sesion_caja_id')
            ->join('ventas', 'ventas.id', '=', 'ventas_sesion_caja.venta_id')
            ->where('ventas.reconocida_en', '>=', $rango->desde)->where('ventas.reconocida_en', '<', $rango->hasta)
            ->when($cajaId, fn (Builder $q, int $id) => $q->where('sesiones_caja.caja_id', $id))
            ->when($usuarioId, fn (Builder $q, int $id) => $q->where('sesiones_caja.usuario_id', $id));
        $agregados = 'COUNT(*) AS tickets, COALESCE(SUM(ventas.total_centavos), 0) AS vendido, '
            .'COALESCE(SUM(CASE WHEN ventas_sesion_caja.estado = ? THEN ventas.total_centavos ELSE 0 END), 0) AS cancelado';

        $porSesion = array_values($tickets()
            ->join('cajas', 'cajas.id', '=', 'sesiones_caja.caja_id')
            ->join('users', 'users.id', '=', 'sesiones_caja.usuario_id')
            ->groupBy('sesiones_caja.id', 'sesiones_caja.folio', 'cajas.nombre', 'users.name')
            ->orderByDesc('sesiones_caja.id')
            ->selectRaw("sesiones_caja.id AS sesion_id, sesiones_caja.folio, cajas.nombre AS caja, users.name AS cajero, {$agregados}", [$cancelada])
            ->get()
            ->map(fn (stdClass $f): array => [
                'sesion_id' => (int) $f->sesion_id, 'folio' => (string) $f->folio, 'caja' => (string) $f->caja, 'cajero' => (string) $f->cajero,
                ...$this->importes($f),
            ])->all());

        $porCajero = array_values($tickets()
            ->join('users', 'users.id', '=', 'sesiones_caja.usuario_id')
            ->groupBy('users.id', 'users.name')
            ->orderBy('users.name')
            ->selectRaw("users.id AS usuario_id, users.name AS cajero, {$agregados}", [$cancelada])
            ->get()
            ->map(fn (stdClass $f): array => ['usuario_id' => (int) $f->usuario_id, 'cajero' => (string) $f->cajero, ...$this->importes($f)])
            ->all());

        $porMetodo = array_values(DB::table('pagos_sesion_caja')
            ->join('pagos', 'pagos.id', '=', 'pagos_sesion_caja.pago_id')
            ->join('sesiones_caja', 'sesiones_caja.id', '=', 'pagos_sesion_caja.sesion_caja_id')
            ->where('pagos.fecha_pago', '>=', $rango->desde)->where('pagos.fecha_pago', '<', $rango->hasta)
            ->when($cajaId, fn (Builder $q, int $id) => $q->where('sesiones_caja.caja_id', $id))
            ->when($usuarioId, fn (Builder $q, int $id) => $q->where('sesiones_caja.usuario_id', $id))
            ->groupBy('pagos_sesion_caja.metodo')
            ->orderBy('pagos_sesion_caja.metodo')
            ->selectRaw(
                'pagos_sesion_caja.metodo, COALESCE(SUM(CASE WHEN pagos_sesion_caja.tipo = ? THEN pagos_sesion_caja.monto_centavos ELSE 0 END), 0) AS cobrado, '
                .'COALESCE(SUM(CASE WHEN pagos_sesion_caja.tipo = ? THEN pagos_sesion_caja.monto_centavos ELSE 0 END), 0) AS reembolsado',
                [TipoPagoMostrador::Cobro->value, TipoPagoMostrador::Reembolso->value],
            )
            ->get()
            ->map(fn (stdClass $f): array => [
                'metodo' => (string) $f->metodo,
                'etiqueta' => MetodoPago::tryFrom((string) $f->metodo)?->etiqueta() ?? (string) $f->metodo,
                'cobrado_centavos' => (int) $f->cobrado,
                'reembolsado_centavos' => (int) $f->reembolsado,
                'neto_centavos' => (int) $f->cobrado - (int) $f->reembolsado,
            ])->all());

        $totales = ['tickets' => 0, 'vendido_centavos' => 0, 'cancelado_centavos' => 0, 'neto_centavos' => 0];

        foreach ($porSesion as $fila) {
            foreach (array_keys($totales) as $clave) {
                $totales[$clave] += $fila[$clave];
            }
        }

        return ['por_sesion' => $porSesion, 'por_cajero' => $porCajero, 'por_metodo' => $porMetodo, 'totales' => $totales];
    }

    /**
     * @return array{tickets: int, vendido_centavos: int, cancelado_centavos: int, neto_centavos: int}
     */
    private function importes(stdClass $fila): array
    {
        $vendido = (int) $fila->vendido;
        $cancelado = (int) $fila->cancelado;

        return ['tickets' => (int) $fila->tickets, 'vendido_centavos' => $vendido, 'cancelado_centavos' => $cancelado, 'neto_centavos' => $vendido - $cancelado];
    }
}
