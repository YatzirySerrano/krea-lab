<?php

namespace App\Support\Permisos;

/**
 * Contrato de cada archivo de permisos por módulo (`app/Support/Permisos/Modulos`).
 *
 * Cada módulo es dueño de su archivo: así varios equipos agregan permisos sin editar el mismo archivo.
 */
interface ModuloPermisos
{
    /** Clave del módulo: primer segmento del nombre del permiso. */
    public static function clave(): string;

    /** Etiqueta visible del módulo en la pantalla de roles. */
    public static function etiqueta(): string;

    /**
     * Permisos del módulo. La clave `modulo` se fija automáticamente con `clave()`.
     *
     * @return array<string, array{descripcion: string, sensible?: bool, modulo?: string}>
     */
    public static function permisos(): array;

    /**
     * Permisos del módulo que reciben los roles iniciales no protegidos al crearse.
     *
     * @return array<string, list<string>>
     */
    public static function rolesSugeridos(): array;
}
