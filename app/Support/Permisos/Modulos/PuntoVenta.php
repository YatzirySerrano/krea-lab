<?php

namespace App\Support\Permisos\Modulos;

use App\Support\Permisos\ModuloPermisos;

/**
 * Permisos del módulo «Punto de venta». Solo capacidades implementadas y verificadas en el backend.
 */
final class PuntoVenta implements ModuloPermisos
{
    public static function clave(): string
    {
        return 'punto_venta';
    }

    public static function etiqueta(): string
    {
        return 'Punto de venta';
    }

    public static function permisos(): array
    {
        return [
            'punto_venta.vender' => ['descripcion' => 'Vender en mostrador desde su propia sesión de caja e imprimir tickets'],
            'punto_venta.sesiones.operar' => ['descripcion' => 'Abrir su sesión de caja y hacer su corte'],
            'punto_venta.efectivo.registrar' => ['descripcion' => 'Registrar entradas y salidas de efectivo en su sesión de caja'],
            'punto_venta.descuentos.aplicar' => ['descripcion' => 'Otorgar descuentos manuales por línea en el mostrador', 'sensible' => true],
            'punto_venta.ventas.cancelar' => ['descripcion' => 'Cancelar ventas del día por reversa (nota de crédito y reembolso)', 'sensible' => true],
            'punto_venta.sesiones.supervisar' => ['descripcion' => 'Hacer el corte de sesiones de otros cajeros', 'sensible' => true],
            'punto_venta.cortes.consultar' => ['descripcion' => 'Consultar sesiones, cortes, tickets y el reporte de ventas de todas las cajas'],
            'punto_venta.cajas.administrar' => ['descripcion' => 'Crear y editar cajas y sus cuentas financieras', 'sensible' => true],
            'punto_venta.promociones.gestionar' => ['descripcion' => 'Crear y editar promociones y cupones'],
        ];
    }

    public static function rolesSugeridos(): array
    {
        return [
            'ventas' => ['punto_venta.vender', 'punto_venta.sesiones.operar', 'punto_venta.efectivo.registrar'],
            'finanzas' => ['punto_venta.cortes.consultar', 'punto_venta.sesiones.supervisar', 'punto_venta.cajas.administrar'],
        ];
    }
}
