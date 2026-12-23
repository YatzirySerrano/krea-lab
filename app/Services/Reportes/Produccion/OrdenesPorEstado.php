<?php

namespace App\Services\Reportes\Produccion;

use App\Enums\EstadoOrdenProduccion;
use App\Services\Reportes\Columna;
use App\Services\Reportes\FiltrosReporte;
use App\Services\Reportes\IndicadoresOperativos;
use App\Services\Reportes\Reporte;

/**
 * Órdenes de producción por estado (situación actual), desde `IndicadoresOperativos`: los mismos números de
 * «en cola» y «en proceso» que el tablero de inicio.
 */
class OrdenesPorEstado extends Reporte
{
    public function __construct(private readonly IndicadoresOperativos $operativos) {}

    public function clave(): string
    {
        return 'produccion-por-estado';
    }

    public function titulo(): string
    {
        return 'Órdenes de producción por estado';
    }

    public function descripcion(): string
    {
        return 'Número de órdenes y cantidades planeadas, producidas, aprobadas y rechazadas por estado.';
    }

    public function grupo(): string
    {
        return 'Producción';
    }

    public function permisos(): array
    {
        return ['reportes.produccion.consultar'];
    }

    public function filtros(): array
    {
        return [];
    }

    public function columnas(): array
    {
        return [
            Columna::texto('estado', 'Estado', 20),
            Columna::entero('ordenes', 'Órdenes', true),
            Columna::cantidad('cantidad_planeada', 'Planeada', true),
            Columna::cantidad('cantidad_producida', 'Producida', true),
            Columna::cantidad('cantidad_aprobada', 'Aprobada', true),
            Columna::cantidad('cantidad_rechazada', 'Rechazada', true),
        ];
    }

    public function notas(): array
    {
        return ['Situación actual de todas las órdenes, sin filtro de fechas. Las cantidades están en piezas del producto.'];
    }

    public function fuente(FiltrosReporte $filtros): array
    {
        $filas = [];

        foreach ($this->operativos->ordenesProduccionPorEstado() as $estado => $datos) {
            $filas[] = ['estado' => EstadoOrdenProduccion::from($estado)->etiqueta(), ...$datos];
        }

        return $filas;
    }
}
