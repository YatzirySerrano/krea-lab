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
        return [];
    }

    public static function rolesSugeridos(): array
    {
        return [];
    }
}
