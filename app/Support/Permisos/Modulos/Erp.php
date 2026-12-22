<?php

namespace App\Support\Permisos\Modulos;

use App\Support\Permisos\CatalogoPermisos;
use App\Support\Permisos\ModuloPermisos;

/**
 * Permisos del módulo «Acceso general». Solo capacidades implementadas y verificadas en el backend.
 */
final class Erp implements ModuloPermisos
{
    public static function clave(): string
    {
        return 'erp';
    }

    public static function etiqueta(): string
    {
        return 'Acceso general';
    }

    public static function permisos(): array
    {
        return [
            CatalogoPermisos::ACCESO_ERP => ['descripcion' => 'Ingresar al ERP administrativo'],
        ];
    }

    public static function rolesSugeridos(): array
    {
        return [];
    }
}
