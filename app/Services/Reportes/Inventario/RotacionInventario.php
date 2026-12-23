<?php

namespace App\Services\Reportes\Inventario;

use App\Enums\TipoMovimientoInventario;
use App\Services\Reportes\Columna;
use App\Services\Reportes\Filtro;
use App\Services\Reportes\FiltrosReporte;
use App\Support\Decimal;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Rotación por artículo en el periodo: consumo (salidas por venta y por producción, menos devoluciones de clientes)
 * frente a la existencia actual. Cobertura = existencia actual ÷ consumo diario promedio del periodo.
 */
class RotacionInventario extends ReporteInventario
{
    /** Días comerciales del último rango consultado (lo fija `fuente()`, lo usa `presentar()`). */
    private int $dias = 1;

    public function clave(): string
    {
        return 'inventario-rotacion';
    }

    public function titulo(): string
    {
        return 'Rotación de inventario';
    }

    public function descripcion(): string
    {
        return 'Consumo del periodo por artículo, existencia actual y días de cobertura.';
    }

    public function filtros(): array
    {
        return [Filtro::rango(), self::filtroAlmacen()];
    }

    public function columnas(): array
    {
        return [
            Columna::texto('articulo', 'Artículo', 40),
            Columna::texto('sku', 'SKU', 16),
            Columna::texto('unidad', 'Unidad', 8),
            Columna::cantidad('entradas', 'Entradas'),
            Columna::cantidad('consumo', 'Consumo'),
            Columna::cantidad('existencia', 'Existencia actual'),
            Columna::cantidad('cobertura_dias', 'Cobertura (días)'),
            Columna::centavos('costo_consumo_centavos', 'Costo del consumo')->requiere(self::PERMISO_COSTOS),
        ];
    }

    public function notas(): array
    {
        return [
            'Consumo = salidas por venta y por producción − devoluciones de clientes. Entradas = compras, producción terminada, ajustes positivos e inventario inicial.',
            'Cobertura = existencia actual × días del periodo ÷ consumo. Sin consumo no se calcula. Las transferencias entre almacenes no cuentan.',
        ];
    }

    public function fuente(FiltrosReporte $filtros): Builder
    {
        $rango = $filtros->rangoRequerido();
        $this->dias = $filtros->diasDelRango();
        $almacen = $filtros->entero('almacen');
        $consumo = array_map(fn (TipoMovimientoInventario $t): string => $t->value, [
            TipoMovimientoInventario::SalidaVenta, TipoMovimientoInventario::ConsumoProduccion, TipoMovimientoInventario::DevolucionCliente,
        ]);
        $entradas = array_map(fn (TipoMovimientoInventario $t): string => $t->value, [
            TipoMovimientoInventario::EntradaCompra, TipoMovimientoInventario::EntradaProduccion, TipoMovimientoInventario::AjustePositivo,
            TipoMovimientoInventario::InventarioInicial,
        ]);
        $marcadoresConsumo = implode(', ', array_fill(0, count($consumo), '?'));
        $marcadoresEntradas = implode(', ', array_fill(0, count($entradas), '?'));

        return self::unirArticulo(DB::table('movimientos_inventario')
            ->join('articulos_inventario', 'articulos_inventario.id', '=', 'movimientos_inventario.articulo_inventario_id'))
            ->where('movimientos_inventario.created_at', '>=', $rango->desde)->where('movimientos_inventario.created_at', '<', $rango->hasta)
            ->when($almacen, fn (Builder $q, int $id) => $q->where('movimientos_inventario.almacen_id', $id))
            ->groupBy('articulos_inventario.id', ...self::agrupacionArticulo())
            ->select(['articulos_inventario.id AS articulo_id', ...self::columnasArticulo()])
            ->selectRaw(
                "COALESCE(SUM(CASE WHEN movimientos_inventario.tipo IN ({$marcadoresEntradas}) THEN movimientos_inventario.cantidad ELSE 0 END), 0) AS entradas, "
                ."-COALESCE(SUM(CASE WHEN movimientos_inventario.tipo IN ({$marcadoresConsumo}) THEN movimientos_inventario.cantidad ELSE 0 END), 0) AS consumo, "
                ."-COALESCE(SUM(CASE WHEN movimientos_inventario.tipo IN ({$marcadoresConsumo}) THEN movimientos_inventario.costo_total_centavos ELSE 0 END), 0) AS costo_consumo_centavos",
                [...$entradas, ...$consumo, ...$consumo],
            )
            ->selectSub(DB::table('existencias')->selectRaw('COALESCE(SUM(cantidad), 0)')
                ->whereColumn('existencias.articulo_inventario_id', 'articulos_inventario.id')
                ->when($almacen, fn (Builder $q, int $id) => $q->where('existencias.almacen_id', $id)), 'existencia')
            ->orderByDesc('consumo');
    }

    public function presentar(array $fila): array
    {
        $fila = self::conArticulo($fila);

        if (array_key_exists('consumo', $fila)) {
            $consumo = Decimal::normalizar(is_float($fila['consumo']) ? $fila['consumo'] : (string) $fila['consumo']);
            $existencia = Decimal::normalizar(is_float($fila['existencia']) ? $fila['existencia'] : (string) $fila['existencia']);
            $fila['cobertura_dias'] = Decimal::esPositivo($consumo)
                ? Decimal::dividir(Decimal::multiplicar($existencia, (string) $this->dias, 4), $consumo, 1)
                : null;
        }

        return $fila;
    }
}
