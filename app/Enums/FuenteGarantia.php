<?php

namespace App\Enums;

use App\Enums\Concerns\OpcionesEnum;

/**
 * De dónde salió la vigencia de una garantía: configuración del producto o política general del ERP.
 */
enum FuenteGarantia: string
{
    use OpcionesEnum;

    case Producto = 'producto';
    case Politica = 'politica';

    public function etiqueta(): string
    {
        return match ($this) {
            self::Producto => 'Configuración del producto',
            self::Politica => 'Política general de garantías',
        };
    }
}
