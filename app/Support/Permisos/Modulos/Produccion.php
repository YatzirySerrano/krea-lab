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
            'produccion.ordenes.consultar' => ['descripcion' => 'Consultar el tablero, las órdenes de producción y su hoja de trabajo (sin costos)'],
            'produccion.ordenes.planificar' => ['descripcion' => 'Crear órdenes de producción, planificarlas (congela receta y costo estándar), asignar máquina y liberarlas'],
            'produccion.ordenes.dividir' => ['descripcion' => 'Dividir órdenes de producción y crear divisiones nuevas de una línea de pedido'],
            'produccion.ordenes.ejecutar' => ['descripcion' => 'Iniciar, pausar y reanudar órdenes; registrar tiempos, consumo real, control de calidad y terminación'],
            'produccion.ordenes.cancelar' => ['descripcion' => 'Cancelar órdenes de producción que aún no inician'],
            'produccion.ordenes.cancelar_en_proceso' => ['descripcion' => 'Cancelar órdenes en proceso: el material consumido se registra como merma', 'sensible' => true],
        ];
    }

    public static function rolesSugeridos(): array
    {
        return [
            'produccion' => [
                'produccion.recetas.consultar',
                'produccion.recetas.editar',
                'produccion.ordenes.consultar',
                'produccion.ordenes.planificar',
                'produccion.ordenes.dividir',
                'produccion.ordenes.ejecutar',
                'produccion.ordenes.cancelar',
            ],
        ];
    }
}
