<?php

namespace App\Support\Permisos\Modulos;

use App\Support\Permisos\ModuloPermisos;

/**
 * Permisos del módulo «Seguridad y administración». Solo capacidades implementadas y verificadas en el backend.
 */
final class Seguridad implements ModuloPermisos
{
    public static function clave(): string
    {
        return 'seguridad';
    }

    public static function etiqueta(): string
    {
        return 'Seguridad y administración';
    }

    public static function permisos(): array
    {
        return [
            'seguridad.usuarios.consultar' => ['descripcion' => 'Consultar usuarios'],
            'seguridad.usuarios.crear' => ['descripcion' => 'Crear usuarios administrativos'],
            'seguridad.usuarios.editar' => ['descripcion' => 'Editar datos de usuarios'],
            'seguridad.usuarios.activar' => ['descripcion' => 'Activar o desactivar usuarios', 'sensible' => true],
            'seguridad.usuarios.asignar_roles' => ['descripcion' => 'Asignar y revocar roles de usuarios', 'sensible' => true],
            'seguridad.usuarios.cerrar_sesiones' => ['descripcion' => 'Cerrar las sesiones activas de un usuario', 'sensible' => true],
            'seguridad.roles.consultar' => ['descripcion' => 'Consultar roles y sus permisos'],
            'seguridad.roles.crear' => ['descripcion' => 'Crear y duplicar roles', 'sensible' => true],
            'seguridad.roles.editar' => ['descripcion' => 'Editar roles y asignar permisos', 'sensible' => true],
            'seguridad.roles.eliminar' => ['descripcion' => 'Eliminar roles sin usuarios', 'sensible' => true],
            'seguridad.auditoria.consultar' => ['descripcion' => 'Consultar la bitácora de auditoría', 'sensible' => true],
            'seguridad.auditoria.configurar_retencion' => ['descripcion' => 'Configurar la política de retención de auditoría', 'sensible' => true],
        ];
    }

    public static function rolesSugeridos(): array
    {
        return [
            'auditor' => ['seguridad.usuarios.consultar', 'seguridad.roles.consultar', 'seguridad.auditoria.consultar'],
        ];
    }
}
