<?php

namespace App\Support\Permisos\Modulos;

use App\Support\Permisos\ModuloPermisos;

/**
 * Permisos del módulo «Producción». Solo capacidades implementadas y verificadas en el backend.
 */
final class Produccion implements ModuloPermisos
{
    public static function clave(): string
    {
        return 'produccion';
    }

    public static function etiqueta(): string
    {
        return 'Producción';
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
