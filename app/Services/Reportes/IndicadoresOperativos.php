<?php

namespace App\Services\Reportes;

use App\Enums\EstadoDevolucion;
use App\Enums\EstadoMaquina;
use App\Enums\EstadoOrdenProduccion;
use App\Enums\EstadoPedido;
use App\Enums\EstadoReclamacionGarantia;
use App\Enums\EstadoSesionCaja;
use App\Models\ArticuloInventario;
use App\Services\Finanzas\RangoComercial;
use Illuminate\Support\Facades\DB;

/**
 * Conteos operativos (no financieros) del tablero de inicio y de los reportes de producción y posventa. Una sola
 * fuente para ambos: lo que el tablero muestra es exactamente lo que el reporte detalla. Solo consulta.
 */
class IndicadoresOperativos
{
    /** Estados de devolución que siguen abiertos (aún no resueltos, rechazados ni cancelados). */
    public const array DEVOLUCIONES_ABIERTAS = [EstadoDevolucion::Solicitada, EstadoDevolucion::Aprobada, EstadoDevolucion::Recibida];

    public const array RECLAMACIONES_ABIERTAS = [EstadoReclamacionGarantia::Solicitada, EstadoReclamacionGarantia::EnDiagnostico];

    /**
     * Pedidos creados en el rango por estado (todos los estados, en el orden del enum, con cero si no hay).
     *
     * @return array<string, int>
     */
    public function pedidosPorEstado(RangoComercial $rango): array
    {
        $conteos = DB::table('pedidos')
            ->where('created_at', '>=', $rango->desde)->where('created_at', '<', $rango->hasta)
            ->groupBy('estado')
            ->selectRaw('estado, COUNT(*) AS total')
            ->pluck('total', 'estado');

        $resultado = [];

        foreach (EstadoPedido::cases() as $estado) {
            $resultado[$estado->value] = (int) ($conteos[$estado->value] ?? 0);
        }

        return $resultado;
    }

    /**
     * Pedidos confirmados que aún no se entregan por completo (trabajo comprometido abierto, sin importar la fecha).
     */
    public function pedidosPorEntregar(): int
    {
        return DB::table('pedidos')->where('estado', EstadoPedido::Confirmado->value)->count();
    }

    /**
     * Órdenes de producción vigentes por estado: número y cantidades (snapshot actual).
     *
     * @return array<string, array{ordenes: int, cantidad_planeada: string, cantidad_producida: string, cantidad_aprobada: string, cantidad_rechazada: string}>
     */
    public function ordenesProduccionPorEstado(): array
    {
        $filas = DB::table('ordenes_produccion')
            ->groupBy('estado')
            ->selectRaw('estado, COUNT(*) AS ordenes, COALESCE(SUM(cantidad_planeada), 0) AS planeada, COALESCE(SUM(cantidad_producida), 0) AS producida, '
                .'COALESCE(SUM(cantidad_aprobada), 0) AS aprobada, COALESCE(SUM(cantidad_rechazada), 0) AS rechazada')
            ->get()->keyBy('estado');

        $resultado = [];

        foreach (EstadoOrdenProduccion::cases() as $estado) {
            $fila = $filas->get($estado->value);
            $resultado[$estado->value] = [
                'ordenes' => (int) ($fila->ordenes ?? 0),
                'cantidad_planeada' => self::cantidad($fila->planeada ?? 0),
                'cantidad_producida' => self::cantidad($fila->producida ?? 0),
                'cantidad_aprobada' => self::cantidad($fila->aprobada ?? 0),
                'cantidad_rechazada' => self::cantidad($fila->rechazada ?? 0),
            ];
        }

        return $resultado;
    }

    /**
     * @return array<string, int>
     */
    public function maquinasPorEstado(): array
    {
        $conteos = DB::table('maquinas')->groupBy('estado')->selectRaw('estado, COUNT(*) AS total')->pluck('total', 'estado');
        $resultado = [];

        foreach (EstadoMaquina::cases() as $estado) {
            $resultado[$estado->value] = (int) ($conteos[$estado->value] ?? 0);
        }

        return $resultado;
    }

    /**
     * Artículos vigentes con existencia total por debajo de su mínimo (mismo criterio que la pantalla de existencias).
     */
    public function articulosBajoMinimo(): int
    {
        return ArticuloInventario::query()->vigentes()->bajoMinimo()->count();
    }

    public function devolucionesAbiertas(): int
    {
        return DB::table('devoluciones')->whereIn('estado', array_map(fn (EstadoDevolucion $e): string => $e->value, self::DEVOLUCIONES_ABIERTAS))->count();
    }

    public function reclamacionesAbiertas(): int
    {
        return DB::table('reclamaciones_garantia')->whereIn('estado', array_map(fn (EstadoReclamacionGarantia $e): string => $e->value, self::RECLAMACIONES_ABIERTAS))->count();
    }

    public function sesionesCajaAbiertas(): int
    {
        return DB::table('sesiones_caja')->where('estado', EstadoSesionCaja::Abierta->value)->count();
    }

    private static function cantidad(mixed $valor): string
    {
        return (string) (EjecutorReporte::normalizar(Columna::cantidad('c', 'c'), $valor) ?? '0');
    }
}
