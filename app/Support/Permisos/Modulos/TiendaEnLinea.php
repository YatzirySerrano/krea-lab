<?php

namespace App\Support\Permisos\Modulos;

use App\Support\Permisos\ModuloPermisos;

/**
 * Permisos del módulo «Tienda en línea». Solo capacidades implementadas y verificadas en el backend.
 */
final class TiendaEnLinea implements ModuloPermisos
{
    public static function clave(): string
    {
        return 'tienda';
    }

    public static function etiqueta(): string
    {
        return 'Tienda en línea';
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
