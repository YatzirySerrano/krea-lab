<?php

namespace App\Enums;

use App\Enums\Concerns\OpcionesEnum;

/**
 * Forma del descuento de una promoción.
 */
enum TipoDescuentoPromocion: string
{
    use OpcionesEnum;

    case Porcentaje = 'porcentaje';
    case MontoFijo = 'monto_fijo';

    public function etiqueta(): string
    {
        return match ($this) {
            self::Porcentaje => 'Porcentaje',
            self::MontoFijo => 'Monto fijo',
        };
    }
}
