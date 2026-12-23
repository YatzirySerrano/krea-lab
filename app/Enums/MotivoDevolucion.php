<?php

namespace App\Enums;

use App\Enums\Concerns\OpcionesEnum;

/**
 * Motivo declarado de una devolución. Defecto y daño en el envío habilitan la regla de personalizados «solo por defecto».
 */
enum MotivoDevolucion: string
{
    use OpcionesEnum;

    case Defecto = 'defecto';
    case DanoEnvio = 'dano_envio';
    case ErrorPedido = 'error_pedido';
    case NoCorresponde = 'no_corresponde';
    case CambioOpinion = 'cambio_opinion';
    case Otro = 'otro';

    public function etiqueta(): string
    {
        return match ($this) {
            self::Defecto => 'Defecto de fabricación',
            self::DanoEnvio => 'Llegó dañado',
            self::ErrorPedido => 'Error en el pedido',
            self::NoCorresponde => 'No corresponde a lo solicitado',
            self::CambioOpinion => 'Cambio de opinión',
            self::Otro => 'Otro',
        };
    }

    public function esDefecto(): bool
    {
        return in_array($this, [self::Defecto, self::DanoEnvio], true);
    }
}
