<?php

namespace App\Enums;

use App\Enums\Concerns\OpcionesEnum;

/**
 * Tipo de cuenta de dinero.
 */
enum TipoCuentaFinanciera: string
{
    use OpcionesEnum;

    case Caja = 'caja';
    case Banco = 'banco';
    case Pasarela = 'pasarela';
    case TarjetaCredito = 'tarjeta_credito';

    public function etiqueta(): string
    {
        return match ($this) {
            self::Caja => 'Caja',
            self::Banco => 'Banco',
            self::Pasarela => 'Pasarela de pago',
            self::TarjetaCredito => 'Tarjeta de crédito',
        };
    }
}
