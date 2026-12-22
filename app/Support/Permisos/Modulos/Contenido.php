<?php

namespace App\Support\Permisos\Modulos;

use App\Support\Permisos\ModuloPermisos;

/**
 * Permisos del módulo «Tienda en línea y contenido». Solo capacidades implementadas y verificadas en el backend.
 */
final class Contenido implements ModuloPermisos
{
    public static function clave(): string
    {
        return 'contenido';
    }

    public static function etiqueta(): string
    {
        return 'Tienda en línea y contenido';
    }

    public static function permisos(): array
    {
        return [
            'contenido.paginas.consultar' => ['descripcion' => 'Consultar páginas del sitio y su vista previa'],
            'contenido.paginas.editar' => ['descripcion' => 'Crear y editar páginas y sus secciones (borrador)'],
            'contenido.paginas.publicar' => ['descripcion' => 'Publicar y despublicar páginas del sitio'],
            'contenido.legales.aprobar' => ['descripcion' => 'Aprobar la versión publicada de páginas legales', 'sensible' => true],
            'contenido.medios.gestionar' => ['descripcion' => 'Subir, editar y eliminar archivos de la biblioteca de medios'],
            'contenido.lineas.gestionar' => ['descripcion' => 'Gestionar líneas de negocio y escenas del proceso'],
            'contenido.preguntas.gestionar' => ['descripcion' => 'Gestionar preguntas frecuentes'],
            'contenido.banners.gestionar' => ['descripcion' => 'Gestionar anuncios de la tienda'],
            'contenido.seo.gestionar' => ['descripcion' => 'Editar SEO de páginas y la configuración SEO global'],
        ];
    }

    public static function rolesSugeridos(): array
    {
        return [
            'atencion_cliente' => ['contenido.paginas.consultar', 'contenido.preguntas.gestionar'],
        ];
    }
}
