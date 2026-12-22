<?php

namespace App\Support\Permisos\Modulos;

use App\Support\Permisos\ModuloPermisos;

/**
 * Permisos del módulo «Comercial». Solo capacidades implementadas y verificadas en el backend.
 */
final class Comercial implements ModuloPermisos
{
    public static function clave(): string
    {
        return 'comercial';
    }

    public static function etiqueta(): string
    {
        return 'Comercial';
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
