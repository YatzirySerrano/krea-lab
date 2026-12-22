<?php

namespace App\Services\Costeo;

use App\Models\UnidadMedida;
use App\Support\Decimal;

/**
 * Único punto de conversión de cantidades entre unidades de medida (PRODUCTION.md §2).
 *
 * Convierte solo dentro de la misma magnitud usando `factor_base` (cuántas unidades base vale una unidad).
 * Entre magnitudes distintas (p. ej. pieza ↔ gramo) no hay conversión: devuelve null y el llamador lo informa.
 */
class ConvertidorUnidades
{
    public const int ESCALA = 8;

    public function sonCompatibles(UnidadMedida $desde, UnidadMedida $hacia): bool
    {
        return $desde->id === $hacia->id || $desde->magnitud === $hacia->magnitud;
    }

    /**
     * @return string|null Cantidad expresada en `$hacia`, o null si las magnitudes son distintas.
     */
    public function convertir(string $cantidad, UnidadMedida $desde, UnidadMedida $hacia): ?string
    {
        if ($desde->id === $hacia->id) {
            return Decimal::normalizar($cantidad, self::ESCALA);
        }

        if (! $this->sonCompatibles($desde, $hacia) || ! Decimal::esPositivo($hacia->factor_base)) {
            return null;
        }

        $enBase = Decimal::multiplicar($cantidad, $desde->factor_base, self::ESCALA);

        return Decimal::dividir($enBase, $hacia->factor_base, self::ESCALA);
    }
}
