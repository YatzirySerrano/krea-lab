<?php

namespace App\Support\Permisos\Modulos;

use App\Support\Permisos\ModuloPermisos;

/**
 * Permisos del módulo «Comercial». Solo capacidades implementadas y verificadas en el backend.
 */
final class Comercial implements ModuloPermisos
{
    public static function clave(): string
    {
        return 'comercial';
    }

    public static function etiqueta(): string
    {
        return 'Comercial';
    }

    public static function permisos(): array
    {
        return [
            'comercial.clientes.consultar' => ['descripcion' => 'Consultar clientes, su saldo y sus pedidos'],
            'comercial.clientes.crear' => ['descripcion' => 'Registrar clientes'],
            'comercial.clientes.editar' => ['descripcion' => 'Editar datos y direcciones de clientes'],
            'comercial.pedidos.consultar' => ['descripcion' => 'Consultar pedidos'],
            'comercial.pedidos.crear' => ['descripcion' => 'Crear pedidos administrativos'],
            'comercial.pedidos.editar' => ['descripcion' => 'Editar pedidos en borrador y el estado de fabricación'],
            'comercial.pedidos.confirmar' => ['descripcion' => 'Confirmar pedidos'],
            'comercial.pedidos.cancelar' => ['descripcion' => 'Cancelar pedidos y cobrar cargos por cancelación', 'sensible' => true],
            'comercial.pedidos.entregar' => ['descripcion' => 'Registrar entregas (reconoce la venta y descarga inventario)'],
            'comercial.pedidos.autorizar_descuentos' => ['descripcion' => 'Otorgar descuentos por línea o globales', 'sensible' => true],
            'comercial.ventas.consultar' => ['descripcion' => 'Consultar ventas reconocidas y notas de venta'],
            'comercial.notas_credito.consultar' => ['descripcion' => 'Consultar notas de crédito'],
            'comercial.notas_credito.crear' => ['descripcion' => 'Emitir notas de crédito internas (devoluciones y bonificaciones)', 'sensible' => true],
            'comercial.costos.consultar' => ['descripcion' => 'Ver costos de pedidos y ventas', 'sensible' => true],
            'comercial.margenes.consultar' => ['descripcion' => 'Ver utilidad bruta y márgenes de pedidos y ventas', 'sensible' => true],
            // Cotizaciones a clientes (agente de posventa y cotizaciones).
            'comercial.cotizaciones.consultar' => ['descripcion' => 'Consultar cotizaciones a clientes y sus versiones'],
            'comercial.cotizaciones.crear' => ['descripcion' => 'Crear y editar borradores, nuevas versiones y cancelar cotizaciones'],
            'comercial.cotizaciones.enviar' => ['descripcion' => 'Enviar cotizaciones al cliente con enlace de consulta pública'],
            'comercial.cotizaciones.autorizar_descuentos' => ['descripcion' => 'Otorgar descuentos por línea o globales en cotizaciones', 'sensible' => true],
            'comercial.cotizaciones.convertir' => ['descripcion' => 'Convertir una cotización aceptada en pedido confirmado'],
        ];
    }

    public static function rolesSugeridos(): array
    {
        return [
            'ventas' => [
                'comercial.clientes.consultar', 'comercial.clientes.crear', 'comercial.clientes.editar',
                'comercial.pedidos.consultar', 'comercial.pedidos.crear', 'comercial.pedidos.editar',
                'comercial.pedidos.confirmar', 'comercial.pedidos.entregar', 'comercial.ventas.consultar',
                'comercial.notas_credito.consultar',
                'comercial.cotizaciones.consultar', 'comercial.cotizaciones.crear', 'comercial.cotizaciones.enviar',
                'comercial.cotizaciones.convertir',
            ],
            'finanzas' => [
                'comercial.clientes.consultar', 'comercial.pedidos.consultar', 'comercial.ventas.consultar',
                'comercial.notas_credito.consultar', 'comercial.costos.consultar', 'comercial.margenes.consultar',
            ],
            'atencion_cliente' => [
                'comercial.clientes.consultar', 'comercial.clientes.editar', 'comercial.pedidos.consultar',
                'comercial.ventas.consultar', 'comercial.notas_credito.consultar',
                'comercial.cotizaciones.consultar', 'comercial.cotizaciones.crear', 'comercial.cotizaciones.enviar',
            ],
        ];
    }
}
