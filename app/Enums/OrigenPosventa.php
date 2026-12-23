<?php

namespace App\Enums;

use App\Enums\Concerns\OpcionesEnum;

/**
 * Canal por el que se registró una solicitud de posventa.
 */
enum OrigenPosventa: string
{
    use OpcionesEnum;

    case Portal = 'portal';
    case Erp = 'erp';

    public function etiqueta(): string
    {
        return match ($this) {
            self::Portal => 'Portal del cliente',
            self::Erp => 'ERP',
        };
    }
}
