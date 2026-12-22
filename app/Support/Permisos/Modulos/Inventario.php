<?php

namespace App\Support\Permisos\Modulos;

use App\Support\Permisos\ModuloPermisos;

/**
 * Permisos del módulo «Inventario». Solo capacidades implementadas y verificadas en el backend.
 */
final class Inventario implements ModuloPermisos
{
    public static function clave(): string
    {
        return 'inventario';
    }

    public static function etiqueta(): string
    {
        return 'Inventario';
    }

    public static function permisos(): array
    {
        return [
            'inventario.materiales.consultar' => ['descripcion' => 'Consultar materiales e insumos'],
            'inventario.materiales.gestionar' => ['descripcion' => 'Crear y editar materiales e insumos'],
            'inventario.almacenes.gestionar' => ['descripcion' => 'Gestionar almacenes'],
            'inventario.existencias.consultar' => ['descripcion' => 'Consultar existencias y movimientos; recibir alertas de inventario bajo'],
            'inventario.costos.consultar' => ['descripcion' => 'Ver costos y valoración de inventario', 'sensible' => true],
            'inventario.movimientos.ajustar' => ['descripcion' => 'Registrar ajustes, mermas e inventario inicial', 'sensible' => true],
            'inventario.movimientos.transferir' => ['descripcion' => 'Transferir existencias entre almacenes'],
        ];
    }

    public static function rolesSugeridos(): array
    {
        return [
            'inventario' => [
                'inventario.materiales.consultar', 'inventario.materiales.gestionar', 'inventario.existencias.consultar',
                'inventario.movimientos.transferir',
            ],
            'compras' => ['inventario.materiales.consultar', 'inventario.existencias.consultar'],
            'produccion' => ['inventario.materiales.consultar', 'inventario.existencias.consultar'],
        ];
    }
}
