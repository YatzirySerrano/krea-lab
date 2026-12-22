<?php

namespace App\Support\Permisos\Modulos;

use App\Support\Permisos\ModuloPermisos;

/**
 * Permisos del módulo «Compras». Solo capacidades implementadas y verificadas en el backend.
 */
final class Compras implements ModuloPermisos
{
    public static function clave(): string
    {
        return 'compras';
    }

    public static function etiqueta(): string
    {
        return 'Compras';
    }

    public static function permisos(): array
    {
        return [
            'compras.proveedores.consultar' => ['descripcion' => 'Consultar proveedores'],
            'compras.proveedores.gestionar' => ['descripcion' => 'Crear y editar proveedores'],
            'compras.ordenes.consultar' => ['descripcion' => 'Consultar órdenes de compra'],
            'compras.ordenes.gestionar' => ['descripcion' => 'Crear, editar y enviar órdenes de compra'],
            'compras.ordenes.cancelar' => ['descripcion' => 'Cancelar órdenes de compra', 'sensible' => true],
            'compras.precios.consultar' => ['descripcion' => 'Consultar precios de adquisición e historial de costos de proveedores', 'sensible' => true],
            'compras.recepciones.registrar' => ['descripcion' => 'Registrar recepciones de mercancía'],
            'compras.solicitudes.consultar' => ['descripcion' => 'Consultar solicitudes de compra'],
            'compras.solicitudes.crear' => ['descripcion' => 'Crear, editar y enviar a aprobación solicitudes de compra'],
            'compras.solicitudes.aprobar' => ['descripcion' => 'Aprobar o rechazar solicitudes de compra', 'sensible' => true],
            'compras.cotizaciones.consultar' => ['descripcion' => 'Consultar cotizaciones de proveedores y descargar sus archivos (precios solo con permiso de precios)'],
            'compras.cotizaciones.gestionar' => ['descripcion' => 'Registrar y comparar cotizaciones de proveedores y seleccionar la ganadora'],
        ];
    }

    public static function rolesSugeridos(): array
    {
        return [
            'compras' => [
                'compras.proveedores.consultar', 'compras.proveedores.gestionar', 'compras.ordenes.consultar',
                'compras.ordenes.gestionar', 'compras.precios.consultar', 'compras.recepciones.registrar',
                'compras.solicitudes.consultar', 'compras.solicitudes.crear', 'compras.cotizaciones.consultar',
                'compras.cotizaciones.gestionar',
            ],
            'inventario' => [
                'compras.ordenes.consultar', 'compras.recepciones.registrar', 'compras.solicitudes.consultar',
                'compras.solicitudes.crear',
            ],
            'produccion' => ['compras.solicitudes.consultar', 'compras.solicitudes.crear'],
        ];
    }
}
