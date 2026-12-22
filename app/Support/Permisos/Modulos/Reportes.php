<?php

namespace App\Support\Permisos\Modulos;

use App\Support\Permisos\ModuloPermisos;

/**
 * Permisos del módulo «Reportes». Solo capacidades implementadas y verificadas en el backend.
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
        return [];
    }

    public static function rolesSugeridos(): array
    {
        return [];
    }
}
