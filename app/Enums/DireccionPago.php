<?php

namespace App\Enums;

use App\Enums\Concerns\OpcionesEnum;

/**
 * Sentido del dinero de un pago.
 */
enum DireccionPago: string
{
    use OpcionesEnum;

    case Entrada = 'entrada';
    case Salida = 'salida';

    public function etiqueta(): string
    {
        return match ($this) {
            self::Entrada => 'Entrada',
            self::Salida => 'Salida',
        };
    }

    public function opuesta(): self
    {
        return $this === self::Entrada ? self::Salida : self::Entrada;
    }
}
