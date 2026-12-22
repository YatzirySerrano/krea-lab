<?php

namespace App\Enums;

use App\Enums\Concerns\MaquinaEstados;
use App\Enums\Concerns\OpcionesEnum;

/**
 * Estado general del pedido. Borrador → confirmado → completado; cancelado es final.
 */
enum EstadoPedido: string
{
    use MaquinaEstados, OpcionesEnum;

    case Borrador = 'borrador';
    case Confirmado = 'confirmado';
    case Completado = 'completado';
    case Cancelado = 'cancelado';

    public function etiqueta(): string
    {
        return match ($this) {
            self::Borrador => 'Borrador',
            self::Confirmado => 'Confirmado',
            self::Completado => 'Completado',
            self::Cancelado => 'Cancelado',
        };
    }

    /**
     * @return list<self>
     */
    public function transicionesPermitidas(): array
    {
        return match ($this) {
            self::Borrador => [self::Confirmado, self::Cancelado],
            self::Confirmado => [self::Completado, self::Cancelado],
            self::Completado => [],
            self::Cancelado => [],
        };
    }
}
