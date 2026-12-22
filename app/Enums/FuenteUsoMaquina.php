<?php

namespace App\Enums;

/**
 * Origen de un registro de uso. Una integración futura con la máquina sería solo otra fuente (`api`).
 */
enum FuenteUsoMaquina: string
{
    case Manual = 'manual';
    case OrdenProduccion = 'orden_produccion';
    case Api = 'api';

    public function etiqueta(): string
    {
        return match ($this) {
            self::Manual => 'Captura manual',
            self::OrdenProduccion => 'Orden de producción',
            self::Api => 'Integración',
        };
    }
}
