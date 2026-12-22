<?php

namespace App\Enums;

use App\Enums\Concerns\OpcionesEnum;

/**
 * Método con el que se movió el dinero.
 */
enum MetodoPago: string
{
    use OpcionesEnum;

    case Efectivo = 'efectivo';
    case Transferencia = 'transferencia';
    case Tarjeta = 'tarjeta';
    case Tienda = 'tienda';
    case Spei = 'spei';
    case Otro = 'otro';

    public function etiqueta(): string
    {
        return match ($this) {
            self::Efectivo => 'Efectivo',
            self::Transferencia => 'Transferencia',
            self::Tarjeta => 'Tarjeta',
            self::Tienda => 'Pago en tienda',
            self::Spei => 'SPEI',
            self::Otro => 'Otro',
        };
    }
}
