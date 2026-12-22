<?php

namespace App\Enums;

use App\Enums\Concerns\OpcionesEnum;

/**
 * Canal por el que se origina un pedido o una venta.
 */
enum CanalPedido: string
{
    use OpcionesEnum;

    case TiendaEnLinea = 'tienda_en_linea';
    case PuntoVenta = 'punto_venta';
    case Administrativo = 'administrativo';
    case Cotizacion = 'cotizacion';

    public function etiqueta(): string
    {
        return match ($this) {
            self::TiendaEnLinea => 'Tienda en línea',
            self::PuntoVenta => 'Punto de venta',
            self::Administrativo => 'Administrativo',
            self::Cotizacion => 'Cotización',
        };
    }
}
