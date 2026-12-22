<?php

namespace App\Support\Permisos\Modulos;

use App\Support\Permisos\ModuloPermisos;

/**
 * Permisos del módulo «Finanzas». Solo capacidades implementadas y verificadas en el backend.
 */
final class Finanzas implements ModuloPermisos
{
    public static function clave(): string
    {
        return 'finanzas';
    }

    public static function etiqueta(): string
    {
        return 'Finanzas';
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
