<?php

namespace App\Enums;

use App\Enums\Concerns\OpcionesEnum;

/**
 * Naturaleza de un documento de saldo (FINANCIAL_RULES §13).
 */
enum NaturalezaDocumento: string
{
    use OpcionesEnum;

    case PorCobrar = 'por_cobrar';
    case PorPagar = 'por_pagar';
    case Prestamo = 'prestamo';

    public function etiqueta(): string
    {
        return match ($this) {
            self::PorCobrar => 'Por cobrar',
            self::PorPagar => 'Por pagar',
            self::Prestamo => 'Préstamo',
        };
    }
}
