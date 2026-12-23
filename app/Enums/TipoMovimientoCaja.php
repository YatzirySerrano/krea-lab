<?php

namespace App\Enums;

use App\Enums\Concerns\OpcionesEnum;

/**
 * Tipo de movimiento de efectivo de una sesión de caja.
 *
 * - Entrada / salida: transferencia interna entre la cuenta de efectivo de la caja y otra cuenta propia.
 * - Sobrante / faltante: diferencia al abrir o en el corte (ver `GestionarSesionesCaja`).
 */
enum TipoMovimientoCaja: string
{
    use OpcionesEnum;

    case Entrada = 'entrada';
    case Salida = 'salida';
    case Sobrante = 'sobrante';
    case Faltante = 'faltante';

    public function etiqueta(): string
    {
        return match ($this) {
            self::Entrada => 'Entrada de efectivo',
            self::Salida => 'Salida de efectivo',
            self::Sobrante => 'Sobrante',
            self::Faltante => 'Faltante',
        };
    }

    public function sumaAlEfectivo(): bool
    {
        return in_array($this, [self::Entrada, self::Sobrante], true);
    }
}
