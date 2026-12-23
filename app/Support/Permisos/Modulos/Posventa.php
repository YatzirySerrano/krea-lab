<?php

namespace App\Support\Permisos\Modulos;

use App\Support\Permisos\ModuloPermisos;

/**
 * Permisos del módulo «Posventa». Solo capacidades implementadas y verificadas en el backend.
 *
 * Resolver una devolución con nota de crédito exige además `comercial.notas_credito.crear`, y con reembolso
 * `finanzas.reembolsos.autorizar`: el permiso de posventa no sustituye a los financieros.
 */
final class Posventa implements ModuloPermisos
{
    public static function clave(): string
    {
        return 'posventa';
    }

    public static function etiqueta(): string
    {
        return 'Posventa';
    }

    public static function permisos(): array
    {
        return [
            'posventa.devoluciones.consultar' => ['descripcion' => 'Consultar devoluciones, su línea de tiempo y evidencia'],
            'posventa.devoluciones.crear' => ['descripcion' => 'Capturar devoluciones en el ERP y adjuntar evidencia'],
            'posventa.devoluciones.autorizar' => ['descripcion' => 'Aprobar o rechazar solicitudes de devolución'],
            'posventa.devoluciones.recibir' => ['descripcion' => 'Registrar la recepción e inspección de lo devuelto'],
            'posventa.devoluciones.resolver' => ['descripcion' => 'Resolver devoluciones (nota de crédito, reembolso o reposición con movimiento de inventario)', 'sensible' => true],
            'posventa.devoluciones.cancelar' => ['descripcion' => 'Cancelar devoluciones antes de recibir la mercancía'],
            'posventa.garantias.consultar' => ['descripcion' => 'Consultar garantías y reclamaciones'],
            'posventa.garantias.crear' => ['descripcion' => 'Capturar reclamaciones de garantía en el ERP y adjuntar evidencia'],
            'posventa.garantias.diagnosticar' => ['descripcion' => 'Registrar el diagnóstico de una reclamación y rechazarla con motivo'],
            'posventa.garantias.resolver' => ['descripcion' => 'Resolver reclamaciones (reparación, reposición con salida de inventario o nota de crédito)', 'sensible' => true],
            'posventa.politicas.configurar' => ['descripcion' => 'Configurar ventanas de devolución, regla de personalizados, vigencias de garantía y de cotización', 'sensible' => true],
        ];
    }

    public static function rolesSugeridos(): array
    {
        return [
            'atencion_cliente' => [
                'posventa.devoluciones.consultar', 'posventa.devoluciones.crear', 'posventa.devoluciones.autorizar',
                'posventa.devoluciones.recibir', 'posventa.devoluciones.cancelar',
                'posventa.garantias.consultar', 'posventa.garantias.crear', 'posventa.garantias.diagnosticar',
            ],
            'ventas' => [
                'posventa.devoluciones.consultar', 'posventa.devoluciones.crear',
                'posventa.garantias.consultar', 'posventa.garantias.crear',
            ],
        ];
    }
}
