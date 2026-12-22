<?php

namespace App\Enums;

use App\Enums\Concerns\OpcionesEnum;

/**
 * Estado de un pago. Un pago registrado solo se cancela con reversa.
 */
enum EstadoPago: string
{
    use OpcionesEnum;

    case Registrado = 'registrado';
    case Cancelado = 'cancelado';

    public function etiqueta(): string
    {
        return match ($this) {
            self::Registrado => 'Registrado',
            self::Cancelado => 'Cancelado',
        };
    }
}
