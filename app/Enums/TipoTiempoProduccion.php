<?php

namespace App\Enums;

use App\Enums\Concerns\OpcionesEnum;

/**
 * Tipo de tiempo registrado en una orden de producción.
 */
enum TipoTiempoProduccion: string
{
    use OpcionesEnum;

    case Maquina = 'maquina';
    case ManoObra = 'mano_obra';

    public function etiqueta(): string
    {
        return match ($this) {
            self::Maquina => 'Tiempo de máquina',
            self::ManoObra => 'Mano de obra',
        };
    }
}
