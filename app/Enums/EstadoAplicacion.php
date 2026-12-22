<?php

namespace App\Enums;

use App\Enums\Concerns\OpcionesEnum;

/**
 * Estado de una aplicación de pago.
 */
enum EstadoAplicacion: string
{
    use OpcionesEnum;

    case Activa = 'activa';
    case Cancelada = 'cancelada';

    public function etiqueta(): string
    {
        return match ($this) {
            self::Activa => 'Activa',
            self::Cancelada => 'Cancelada',
        };
    }
}
