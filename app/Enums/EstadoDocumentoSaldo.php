<?php

namespace App\Enums;

use App\Enums\Concerns\MaquinaEstados;
use App\Enums\Concerns\OpcionesEnum;

/**
 * Estado de un documento de saldo. Pendiente/parcial/liquidado se derivan del saldo; cancelado es final.
 */
enum EstadoDocumentoSaldo: string
{
    use MaquinaEstados, OpcionesEnum;

    case Borrador = 'borrador';
    case Pendiente = 'pendiente';
    case Parcial = 'parcial';
    case Liquidado = 'liquidado';
    case Cancelado = 'cancelado';

    public function etiqueta(): string
    {
        return match ($this) {
            self::Borrador => 'Borrador',
            self::Pendiente => 'Pendiente',
            self::Parcial => 'Parcial',
            self::Liquidado => 'Liquidado',
            self::Cancelado => 'Cancelado',
        };
    }

    /**
     * @return list<self>
     */
    public function transicionesPermitidas(): array
    {
        return match ($this) {
            self::Borrador => [self::Pendiente, self::Cancelado],
            self::Pendiente => [self::Parcial, self::Liquidado, self::Cancelado],
            self::Parcial => [self::Pendiente, self::Liquidado],
            self::Liquidado => [self::Parcial, self::Pendiente],
            self::Cancelado => [],
        };
    }
}
