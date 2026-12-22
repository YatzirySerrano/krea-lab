<?php

namespace App\Support\Permisos\Modulos;

use App\Support\Permisos\ModuloPermisos;

/**
 * Permisos del módulo «Finanzas». Solo capacidades implementadas y verificadas en el backend.
 */
final class Finanzas implements ModuloPermisos
{
    public static function clave(): string
    {
        return 'finanzas';
    }

    public static function etiqueta(): string
    {
        return 'Finanzas';
    }

    public static function permisos(): array
    {
        return [
            'finanzas.pagos.consultar' => ['descripcion' => 'Consultar pagos y cobros'],
            'finanzas.pagos.registrar' => ['descripcion' => 'Registrar cobros, anticipos y pagos'],
            'finanzas.pagos.cancelar' => ['descripcion' => 'Cancelar pagos con asiento de reversa', 'sensible' => true],
            'finanzas.reembolsos.autorizar' => ['descripcion' => 'Autorizar y registrar reembolsos a clientes', 'sensible' => true],
            'finanzas.periodos.cerrar' => ['descripcion' => 'Cerrar periodos financieros'],
            'finanzas.periodos.reabrir' => ['descripcion' => 'Reabrir periodos financieros cerrados', 'sensible' => true],
            'finanzas.reportes.consultar' => ['descripcion' => 'Consultar CxC, CxP, flujo de efectivo, estado de resultados y periodos', 'sensible' => true],
            'finanzas.cuentas.consultar' => ['descripcion' => 'Consultar cuentas financieras, saldos y libro'],
            'finanzas.cuentas.administrar' => ['descripcion' => 'Crear y editar cuentas y categorías financieras', 'sensible' => true],
            'finanzas.gastos.registrar' => ['descripcion' => 'Registrar gastos, compras y cuentas por pagar y pagarlas'],
            'finanzas.gastos.cancelar' => ['descripcion' => 'Cancelar documentos por pagar con asiento de reversa', 'sensible' => true],
            'finanzas.transferencias.registrar' => ['descripcion' => 'Registrar transferencias entre cuentas propias'],
            'finanzas.transferencias.cancelar' => ['descripcion' => 'Cancelar transferencias internas con reversa', 'sensible' => true],
            'finanzas.financiamiento.registrar' => ['descripcion' => 'Registrar préstamos, abonos, aportaciones y retiros de capital', 'sensible' => true],
            'finanzas.presupuestos.gestionar' => ['descripcion' => 'Capturar presupuestos por periodo y categoría'],
        ];
    }

    public static function rolesSugeridos(): array
    {
        return [
            'ventas' => ['finanzas.pagos.consultar', 'finanzas.pagos.registrar'],
            'finanzas' => [
                'finanzas.pagos.consultar', 'finanzas.pagos.registrar', 'finanzas.pagos.cancelar',
                'finanzas.reembolsos.autorizar', 'finanzas.periodos.cerrar', 'finanzas.reportes.consultar',
                'finanzas.cuentas.consultar', 'finanzas.gastos.registrar', 'finanzas.gastos.cancelar',
                'finanzas.transferencias.registrar', 'finanzas.transferencias.cancelar',
                'finanzas.financiamiento.registrar', 'finanzas.presupuestos.gestionar',
            ],
            'atencion_cliente' => ['finanzas.pagos.consultar'],
        ];
    }
}
