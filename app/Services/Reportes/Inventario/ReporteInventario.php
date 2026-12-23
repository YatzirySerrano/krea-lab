<?php

namespace App\Services\Reportes\Inventario;

use App\Models\Almacen;
use App\Services\Reportes\Filtro;
use App\Services\Reportes\Reporte;
use Illuminate\Database\Query\Builder;

/**
 * Base de los reportes de inventario. Los costos y la valoración solo se muestran con `inventario.costos.consultar`.
 */
abstract class ReporteInventario extends Reporte
{
    public const string PERMISO_COSTOS = 'inventario.costos.consultar';

    public function grupo(): string
    {
        return 'Inventario';
    }

    public function permisos(): array
    {
        return ['reportes.inventario.consultar'];
    }

    protected static function filtroAlmacen(): Filtro
    {
        return Filtro::seleccion('almacen', 'Almacén', fn (): array => array_values(Almacen::query()->orderByDesc('es_predeterminado')->orderBy('nombre')
            ->get(['id', 'nombre'])->map(fn (Almacen $a): array => ['valor' => (string) $a->id, 'etiqueta' => $a->nombre])->all()));
    }

    /**
     * Une nombre, SKU y unidad del artículo (material o variante de producto) a una consulta con `articulos_inventario`.
     */
    protected static function unirArticulo(Builder $consulta): Builder
    {
        return $consulta
            ->leftJoin('materiales', 'materiales.articulo_inventario_id', '=', 'articulos_inventario.id')
            ->leftJoin('variantes_producto', 'variantes_producto.articulo_inventario_id', '=', 'articulos_inventario.id')
            ->leftJoin('productos', 'productos.id', '=', 'variantes_producto.producto_id')
            ->leftJoin('unidades_medida', 'unidades_medida.id', '=', 'articulos_inventario.unidad_medida_id');
    }

    /**
     * Columnas de selección de `unirArticulo()` (deben ir también en el GROUP BY si se agrupa).
     *
     * @return list<string>
     */
    protected static function columnasArticulo(): array
    {
        return [
            'materiales.nombre AS material_nombre', 'productos.nombre AS producto_nombre', 'variantes_producto.nombre AS variante_nombre',
            'materiales.sku AS material_sku', 'variantes_producto.sku AS variante_sku', 'unidades_medida.clave AS unidad',
        ];
    }

    /**
     * @return list<string>
     */
    protected static function agrupacionArticulo(): array
    {
        return ['materiales.nombre', 'productos.nombre', 'variantes_producto.nombre', 'materiales.sku', 'variantes_producto.sku', 'unidades_medida.clave'];
    }

    /**
     * Nombre visible igual que `ArticuloInventario::nombreVisible()`.
     *
     * @param  array<string, mixed>  $fila
     * @return array<string, mixed>
     */
    protected static function conArticulo(array $fila): array
    {
        if (! array_key_exists('material_nombre', $fila)) {
            return $fila;
        }

        $producto = is_string($fila['producto_nombre'] ?? null) ? $fila['producto_nombre'] : null;
        $variante = is_string($fila['variante_nombre'] ?? null) && $fila['variante_nombre'] !== '' ? $fila['variante_nombre'] : null;

        $fila['articulo'] = $fila['material_nombre']
            ?? ($producto !== null ? ($variante !== null ? "{$producto} — {$variante}" : $producto) : 'Artículo #'.($fila['articulo_id'] ?? ''));
        $fila['sku'] = $fila['material_sku'] ?? $fila['variante_sku'] ?? null;

        return $fila;
    }
}
