<?php

namespace App\Support\Permisos\Modulos;

use App\Support\Permisos\ModuloPermisos;

/**
 * Permisos del módulo «Configuración». Solo capacidades implementadas y verificadas en el backend.
 */
final class Configuracion implements ModuloPermisos
{
    public static function clave(): string
    {
        return 'configuracion';
    }

    public static function etiqueta(): string
    {
        return 'Configuración';
    }

    public static function permisos(): array
    {
        return [
            'configuracion.empresa.consultar' => ['descripcion' => 'Consultar los datos de la empresa'],
            'configuracion.empresa.editar' => ['descripcion' => 'Editar los datos de la empresa', 'sensible' => true],
            'configuracion.catalogos.gestionar' => ['descripcion' => 'Gestionar unidades de medida, impuestos y categorías de materiales'],
            'configuracion.folios.gestionar' => ['descripcion' => 'Gestionar series de folios', 'sensible' => true],
        ];
    }

    public static function rolesSugeridos(): array
    {
        return [
            'auditor' => ['configuracion.empresa.consultar'],
        ];
    }
}
