<?php

namespace App\Enums;

use App\Enums\Concerns\OpcionesEnum;

/**
 * Regla configurable para devolver productos personalizados. Sin configurar, el portal no los acepta.
 */
enum ReglaPersonalizados: string
{
    use OpcionesEnum;

    case NoAdmite = 'no_admite';
    case SoloDefecto = 'solo_defecto';
    case Admite = 'admite';

    public function etiqueta(): string
    {
        return match ($this) {
            self::NoAdmite => 'No se aceptan devoluciones de productos personalizados',
            self::SoloDefecto => 'Solo por defecto de fabricación o daño en el envío',
            self::Admite => 'Se aceptan como cualquier otro producto',
        };
    }

    public function permite(MotivoDevolucion $motivo): bool
    {
        return match ($this) {
            self::NoAdmite => false,
            self::SoloDefecto => $motivo->esDefecto(),
            self::Admite => true,
        };
    }
}
