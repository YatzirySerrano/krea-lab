<?php

namespace App\Enums;

use App\Enums\Concerns\OpcionesEnum;

/**
 * Pasarela de un intento de pago (docs/OPENPAY.md §9.2).
 */
enum PasarelaPago: string
{
    use OpcionesEnum;

    case Openpay = 'openpay';
    case Simulador = 'simulador';

    public function etiqueta(): string
    {
        return match ($this) {
            self::Openpay => 'Openpay',
            self::Simulador => 'Simulador local',
        };
    }
}
