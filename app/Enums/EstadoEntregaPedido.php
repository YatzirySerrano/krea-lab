<?php

namespace App\Enums;

use App\Enums\Concerns\MaquinaEstados;
use App\Enums\Concerns\OpcionesEnum;

/**
 * Dimensión de entrega del pedido. La entrega reconoce la venta (FINANCIAL_RULES §3).
 */
enum EstadoEntregaPedido: string
{
    use MaquinaEstados, OpcionesEnum;

    case Pendiente = 'pendiente';
    case Parcial = 'parcial';
    case Entregado = 'entregado';
    case Cancelada = 'cancelada';

    public function etiqueta(): string
    {
        return match ($this) {
            self::Pendiente => 'Por entregar',
            self::Parcial => 'Entrega parcial',
            self::Entregado => 'Entregado',
            self::Cancelada => 'Entrega cancelada',
        };
    }

    /**
     * @return list<self>
     */
    public function transicionesPermitidas(): array
    {
        return match ($this) {
            self::Pendiente => [self::Parcial, self::Entregado, self::Cancelada],
            self::Parcial => [self::Entregado],
            self::Entregado => [],
            self::Cancelada => [],
        };
    }
}
