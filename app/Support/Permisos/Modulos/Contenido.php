<?php

namespace App\Support\Permisos\Modulos;

use App\Support\Permisos\ModuloPermisos;

/**
 * Permisos del módulo «Tienda en línea y contenido». Solo capacidades implementadas y verificadas en el backend.
 */
final class Contenido implements ModuloPermisos
{
    public static function clave(): string
    {
        return 'contenido';
    }

    public static function etiqueta(): string
    {
        return 'Tienda en línea y contenido';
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
