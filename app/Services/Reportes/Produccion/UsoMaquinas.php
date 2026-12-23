<?php

namespace App\Services\Reportes\Produccion;

use App\Enums\EstadoMaquina;
use App\Models\OrdenProduccion;
use App\Services\Reportes\Columna;
use App\Services\Reportes\FiltrosReporte;
use App\Services\Reportes\Reporte;
use App\Support\Decimal;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Uso de máquinas en el periodo: registros de uso vigentes (no anulados) por la fecha de inicio, la misma base de la
 * depreciación gerencial por horas de `IndicadoresFinancieros::depreciacion()`.
 */
class UsoMaquinas extends Reporte
{
    public function clave(): string
    {
        return 'produccion-uso-maquinas';
    }

    public function titulo(): string
    {
        return 'Uso de máquinas';
    }

    public function descripcion(): string
    {
        return 'Horas de uso registradas por máquina y órdenes de producción atendidas.';
    }

    public function grupo(): string
    {
        return 'Producción';
    }

    public function permisos(): array
    {
        return ['reportes.produccion.consultar'];
    }

    public function columnas(): array
    {
        return [
            Columna::texto('codigo', 'Código', 12),
            Columna::texto('maquina', 'Máquina', 30),
            Columna::texto('estado', 'Estado actual', 18),
            Columna::entero('registros', 'Registros de uso', true),
            Columna::entero('ordenes', 'Órdenes atendidas', true),
            Columna::cantidad('minutos', 'Minutos', true),
            Columna::cantidad('horas', 'Horas')->derivada(),
        ];
    }

    public function notas(): array
    {
        return ['Incluye uso manual y el registrado por órdenes de producción; no incluye registros anulados.'];
    }

    public function fuente(FiltrosReporte $filtros): Builder
    {
        $rango = $filtros->rangoRequerido();

        return DB::table('registros_uso_maquina')
            ->join('maquinas', 'maquinas.id', '=', 'registros_uso_maquina.maquina_id')
            ->whereNull('registros_uso_maquina.anulado_en')
            ->where('registros_uso_maquina.inicio', '>=', $rango->desde)->where('registros_uso_maquina.inicio', '<', $rango->hasta)
            ->groupBy('maquinas.id', 'maquinas.codigo', 'maquinas.nombre', 'maquinas.estado')
            ->selectRaw('maquinas.codigo AS codigo, maquinas.nombre AS maquina, maquinas.estado AS estado_maquina, COUNT(*) AS registros, '
                .'COUNT(DISTINCT CASE WHEN registros_uso_maquina.origen_type = ? THEN registros_uso_maquina.origen_id END) AS ordenes, '
                .'COALESCE(SUM(registros_uso_maquina.minutos), 0) AS minutos', [(new OrdenProduccion)->getMorphClass()])
            ->orderBy('maquinas.codigo');
    }

    public function presentar(array $fila): array
    {
        if (array_key_exists('estado_maquina', $fila)) {
            $fila['estado'] = EstadoMaquina::tryFrom((string) $fila['estado_maquina'])?->etiqueta();
        }

        if (array_key_exists('minutos', $fila)) {
            $minutos = Decimal::normalizar(is_float($fila['minutos']) ? $fila['minutos'] : (string) $fila['minutos']);
            $fila['horas'] = Decimal::dividir($minutos, '60', 2);
        }

        return $fila;
    }
}
