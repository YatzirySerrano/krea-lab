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
        return [
            'maquinaria.maquinas.consultar' => ['descripcion' => 'Consultar máquinas, su uso, refacciones y documentos no restringidos'],
            'maquinaria.maquinas.administrar' => ['descripcion' => 'Dar de alta y editar máquinas, tipos, refacciones y planes de mantenimiento; cambiar su estado'],
            'maquinaria.mantenimientos.consultar' => ['descripcion' => 'Consultar mantenimientos y alertas; recibir avisos de mantenimiento preventivo'],
            'maquinaria.mantenimientos.registrar' => ['descripcion' => 'Registrar uso de máquinas, mantenimientos e incidencias; atender alertas'],
            'maquinaria.documentos.gestionar' => ['descripcion' => 'Subir, eliminar y descargar documentos de máquinas, incluidas facturas'],
        ];
    }

    public static function rolesSugeridos(): array
    {
        return [
            'produccion' => [
                'maquinaria.maquinas.consultar',
                'maquinaria.mantenimientos.consultar',
                'maquinaria.mantenimientos.registrar',
            ],
        ];
    }
}
