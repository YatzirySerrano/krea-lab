<?php

namespace App\Enums;

use App\Enums\Concerns\OpcionesEnum;

/**
 * Motivo de una nota de crédito interna (FINANCIAL_RULES §5.2).
 */
enum MotivoNotaCredito: string
{
    use OpcionesEnum;

    case Devolucion = 'devolucion';
    case Bonificacion = 'bonificacion';
    case Otro = 'otro';

    public function etiqueta(): string
    {
        return match ($this) {
            self::Devolucion => 'Devolución',
            self::Bonificacion => 'Bonificación',
            self::Otro => 'Otro',
        };
    }
}
