<?php

namespace App\Enums;

use App\Enums\Concerns\MaquinaEstados;
use App\Enums\Concerns\OpcionesEnum;

/**
 * Estado de un periodo financiero (FINANCIAL_RULES §10).
 */
enum EstadoPeriodoFinanciero: string
{
    use MaquinaEstados, OpcionesEnum;

    case Abierto = 'abierto';
    case Cerrado = 'cerrado';
    case Reabierto = 'reabierto';

    public function etiqueta(): string
    {
        return match ($this) {
            self::Abierto => 'Abierto',
            self::Cerrado => 'Cerrado',
            self::Reabierto => 'Reabierto',
        };
    }

    /**
     * @return list<self>
     */
    public function transicionesPermitidas(): array
    {
        return match ($this) {
            self::Abierto => [self::Cerrado],
            self::Cerrado => [self::Reabierto],
            self::Reabierto => [self::Cerrado],
        };
    }
}
