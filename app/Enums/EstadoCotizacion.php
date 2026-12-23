<?php

namespace App\Enums;

use App\Enums\Concerns\MaquinaEstados;
use App\Enums\Concerns\OpcionesEnum;

/**
 * Ciclo de una versión de cotización. Solo el borrador se edita; una enviada no cambia: se crea una nueva versión
 * y la anterior queda reemplazada al enviar la nueva. La vigencia vencida se calcula con `vigente_hasta`.
 */
enum EstadoCotizacion: string
{
    use MaquinaEstados, OpcionesEnum;

    case Borrador = 'borrador';
    case Enviada = 'enviada';
    case Aceptada = 'aceptada';
    case Rechazada = 'rechazada';
    case Reemplazada = 'reemplazada';
    case Convertida = 'convertida';
    case Cancelada = 'cancelada';

    public function etiqueta(): string
    {
        return match ($this) {
            self::Borrador => 'Borrador',
            self::Enviada => 'Enviada',
            self::Aceptada => 'Aceptada',
            self::Rechazada => 'Rechazada',
            self::Reemplazada => 'Reemplazada por otra versión',
            self::Convertida => 'Convertida en pedido',
            self::Cancelada => 'Cancelada',
        };
    }

    /**
     * @return list<self>
     */
    public function transicionesPermitidas(): array
    {
        return match ($this) {
            self::Borrador => [self::Enviada, self::Cancelada],
            self::Enviada => [self::Aceptada, self::Rechazada, self::Reemplazada, self::Cancelada],
            self::Aceptada => [self::Convertida, self::Cancelada],
            self::Rechazada, self::Reemplazada, self::Convertida, self::Cancelada => [],
        };
    }
}
