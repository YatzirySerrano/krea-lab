<?php

namespace App\Enums;

use App\Enums\Concerns\OpcionesEnum;

/**
 * Resultado de la inspección de lo recibido: revendible vuelve al inventario; merma entra y sale como pérdida.
 */
enum CondicionDevolucion: string
{
    use OpcionesEnum;

    case Revendible = 'revendible';
    case Merma = 'merma';

    public function etiqueta(): string
    {
        return match ($this) {
            self::Revendible => 'Revendible (vuelve al inventario)',
            self::Merma => 'No revendible (merma)',
        };
    }
}
