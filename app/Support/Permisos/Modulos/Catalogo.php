<?php

namespace App\Support\Permisos\Modulos;

use App\Support\Permisos\ModuloPermisos;

/**
 * Permisos del módulo «Catálogo». Solo capacidades implementadas y verificadas en el backend.
 */
final class Catalogo implements ModuloPermisos
{
    public static function clave(): string
    {
        return 'catalogo';
    }

    public static function etiqueta(): string
    {
        return 'Catálogo';
    }

    public static function permisos(): array
    {
        return [
            'catalogo.productos.consultar' => ['descripcion' => 'Consultar productos'],
            'catalogo.productos.crear' => ['descripcion' => 'Crear y duplicar productos'],
            'catalogo.productos.editar' => ['descripcion' => 'Editar productos, variantes, multimedia y personalización'],
            'catalogo.productos.publicar' => ['descripcion' => 'Publicar, despublicar y archivar productos'],
            'catalogo.productos.editar_precios' => ['descripcion' => 'Modificar precios de venta', 'sensible' => true],
            'catalogo.productos.consultar_costos' => ['descripcion' => 'Ver y editar costos estimados de productos', 'sensible' => true],
            'catalogo.categorias.gestionar' => ['descripcion' => 'Gestionar categorías y subcategorías'],
            'catalogo.colecciones.gestionar' => ['descripcion' => 'Gestionar colecciones'],
            'catalogo.atributos.gestionar' => ['descripcion' => 'Gestionar atributos y sus valores'],
        ];
    }

    public static function rolesSugeridos(): array
    {
        return [];
    }
}
