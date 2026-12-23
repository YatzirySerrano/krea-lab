<?php

namespace App\Enums;

use App\Enums\Concerns\OpcionesEnum;

/**
 * Estado de un uso de cupón o de una aplicación de promoción. `revertido` libera el límite de usos.
 */
enum EstadoUsoPromocion: string
{
    use OpcionesEnum;

    case Aplicado = 'aplicado';
    case Revertido = 'revertido';

    public function etiqueta(): string
    {
        return match ($this) {
            self::Aplicado => 'Aplicado',
            self::Revertido => 'Revertido',
        };
    }
}
