<?php

namespace App\Support\Permisos\Modulos;

use App\Support\Permisos\ModuloPermisos;

/**
 * Permisos del módulo «Personal». Solo capacidades implementadas y verificadas en el backend.
 */
final class Personal implements ModuloPermisos
{
    public static function clave(): string
    {
        return 'personal';
    }

    public static function etiqueta(): string
    {
        return 'Personal';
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
