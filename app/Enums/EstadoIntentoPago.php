<?php

namespace App\Enums;

use App\Enums\Concerns\OpcionesEnum;

/**
 * Estado de un intento de pago en pasarela. Solo `completado` confirmado por el API registra un cobro.
 */
enum EstadoIntentoPago: string
{
    use OpcionesEnum;

    case Pendiente = 'pendiente';
    case RequiereAutenticacion = 'requiere_autenticacion';
    case Completado = 'completado';
    case Fallido = 'fallido';
    case Cancelado = 'cancelado';
    case Expirado = 'expirado';

    public function etiqueta(): string
    {
        return match ($this) {
            self::Pendiente => 'Pendiente',
            self::RequiereAutenticacion => 'Requiere autenticación',
            self::Completado => 'Completado',
            self::Fallido => 'Fallido',
            self::Cancelado => 'Cancelado',
            self::Expirado => 'Expirado',
        };
    }
}
