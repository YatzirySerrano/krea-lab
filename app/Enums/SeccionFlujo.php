<?php

namespace App\Enums;

use App\Enums\Concerns\OpcionesEnum;

/**
 * Sección del flujo de efectivo.
 */
enum SeccionFlujo: string
{
    use OpcionesEnum;

    case Operacion = 'operacion';
    case Inversion = 'inversion';
    case Financiamiento = 'financiamiento';
    case Ninguna = 'ninguna';

    public function etiqueta(): string
    {
        return match ($this) {
            self::Operacion => 'Operación',
            self::Inversion => 'Inversión',
            self::Financiamiento => 'Financiamiento',
            self::Ninguna => 'Ninguna',
        };
    }
}
