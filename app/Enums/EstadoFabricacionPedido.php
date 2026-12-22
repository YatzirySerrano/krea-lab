<?php

namespace App\Enums;

use App\Enums\Concerns\MaquinaEstados;
use App\Enums\Concerns\OpcionesEnum;

/**
 * Dimensión de fabricación del pedido (productos bajo pedido o personalizables).
 */
enum EstadoFabricacionPedido: string
{
    use MaquinaEstados, OpcionesEnum;

    case NoRequiere = 'no_requiere';
    case Pendiente = 'pendiente';
    case EnProceso = 'en_proceso';
    case Terminada = 'terminada';
    case Cancelada = 'cancelada';

    public function etiqueta(): string
    {
        return match ($this) {
            self::NoRequiere => 'No requiere fabricación',
            self::Pendiente => 'Por fabricar',
            self::EnProceso => 'En fabricación',
            self::Terminada => 'Fabricación terminada',
            self::Cancelada => 'Fabricación cancelada',
        };
    }

    /**
     * @return list<self>
     */
    public function transicionesPermitidas(): array
    {
        return match ($this) {
            self::NoRequiere => [],
            self::Pendiente => [self::EnProceso, self::Cancelada],
            self::EnProceso => [self::Terminada, self::Cancelada],
            self::Terminada => [],
            self::Cancelada => [],
        };
    }
}
