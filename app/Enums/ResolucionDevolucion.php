<?php

namespace App\Enums;

use App\Enums\Concerns\OpcionesEnum;

/**
 * Resolución de una devolución recibida (FINANCIAL_RULES §5.2 y §5.3).
 *
 * - `nota_credito`: nota de crédito interna; su documento negativo queda como saldo a favor del cliente.
 * - `reembolso`: nota de crédito y reembolso al cobro original por el mismo importe.
 * - `reposicion`: se entrega una pieza de reemplazo; no hay nota de crédito.
 */
enum ResolucionDevolucion: string
{
    use OpcionesEnum;

    case NotaCredito = 'nota_credito';
    case Reembolso = 'reembolso';
    case Reposicion = 'reposicion';

    public function etiqueta(): string
    {
        return match ($this) {
            self::NotaCredito => 'Nota de crédito (saldo a favor)',
            self::Reembolso => 'Reembolso al método de pago original',
            self::Reposicion => 'Reposición del producto',
        };
    }
}
