<?php

namespace App\Enums;

use App\Enums\Concerns\OpcionesEnum;

/**
 * Estado de una sesión de caja. `cerrada` es definitivo: una sesión no se reabre.
 */
enum EstadoSesionCaja: string
{
    use OpcionesEnum;

    case Abierta = 'abierta';
    case Cerrada = 'cerrada';

    public function etiqueta(): string
    {
        return match ($this) {
            self::Abierta => 'Abierta',
            self::Cerrada => 'Cerrada',
        };
    }
}
