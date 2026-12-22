<?php

namespace App\Support\Permisos\Modulos;

use App\Support\Permisos\ModuloPermisos;

/**
 * Permisos del módulo «Maquinaria y mantenimiento». Solo capacidades implementadas y verificadas en el backend.
 */
final class Maquinaria implements ModuloPermisos
{
    public static function clave(): string
    {
        return 'maquinaria';
    }

    public static function etiqueta(): string
    {
        return 'Maquinaria y mantenimiento';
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
