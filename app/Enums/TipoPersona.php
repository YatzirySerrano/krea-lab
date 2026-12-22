<?php

namespace App\Enums;

use App\Enums\Concerns\OpcionesEnum;

/**
 * Tipo de persona del cliente.
 */
enum TipoPersona: string
{
    use OpcionesEnum;

    case Fisica = 'persona';
    case Moral = 'empresa';

    public function etiqueta(): string
    {
        return match ($this) {
            self::Fisica => 'Persona física',
            self::Moral => 'Empresa',
        };
    }
}
