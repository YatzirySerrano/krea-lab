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
            'inventario.almacenes.gestionar' => ['descripcion' => 'Gestionar almacenes y sus ubicaciones internas'],
            'inventario.existencias.consultar' => ['descripcion' => 'Consultar existencias, lotes y movimientos; recibir alertas de inventario bajo'],
            'inventario.lotes.gestionar' => ['descripcion' => 'Registrar lotes y editar sus fechas de fabricación, caducidad y notas'],
            'inventario.costos.consultar' => ['descripcion' => 'Ver costos y valoración de inventario', 'sensible' => true],
            'inventario.movimientos.ajustar' => ['descripcion' => 'Registrar ajustes, mermas e inventario inicial', 'sensible' => true],
            'inventario.movimientos.transferir' => ['descripcion' => 'Transferir existencias entre almacenes y ubicaciones'],
            'inventario.conteos.consultar' => ['descripcion' => 'Consultar conteos físicos e imprimir hojas de conteo'],
            'inventario.conteos.gestionar' => ['descripcion' => 'Crear, iniciar, capturar y cancelar conteos físicos'],
            'inventario.conteos.cerrar' => ['descripcion' => 'Cerrar conteos físicos y generar los ajustes de inventario por diferencia', 'sensible' => true],
        ];
    }

    public static function rolesSugeridos(): array
    {
        return [
            'inventario' => [
                'inventario.materiales.consultar', 'inventario.materiales.gestionar', 'inventario.existencias.consultar',
                'inventario.movimientos.transferir', 'inventario.lotes.gestionar', 'inventario.conteos.consultar',
                'inventario.conteos.gestionar',
            ],
            'compras' => ['inventario.materiales.consultar', 'inventario.existencias.consultar'],
            'produccion' => ['inventario.materiales.consultar', 'inventario.existencias.consultar'],
            'auditor' => ['inventario.conteos.consultar'],
        ];
    }
}
