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
        return [
            'produccion.recetas.consultar' => ['descripcion' => 'Consultar recetas y sus versiones (sin costos)'],
            'produccion.recetas.editar' => ['descripcion' => 'Crear recetas y editar versiones en borrador'],
            'produccion.recetas.activar' => ['descripcion' => 'Activar y retirar versiones de receta', 'sensible' => true],
            'produccion.costos.consultar' => ['descripcion' => 'Consultar costeo estándar, tarifas, márgenes y precios sugeridos', 'sensible' => true],
            'produccion.tarifas.editar' => ['descripcion' => 'Registrar nuevas vigencias de tarifas de costeo', 'sensible' => true],
        ];
    }

    public static function rolesSugeridos(): array
    {
        return [
            'produccion' => [
                'produccion.recetas.consultar',
                'produccion.recetas.editar',
            ],
        ];
    }
}
