<?php

namespace App\Services\Reportes\Inventario;

use App\Services\Finanzas\RangoComercial;
use App\Services\Reportes\Columna;
use App\Services\Reportes\Filtro;
use App\Services\Reportes\FiltrosReporte;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Existencias por lote con su caducidad (artículos que controlan lotes).
 */
class ExistenciasPorLote extends ReporteInventario
{
    public function clave(): string
    {
        return 'inventario-lotes';
    }

    public function titulo(): string
    {
        return 'Existencias por lote';
    }

    public function descripcion(): string
    {
        return 'Existencia de cada lote por almacén con fechas de fabricación y caducidad.';
    }

    public function filtros(): array
    {
        return [
            self::filtroAlmacen(),
            Filtro::seleccion('caducidad', 'Caducidad', [
                ['valor' => 'vencidos', 'etiqueta' => 'Vencidos'],
                ['valor' => '30', 'etiqueta' => 'Vencen en 30 días'],
            ]),
        ];
    }

    public function columnas(): array
    {
        return [
            Columna::texto('articulo', 'Artículo', 40),
            Columna::texto('sku', 'SKU', 16),
            Columna::texto('lote', 'Lote', 16),
            Columna::texto('almacen', 'Almacén', 18),
            Columna::fecha('fecha_fabricacion', 'Fabricación'),
            Columna::fecha('fecha_caducidad', 'Caducidad'),
            Columna::entero('dias_para_caducar', 'Días para caducar'),
            Columna::cantidad('cantidad', 'Existencia'),
            Columna::texto('unidad', 'Unidad', 8),
        ];
    }

    public function fuente(FiltrosReporte $filtros): Builder
    {
        $hoy = RangoComercial::diaComercial(CarbonImmutable::now());

        return self::unirArticulo(DB::table('existencias')
            ->join('lotes_inventario', 'lotes_inventario.id', '=', 'existencias.lote_inventario_id')
            ->join('articulos_inventario', 'articulos_inventario.id', '=', 'existencias.articulo_inventario_id'))
            ->join('almacenes', 'almacenes.id', '=', 'existencias.almacen_id')
            ->where('existencias.cantidad', '!=', 0)
            ->when($filtros->entero('almacen'), fn (Builder $q, int $id) => $q->where('existencias.almacen_id', $id))
            ->when($filtros->valor('caducidad') === 'vencidos', fn (Builder $q) => $q->where('lotes_inventario.fecha_caducidad', '<', $hoy))
            ->when($filtros->valor('caducidad') === '30', fn (Builder $q) => $q->whereBetween('lotes_inventario.fecha_caducidad', [$hoy, CarbonImmutable::parse($hoy)->addDays(30)->toDateString()]))
            ->select([
                'existencias.id', 'articulos_inventario.id AS articulo_id', 'lotes_inventario.codigo AS lote', 'almacenes.nombre AS almacen',
                'lotes_inventario.fecha_fabricacion', 'lotes_inventario.fecha_caducidad', 'existencias.cantidad', ...self::columnasArticulo(),
            ])
            ->orderByRaw('CASE WHEN lotes_inventario.fecha_caducidad IS NULL THEN 1 ELSE 0 END')
            ->orderBy('lotes_inventario.fecha_caducidad')
            ->orderBy('existencias.id');
    }

    public function presentar(array $fila): array
    {
        $fila = self::conArticulo($fila);
        $caducidad = $fila['fecha_caducidad'] ?? null;

        if (is_string($caducidad) && $caducidad !== '') {
            $hoy = CarbonImmutable::parse(RangoComercial::diaComercial(CarbonImmutable::now()));
            $fila['dias_para_caducar'] = (int) $hoy->diffInDays(CarbonImmutable::parse(substr($caducidad, 0, 10)), false);
        }

        return $fila;
    }
}
