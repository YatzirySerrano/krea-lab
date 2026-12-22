<?php

namespace App\Enums;

/**
 * Estado público de una página. El borrador de sus secciones siempre es editable.
 */
enum EstadoPagina: string
{
    case Borrador = 'borrador';
    case Publicada = 'publicada';

    public function etiqueta(): string
    {
        return match ($this) {
            self::Borrador => 'Borrador',
            self::Publicada => 'Publicada',
        };
    }
}
