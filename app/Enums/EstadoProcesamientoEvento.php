<?php

namespace App\Enums;

use App\Enums\Concerns\OpcionesEnum;

/**
 * Estado de procesamiento de un evento recibido de la pasarela.
 */
enum EstadoProcesamientoEvento: string
{
    use OpcionesEnum;

    case Pendiente = 'pendiente';
    case Procesado = 'procesado';
    case Ignorado = 'ignorado';
    case Error = 'error';

    public function etiqueta(): string
    {
        return match ($this) {
            self::Pendiente => 'Pendiente',
            self::Procesado => 'Procesado',
            self::Ignorado => 'Ignorado',
            self::Error => 'Error',
        };
    }
}
