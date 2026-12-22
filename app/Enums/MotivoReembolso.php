<?php

namespace App\Enums;

use App\Enums\Concerns\OpcionesEnum;

/**
 * Motivo de un reembolso (FINANCIAL_RULES §13).
 */
enum MotivoReembolso: string
{
    use OpcionesEnum;

    case Devolucion = 'devolucion';
    case Cancelacion = 'cancelacion';
    case Bonificacion = 'bonificacion';
    case Contracargo = 'contracargo';
    case Otro = 'otro';

    public function etiqueta(): string
    {
        return match ($this) {
            self::Devolucion => 'Devolución',
            self::Cancelacion => 'Cancelación',
            self::Bonificacion => 'Bonificación',
            self::Contracargo => 'Contracargo',
            self::Otro => 'Otro',
        };
    }
}
