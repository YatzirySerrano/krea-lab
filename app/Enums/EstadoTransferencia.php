<?php

namespace App\Enums;

use App\Enums\Concerns\OpcionesEnum;

/**
 * Estado de una transferencia interna.
 */
enum EstadoTransferencia: string
{
    use OpcionesEnum;

    case Procesada = 'procesada';
    case Cancelada = 'cancelada';

    public function etiqueta(): string
    {
        return match ($this) {
            self::Procesada => 'Procesada',
            self::Cancelada => 'Cancelada',
        };
    }
}
