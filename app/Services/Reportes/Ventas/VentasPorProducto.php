<?php

namespace App\Services\Reportes\Ventas;

use App\Enums\CanalPedido;
use App\Enums\ConceptoLinea;
use App\Services\Reportes\Columna;
use App\Services\Reportes\Filtro;
use App\Services\Reportes\FiltrosReporte;
use Illuminate\Database\Query\Builder;

/**
 * Ventas por producto (variante) o concepto de la línea (envío, cargos), con costo, utilidad y margen según permisos.
 */
class VentasPorProducto extends VentasAgrupadas
{
    public function clave(): string
    {
        return 'ventas-por-producto';
    }

    public function titulo(): string
    {
        return 'Ventas por producto';
    }

    public function descripcion(): string
    {
        return 'Cantidad e importe vendido por producto o concepto; costo y margen con los permisos correspondientes.';
    }

    public function filtros(): array
    {
        return [
            Filtro::rango(),
            Filtro::seleccion('canal', 'Canal', CanalPedido::opciones()),
            Filtro::texto('buscar', 'Producto o SKU'),
        ];
    }

    protected function columnasDimension(): array
    {
        return [
            Columna::texto('descripcion', 'Producto o concepto', 40),
            Columna::texto('sku', 'SKU', 16),
        ];
    }

    protected function agrupar(Builder $lineas, FiltrosReporte $filtros): Builder
    {
        return $lineas
            ->when($filtros->valor('buscar'), fn (Builder $q, string $texto) => $q->where(fn (Builder $b) => $b
                ->where('lineas_venta.descripcion', 'like', "%{$texto}%")->orWhere('lineas_venta.sku', 'like', "%{$texto}%")))
            ->groupBy('lineas_venta.variante_producto_id', 'lineas_venta.concepto')
            ->selectRaw('lineas_venta.concepto AS concepto, MAX(lineas_venta.descripcion) AS descripcion, MAX(lineas_venta.sku) AS sku');
    }

    public function presentar(array $fila): array
    {
        $fila = parent::presentar($fila);
        $concepto = ConceptoLinea::tryFrom((string) ($fila['concepto'] ?? ''));

        if (in_array($concepto, [ConceptoLinea::Envio, ConceptoLinea::CargoCancelacion], true)) {
            $fila['descripcion'] = $concepto->etiqueta();
        }

        return $fila;
    }
}
