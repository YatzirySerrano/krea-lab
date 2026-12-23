<?php

namespace App\Enums;

use App\Enums\Concerns\OpcionesEnum;

/**
 * Estado de un uso de cupón o de una aplicación de promoción. `reservado` (pedido en línea en espera de pago) y
 * `aplicado` cuentan para los límites de usos; `revertido` los libera.
 */
enum EstadoUsoPromocion: string
{
    use OpcionesEnum;

    case Reservado = 'reservado';
    case Aplicado = 'aplicado';
    case Revertido = 'revertido';

    public function etiqueta(): string
    {
        return match ($this) {
            self::Reservado => 'Reservado (pago pendiente)',
            self::Aplicado => 'Aplicado',
            self::Revertido => 'Revertido',
        };
    }

    /**
     * Estados que consumen un uso del límite.
     *
     * @return list<string>
     */
    public static function cuentanParaLimite(): array
    {
        return [self::Reservado->value, self::Aplicado->value];
    }
}
