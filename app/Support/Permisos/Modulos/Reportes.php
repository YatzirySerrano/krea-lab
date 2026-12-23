<?php

namespace App\Support\Permisos\Modulos;

use App\Support\Permisos\ModuloPermisos;

/**
 * Permisos del módulo «Reportes». Solo capacidades implementadas y verificadas en el backend.
 *
 * Consultar un reporte no da acceso a sus columnas sensibles: costos, márgenes, precios de compra, sueldos y datos
 * personales siguen exigiendo el permiso de su módulo (`comercial.costos.consultar`, `inventario.costos.consultar`,
 * `personal.compensaciones.consultar`…). La cobranza y las cuentas por pagar usan `finanzas.reportes.consultar`.
 */
final class Reportes implements ModuloPermisos
{
    public static function clave(): string
    {
        return 'reportes';
    }

    public static function etiqueta(): string
    {
        return 'Reportes';
    }

    public static function permisos(): array
    {
        return [
            'reportes.ventas.consultar' => ['descripcion' => 'Consultar reportes de ventas y cobros por canal, producto, categoría, cliente, vendedor y método de pago'],
            'reportes.compras.consultar' => ['descripcion' => 'Consultar el reporte de compras por proveedor (importes solo con permiso de precios de compra)'],
            'reportes.inventario.consultar' => ['descripcion' => 'Consultar reportes de existencias, kardex, rotación y lotes (valoración solo con permiso de costos)'],
            'reportes.produccion.consultar' => ['descripcion' => 'Consultar reportes de órdenes de producción y uso de máquinas (varianzas solo con permiso de costos)'],
            'reportes.posventa.consultar' => ['descripcion' => 'Consultar reportes de devoluciones y garantías'],
            'reportes.personal.consultar' => ['descripcion' => 'Consultar reportes de asistencia y ausencias (sueldos solo con permiso de compensaciones)'],
            'reportes.exportar' => ['descripcion' => 'Exportar e imprimir los reportes que puede consultar (CSV, Excel y PDF)', 'sensible' => true],
        ];
    }

    public static function rolesSugeridos(): array
    {
        return [
            'ventas' => ['reportes.ventas.consultar'],
            'finanzas' => ['reportes.ventas.consultar', 'reportes.compras.consultar', 'reportes.inventario.consultar', 'reportes.exportar'],
            'compras' => ['reportes.compras.consultar', 'reportes.inventario.consultar'],
            'inventario' => ['reportes.inventario.consultar'],
            'produccion' => ['reportes.produccion.consultar'],
            'atencion_cliente' => ['reportes.posventa.consultar'],
            'recursos_humanos' => ['reportes.personal.consultar'],
        ];
    }
}
