<?php

namespace App\Support\Permisos\Modulos;

use App\Support\Permisos\ModuloPermisos;

/**
 * Permisos del módulo «Tienda en línea». Solo capacidades implementadas y verificadas en el backend.
 */
final class TiendaEnLinea implements ModuloPermisos
{
    public static function clave(): string
    {
        return 'tienda';
    }

    public static function etiqueta(): string
    {
        return 'Tienda en línea';
    }

    public static function permisos(): array
    {
        return [
            'tienda.pasarela.consultar' => ['descripcion' => 'Consultar la configuración de la pasarela de pagos (sin ver llaves ni contraseñas)'],
            'tienda.pasarela.configurar' => ['descripcion' => 'Editar credenciales, métodos de pago y reservas de la pasarela', 'sensible' => true],
            'tienda.envios.consultar' => ['descripcion' => 'Consultar envíos de pedidos de la tienda'],
            'tienda.envios.gestionar' => ['descripcion' => 'Actualizar estado, paquetería y guía de envíos'],
            'tienda.metodos_envio.gestionar' => ['descripcion' => 'Administrar métodos, zonas y tarifas de envío'],
            'tienda.carritos.consultar' => ['descripcion' => 'Consultar carritos y reservas de inventario activas'],
            'tienda.eventos_pasarela.consultar' => ['descripcion' => 'Consultar intentos de pago y eventos recibidos de la pasarela'],
            'tienda.eventos_pasarela.reintentar' => ['descripcion' => 'Reprocesar manualmente un evento de la pasarela', 'sensible' => true],
        ];
    }

    public static function rolesSugeridos(): array
    {
        return [
            'ventas' => ['tienda.envios.consultar', 'tienda.envios.gestionar', 'tienda.carritos.consultar'],
            'finanzas' => ['tienda.pasarela.consultar', 'tienda.eventos_pasarela.consultar'],
            'atencion_cliente' => ['tienda.envios.consultar', 'tienda.carritos.consultar', 'tienda.eventos_pasarela.consultar'],
        ];
    }
}
