<?php

namespace App\Http\Requests\Admin\Inventario\Concerns;

use App\Support\Decimal;

/**
 * Reglas compartidas para cantidades físicas y costos capturados en pesos.
 *
 * Los costos se capturan en pesos por unidad y se guardan en centavos por unidad con 6 decimales
 * (`docs/DATABASE.md`, valoración de inventario). La conversión se hace con BCMath, nunca con float.
 */
trait ValidaCantidadesEImportes
{
    /**
     * Cantidad positiva con hasta 4 decimales (DECIMAL 14,4).
     *
     * @return list<string>
     */
    protected function reglasCantidadPositiva(): array
    {
        return ['required', 'numeric', 'decimal:0,4', 'gt:0', 'max:9999999999'];
    }

    /**
     * Cantidad mayor o igual a cero con hasta 4 decimales.
     *
     * @return list<string>
     */
    protected function reglasCantidadNoNegativa(): array
    {
        return ['numeric', 'decimal:0,4', 'min:0', 'max:9999999999'];
    }

    /**
     * Costo en pesos por unidad, hasta 4 decimales (centavos con 2 decimales dentro de la escala de 6).
     *
     * @return list<string>
     */
    protected function reglasCostoEnPesos(): array
    {
        return ['numeric', 'decimal:0,4', 'min:0', 'max:999999999'];
    }

    /**
     * Convierte pesos por unidad a centavos por unidad (escala 6).
     */
    protected function pesosACentavosPorUnidad(string|int|float $pesos): string
    {
        return Decimal::multiplicar(Decimal::normalizar((string) $pesos, Decimal::ESCALA_COSTO), '100', Decimal::ESCALA_COSTO);
    }
}
