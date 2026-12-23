<?php

namespace App\Services\Reportes\Ventas;

use App\Services\Reportes\Columna;
use App\Services\Reportes\FiltrosReporte;
use Illuminate\Database\Query\Builder;

/**
 * Ventas por categoría del producto vendido (la categoría asignada al producto, sin acumular en la categoría padre).
 * Las líneas sin producto (envío, servicios, cargos) se agrupan como «Sin categoría».
 */
class VentasPorCategoria extends VentasAgrupadas
{
    public function clave(): string
    {
        return 'ventas-por-categoria';
    }

    public function titulo(): string
    {
        return 'Ventas por categoría';
    }

    public function descripcion(): string
    {
        return 'Importe vendido por categoría de producto, con costo y margen según permisos.';
    }

    protected function columnasDimension(): array
    {
        return [Columna::texto('categoria', 'Categoría', 32)];
    }

    protected function agrupar(Builder $lineas, FiltrosReporte $filtros): Builder
    {
        return $lineas
            ->leftJoin('variantes_producto', 'variantes_producto.id', '=', 'lineas_venta.variante_producto_id')
            ->leftJoin('productos', 'productos.id', '=', 'variantes_producto.producto_id')
            ->leftJoin('categorias_productos', 'categorias_productos.id', '=', 'productos.categoria_producto_id')
            ->groupBy('categorias_productos.id', 'categorias_productos.nombre')
            ->selectRaw('categorias_productos.nombre AS categoria');
    }

    public function presentar(array $fila): array
    {
        $fila = parent::presentar($fila);

        if (array_key_exists('categoria', $fila) && $fila['categoria'] === null) {
            $fila['categoria'] = 'Sin categoría';
        }

        return $fila;
    }
}
