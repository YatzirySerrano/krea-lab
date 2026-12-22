<?php

namespace App\Support\Permisos\Modulos;

use App\Support\Permisos\ModuloPermisos;

/**
 * Permisos del módulo «Posventa». Solo capacidades implementadas y verificadas en el backend.
 */
final class Posventa implements ModuloPermisos
{
    public static function clave(): string
    {
        return 'posventa';
    }

    public static function etiqueta(): string
    {
        return 'Posventa';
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
