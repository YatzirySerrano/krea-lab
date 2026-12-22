<?php

namespace App\Enums;

use App\Enums\Concerns\OpcionesEnum;

/**
 * Acción registrada en el historial de un periodo financiero.
 */
enum AccionPeriodo: string
{
    use OpcionesEnum;

    case Cerrar = 'cerrar';
    case Reabrir = 'reabrir';

    public function etiqueta(): string
    {
        return match ($this) {
            self::Cerrar => 'Cierre',
            self::Reabrir => 'Reapertura',
        };
    }
}
