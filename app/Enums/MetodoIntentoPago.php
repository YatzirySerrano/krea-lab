<?php

namespace App\Enums;

use App\Enums\Concerns\OpcionesEnum;

/**
 * Método de un intento de pago en pasarela.
 */
enum MetodoIntentoPago: string
{
    use OpcionesEnum;

    case Tarjeta = 'tarjeta';
    case Tienda = 'tienda';
    case Spei = 'spei';

    public function etiqueta(): string
    {
        return match ($this) {
            self::Tarjeta => 'Tarjeta',
            self::Tienda => 'Pago en tienda',
            self::Spei => 'SPEI',
        };
    }
}
