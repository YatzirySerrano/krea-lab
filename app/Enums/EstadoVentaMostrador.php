<?php

namespace App\Enums;

use App\Enums\Concerns\OpcionesEnum;

/**
 * Estado de una venta de mostrador dentro de su sesión. La cancelación es por reversa (nota de crédito y reembolsos).
 */
enum EstadoVentaMostrador: string
{
    use OpcionesEnum;

    case Registrada = 'registrada';
    case Cancelada = 'cancelada';

    public function etiqueta(): string
    {
        return match ($this) {
            self::Registrada => 'Registrada',
            self::Cancelada => 'Cancelada',
        };
    }
}
