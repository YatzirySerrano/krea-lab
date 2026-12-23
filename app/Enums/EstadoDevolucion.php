<?php

namespace App\Enums;

use App\Enums\Concerns\MaquinaEstados;
use App\Enums\Concerns\OpcionesEnum;

/**
 * Ciclo de una devolución: solicitada → aprobada | rechazada; aprobada → recibida → resuelta. Antes de recibir la
 * mercancía se puede cancelar. Rechazada, resuelta y cancelada son finales: una devolución nunca se borra.
 */
enum EstadoDevolucion: string
{
    use MaquinaEstados, OpcionesEnum;

    case Solicitada = 'solicitada';
    case Aprobada = 'aprobada';
    case Rechazada = 'rechazada';
    case Recibida = 'recibida';
    case Resuelta = 'resuelta';
    case Cancelada = 'cancelada';

    public function etiqueta(): string
    {
        return match ($this) {
            self::Solicitada => 'Solicitada',
            self::Aprobada => 'Aprobada',
            self::Rechazada => 'Rechazada',
            self::Recibida => 'Recibida',
            self::Resuelta => 'Resuelta',
            self::Cancelada => 'Cancelada',
        };
    }

    /**
     * @return list<self>
     */
    public function transicionesPermitidas(): array
    {
        return match ($this) {
            self::Solicitada => [self::Aprobada, self::Rechazada, self::Cancelada],
            self::Aprobada => [self::Recibida, self::Cancelada],
            self::Recibida => [self::Resuelta],
            self::Rechazada, self::Resuelta, self::Cancelada => [],
        };
    }

    /**
     * Estados que aún comprometen cantidad de la línea de venta (no se puede devolver dos veces lo mismo).
     *
     * @return list<self>
     */
    public static function activos(): array
    {
        return [self::Solicitada, self::Aprobada, self::Recibida];
    }
}
