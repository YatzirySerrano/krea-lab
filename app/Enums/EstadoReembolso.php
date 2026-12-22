<?php

namespace App\Enums;

use App\Enums\Concerns\OpcionesEnum;

/**
 * Estado de un reembolso.
 */
enum EstadoReembolso: string
{
    use OpcionesEnum;

    case Solicitado = 'solicitado';
    case Procesado = 'procesado';
    case Fallido = 'fallido';

    public function etiqueta(): string
    {
        return match ($this) {
            self::Solicitado => 'Solicitado',
            self::Procesado => 'Procesado',
            self::Fallido => 'Fallido',
        };
    }
}
