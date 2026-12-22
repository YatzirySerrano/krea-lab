<?php

namespace App\Support\Permisos\Modulos;

use App\Support\Permisos\ModuloPermisos;

/**
 * Permisos del módulo «Compras». Solo capacidades implementadas y verificadas en el backend.
 */
final class Compras implements ModuloPermisos
{
    public static function clave(): string
    {
        return 'compras';
    }

    public static function etiqueta(): string
    {
        return 'Compras';
    }

    public static function permisos(): array
    {
        return [
            'compras.proveedores.consultar' => ['descripcion' => 'Consultar proveedores'],
            'compras.proveedores.gestionar' => ['descripcion' => 'Crear y editar proveedores'],
            'compras.ordenes.consultar' => ['descripcion' => 'Consultar órdenes de compra'],
            'compras.ordenes.gestionar' => ['descripcion' => 'Crear, editar y enviar órdenes de compra'],
            'compras.ordenes.cancelar' => ['descripcion' => 'Cancelar órdenes de compra', 'sensible' => true],
            'compras.recepciones.registrar' => ['descripcion' => 'Registrar recepciones de mercancía'],
        ];
    }

    public static function rolesSugeridos(): array
    {
        return [];
    }
}
