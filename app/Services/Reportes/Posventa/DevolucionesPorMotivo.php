<?php

namespace App\Services\Reportes\Posventa;

use App\Enums\EstadoDevolucion;
use App\Enums\MotivoDevolucion;
use App\Services\Reportes\Columna;
use App\Services\Reportes\FiltrosReporte;
use App\Services\Reportes\IndicadoresOperativos;
use App\Services\Reportes\Reporte;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Devoluciones solicitadas en el periodo por motivo y estado, con el importe acreditado en notas de crédito.
 */
class DevolucionesPorMotivo extends Reporte
{
    public function clave(): string
    {
        return 'posventa-devoluciones';
    }

    public function titulo(): string
    {
        return 'Devoluciones por motivo';
    }

    public function descripcion(): string
    {
        return 'Devoluciones del periodo por motivo: abiertas, resueltas, rechazadas y canceladas.';
    }

    public function grupo(): string
    {
        return 'Posventa';
    }

    public function permisos(): array
    {
        return ['reportes.posventa.consultar'];
    }

    public function leyenda(): ?string
    {
        return self::LEYENDA_GERENCIAL;
    }

    public function columnas(): array
    {
        return [
            Columna::texto('motivo', 'Motivo', 28),
            Columna::entero('devoluciones', 'Devoluciones', true),
            Columna::entero('abiertas', 'Abiertas', true),
            Columna::entero('resueltas', 'Resueltas', true),
            Columna::entero('rechazadas', 'Rechazadas', true),
            Columna::entero('canceladas', 'Canceladas', true),
            Columna::centavos('notas_credito_centavos', 'Acreditado en notas de crédito'),
        ];
    }

    public function notas(): array
    {
        return ['Por fecha de solicitud. Abiertas = solicitadas, aprobadas o recibidas sin resolver. El importe acreditado incluye impuestos.'];
    }

    public function fuente(FiltrosReporte $filtros): Builder
    {
        $rango = $filtros->rangoRequerido();
        $abiertas = array_map(fn (EstadoDevolucion $e): string => $e->value, IndicadoresOperativos::DEVOLUCIONES_ABIERTAS);
        $marcadores = implode(', ', array_fill(0, count($abiertas), '?'));

        return DB::table('devoluciones')
            ->leftJoin('notas_credito', 'notas_credito.id', '=', 'devoluciones.nota_credito_id')
            ->where('devoluciones.created_at', '>=', $rango->desde)->where('devoluciones.created_at', '<', $rango->hasta)
            ->groupBy('devoluciones.motivo')
            ->selectRaw("devoluciones.motivo AS motivo_clave, COUNT(*) AS devoluciones, SUM(CASE WHEN devoluciones.estado IN ({$marcadores}) THEN 1 ELSE 0 END) AS abiertas, "
                .'SUM(CASE WHEN devoluciones.estado = ? THEN 1 ELSE 0 END) AS resueltas, SUM(CASE WHEN devoluciones.estado = ? THEN 1 ELSE 0 END) AS rechazadas, '
                .'SUM(CASE WHEN devoluciones.estado = ? THEN 1 ELSE 0 END) AS canceladas, COALESCE(SUM(notas_credito.total_centavos), 0) AS notas_credito_centavos',
                [...$abiertas, EstadoDevolucion::Resuelta->value, EstadoDevolucion::Rechazada->value, EstadoDevolucion::Cancelada->value])
            ->orderByDesc('devoluciones');
    }

    public function presentar(array $fila): array
    {
        if (array_key_exists('motivo_clave', $fila)) {
            $fila['motivo'] = MotivoDevolucion::tryFrom((string) $fila['motivo_clave'])?->etiqueta() ?? $fila['motivo_clave'];
        }

        return $fila;
    }
}
