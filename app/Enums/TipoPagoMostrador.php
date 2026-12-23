<?php

namespace App\Enums;

use App\Enums\Concerns\OpcionesEnum;

/**
 * Sentido de un pago registrado en una sesión de caja.
 */
enum TipoPagoMostrador: string
{
    use OpcionesEnum;

    case Cobro = 'cobro';
    case Reembolso = 'reembolso';

    public function etiqueta(): string
    {
        return match ($this) {
            self::Cobro => 'Cobro',
            self::Reembolso => 'Reembolso',
        };
    }
}
