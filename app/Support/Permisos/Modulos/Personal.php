<?php

namespace App\Support\Permisos\Modulos;

use App\Support\Permisos\ModuloPermisos;

/**
 * Permisos del módulo «Personal». Solo capacidades implementadas y verificadas en el backend.
 *
 * Datos personales (CURP, RFC, NSS, nacimiento, domicilio, contacto de emergencia), sueldos y expediente
 * son sensibles: nunca viajan en props ni en la bitácora sin su permiso.
 */
final class Personal implements ModuloPermisos
{
    public static function clave(): string
    {
        return 'personal';
    }

    public static function etiqueta(): string
    {
        return 'Personal';
    }

    public static function permisos(): array
    {
        return [
            'personal.empleados.consultar' => ['descripcion' => 'Consultar el directorio y la ficha de empleados (sin datos sensibles)'],
            'personal.empleados.crear' => ['descripcion' => 'Dar de alta empleados'],
            'personal.empleados.editar' => ['descripcion' => 'Editar datos laborales, horario y contratos de empleados'],
            'personal.empleados.dar_baja' => ['descripcion' => 'Dar de baja y reactivar empleados', 'sensible' => true],
            'personal.datos_sensibles.consultar' => ['descripcion' => 'Consultar y capturar datos personales sensibles (CURP, RFC, NSS, domicilio, contacto de emergencia)', 'sensible' => true],
            'personal.compensaciones.consultar' => ['descripcion' => 'Consultar sueldos y su historial', 'sensible' => true],
            'personal.compensaciones.gestionar' => ['descripcion' => 'Registrar cambios de sueldo', 'sensible' => true],
            'personal.documentos.consultar' => ['descripcion' => 'Consultar y descargar el expediente y los contratos firmados', 'sensible' => true],
            'personal.documentos.gestionar' => ['descripcion' => 'Subir y retirar documentos del expediente', 'sensible' => true],
            'personal.asistencia.consultar' => ['descripcion' => 'Consultar registros de asistencia'],
            'personal.asistencia.registrar' => ['descripcion' => 'Registrar y corregir entradas y salidas'],
            'personal.ausencias.consultar' => ['descripcion' => 'Consultar solicitudes de ausencia y el calendario'],
            'personal.ausencias.solicitar' => ['descripcion' => 'Registrar y cancelar solicitudes de vacaciones, permisos y ausencias'],
            'personal.ausencias.aprobar' => ['descripcion' => 'Aprobar o rechazar solicitudes de ausencia'],
            'personal.incidencias.gestionar' => ['descripcion' => 'Registrar y eliminar incidencias de empleados'],
            'personal.actividades.gestionar' => ['descripcion' => 'Asignar actividades y actualizar su estado'],
            'personal.catalogos.gestionar' => ['descripcion' => 'Administrar departamentos, puestos, horarios y tipos de incidencia'],
        ];
    }

    public static function rolesSugeridos(): array
    {
        return [
            'recursos_humanos' => array_keys(self::permisos()),
        ];
    }
}
