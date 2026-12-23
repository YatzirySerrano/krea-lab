<?php

namespace App\Enums;

use App\Enums\Concerns\OpcionesEnum;

/**
 * Resolución favorable de una reclamación de garantía. El rechazo es un estado con motivo, no una resolución.
 */
enum ResolucionGarantia: string
{
    use OpcionesEnum;

    case Reparacion = 'reparacion';
    case Reposicion = 'reposicion';
    case NotaCredito = 'nota_credito';

    public function etiqueta(): string
    {
        return match ($this) {
            self::Reparacion => 'Reparación',
            self::Reposicion => 'Reposición del producto',
            self::NotaCredito => 'Nota de crédito',
        };
    }
}
