<?php

namespace App\Services\Reportes\Inventario;

use App\Enums\TipoMovimientoInventario;
use App\Services\Reportes\Columna;
use App\Services\Reportes\Filtro;
use App\Services\Reportes\FiltrosReporte;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Kardex: movimientos de inventario del periodo en orden cronológico, con el saldo resultante de cada uno.
 */
class Kardex extends ReporteInventario
{
    public function clave(): string
    {
        return 'inventario-kardex';
    }

    public function titulo(): string
    {
        return 'Movimientos (kardex)';
    }

    public function descripcion(): string
    {
        return 'Entradas y salidas por artículo y almacén con saldo resultante; costos con permiso.';
    }

    public function filtros(): array
    {
        return [
            Filtro::rango(),
            self::filtroAlmacen(),
            Filtro::seleccion('tipo', 'Movimiento', TipoMovimientoInventario::opciones()),
            Filtro::texto('buscar', 'Artículo o SKU'),
        ];
    }

    public function columnas(): array
    {
        return [
            Columna::fechaHora('fecha', 'Fecha'),
            Columna::texto('movimiento', 'Movimiento', 22),
            Columna::texto('articulo', 'Artículo', 36),
            Columna::texto('sku', 'SKU', 16),
            Columna::texto('almacen', 'Almacén', 18),
            Columna::texto('lote', 'Lote', 14),
            Columna::cantidad('cantidad', 'Cantidad'),
            Columna::cantidad('saldo_resultante', 'Saldo'),
            Columna::centavos('costo_total_centavos', 'Costo')->requiere(self::PERMISO_COSTOS),
            Columna::texto('motivo', 'Referencia', 36),
        ];
    }

    public function notas(): array
    {
        return ['Cantidades con signo: positivas entran, negativas salen. El saldo es la existencia del artículo en ese almacén después del movimiento.'];
    }

    public function fuente(FiltrosReporte $filtros): Builder
    {
        $rango = $filtros->rangoRequerido();

        return self::unirArticulo(DB::table('movimientos_inventario')
            ->join('articulos_inventario', 'articulos_inventario.id', '=', 'movimientos_inventario.articulo_inventario_id'))
            ->join('almacenes', 'almacenes.id', '=', 'movimientos_inventario.almacen_id')
            ->leftJoin('lotes_inventario', 'lotes_inventario.id', '=', 'movimientos_inventario.lote_inventario_id')
            ->where('movimientos_inventario.created_at', '>=', $rango->desde)->where('movimientos_inventario.created_at', '<', $rango->hasta)
            ->when($filtros->entero('almacen'), fn (Builder $q, int $id) => $q->where('movimientos_inventario.almacen_id', $id))
            ->when($filtros->valor('tipo'), fn (Builder $q, string $tipo) => $q->where('movimientos_inventario.tipo', $tipo))
            ->when($filtros->valor('buscar'), fn (Builder $q, string $texto) => $q->where(fn (Builder $b) => $b
                ->where('materiales.nombre', 'like', "%{$texto}%")->orWhere('materiales.sku', 'like', "%{$texto}%")
                ->orWhere('productos.nombre', 'like', "%{$texto}%")->orWhere('variantes_producto.sku', 'like', "%{$texto}%")))
            ->select([
                'movimientos_inventario.id', 'movimientos_inventario.created_at AS fecha', 'movimientos_inventario.tipo AS tipo_movimiento',
                'articulos_inventario.id AS articulo_id', 'almacenes.nombre AS almacen', 'lotes_inventario.codigo AS lote',
                'movimientos_inventario.cantidad', 'movimientos_inventario.saldo_resultante', 'movimientos_inventario.costo_total_centavos',
                'movimientos_inventario.motivo', ...self::columnasArticulo(),
            ])
            ->orderBy('movimientos_inventario.id');
    }

    public function presentar(array $fila): array
    {
        $fila = self::conArticulo($fila);

        if (array_key_exists('tipo_movimiento', $fila)) {
            $fila['movimiento'] = TipoMovimientoInventario::tryFrom((string) $fila['tipo_movimiento'])?->etiqueta();
        }

        return $fila;
    }
}
