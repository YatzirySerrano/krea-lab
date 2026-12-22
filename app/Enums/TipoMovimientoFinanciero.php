<?php

namespace App\Enums;

use App\Enums\Concerns\OpcionesEnum;

/**
 * Sentido de un movimiento del libro de una cuenta.
 */
enum TipoMovimientoFinanciero: string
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

    public function opuesto(): self
    {
        return $this === self::Entrada ? self::Salida : self::Entrada;
    }
}
