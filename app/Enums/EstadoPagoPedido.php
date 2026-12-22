<?php

namespace App\Enums;

use App\Enums\Concerns\MaquinaEstados;
use App\Enums\Concerns\OpcionesEnum;

/**
 * Dimensión de pago del pedido. Se deriva de los cobros netos del pedido frente a su total.
 */
enum EstadoPagoPedido: string
{
    use MaquinaEstados, OpcionesEnum;

    case Pendiente = 'pendiente';
    case Anticipo = 'anticipo';
    case Pagado = 'pagado';
    case SaldoAFavor = 'saldo_a_favor';
    case Reembolsado = 'reembolsado';

    public function etiqueta(): string
    {
        return match ($this) {
            self::Pendiente => 'Pendiente de pago',
            self::Anticipo => 'Anticipo / pago parcial',
            self::Pagado => 'Pagado',
            self::SaldoAFavor => 'Saldo a favor del cliente',
            self::Reembolsado => 'Reembolsado',
        };
    }

    /**
     * @return list<self>
     */
    public function transicionesPermitidas(): array
    {
        return match ($this) {
            self::Pendiente => [self::Anticipo, self::Pagado, self::SaldoAFavor],
            self::Anticipo => [self::Pendiente, self::Pagado, self::SaldoAFavor, self::Reembolsado],
            self::Pagado => [self::Pendiente, self::Anticipo, self::SaldoAFavor, self::Reembolsado],
            self::SaldoAFavor => [self::Reembolsado],
            self::Reembolsado => [],
        };
    }
}
