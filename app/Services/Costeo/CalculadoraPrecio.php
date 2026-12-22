<?php

namespace App\Services\Costeo;

use App\Support\Decimal;
use InvalidArgumentException;

/**
 * Margen, markup y precio sugerido (FINANCIAL_RULES.md §8). Porcentajes con BCMath a escala 6 (40 = 40 %).
 *
 * El precio sugerido es solo una referencia: nunca sobrescribe el precio comercial de la variante.
 * Se redondea half-up a centavo y, si hay múltiplo comercial (> 1), hacia arriba a ese múltiplo.
 */
class CalculadoraPrecio
{
    private const int ESCALA = 8;

    /**
     * margen = (precio_neto − costo) / precio_neto × 100.
     */
    public function margen(int $precioNetoCentavos, int $costoCentavos): ?string
    {
        if ($precioNetoCentavos <= 0) {
            return null;
        }

        return Decimal::dividir(Decimal::multiplicar((string) ($precioNetoCentavos - $costoCentavos), '100', self::ESCALA), (string) $precioNetoCentavos, Decimal::ESCALA_COSTO);
    }

    /**
     * markup = (precio_neto − costo) / costo × 100.
     */
    public function markup(int $precioNetoCentavos, int $costoCentavos): ?string
    {
        if ($costoCentavos <= 0) {
            return null;
        }

        return Decimal::dividir(Decimal::multiplicar((string) ($precioNetoCentavos - $costoCentavos), '100', self::ESCALA), (string) $costoCentavos, Decimal::ESCALA_COSTO);
    }

    /**
     * precio = costo / (1 − margen).
     */
    public function precioDesdeMargen(int $costoCentavos, string $margenPorcentaje, int $multiploCentavos = 1): int
    {
        $margen = Decimal::dividir($margenPorcentaje, '100', self::ESCALA);

        if (Decimal::comparar($margen, '1', self::ESCALA) >= 0 || Decimal::comparar($margen, '0', self::ESCALA) < 0) {
            throw new InvalidArgumentException('El margen objetivo debe estar entre 0 % y menos de 100 %.');
        }

        $precio = Decimal::dividir((string) $costoCentavos, Decimal::restar('1', $margen, self::ESCALA), self::ESCALA);

        return $this->redondearAMultiplo(Decimal::redondearEntero($precio), $multiploCentavos);
    }

    /**
     * precio = costo × (1 + markup).
     */
    public function precioDesdeMarkup(int $costoCentavos, string $markupPorcentaje, int $multiploCentavos = 1): int
    {
        if (Decimal::comparar($markupPorcentaje, '0') < 0) {
            throw new InvalidArgumentException('El markup objetivo no puede ser negativo.');
        }

        $factor = Decimal::sumar('1', Decimal::dividir($markupPorcentaje, '100', self::ESCALA), self::ESCALA);

        return $this->redondearAMultiplo(Decimal::redondearEntero(Decimal::multiplicar((string) $costoCentavos, $factor, self::ESCALA)), $multiploCentavos);
    }

    /**
     * Comisión estimada de pasarela = precio × comisión% + comisión fija (estimación para fijar precios).
     */
    public function comisionEstimada(int $precioCentavos, ?string $porcentaje, ?string $fijaCentavos): int
    {
        $variable = $porcentaje !== null ? Decimal::dividir(Decimal::multiplicar((string) $precioCentavos, $porcentaje, self::ESCALA), '100', self::ESCALA) : '0';

        return Decimal::redondearEntero(Decimal::sumar($variable, $fijaCentavos ?? '0', self::ESCALA));
    }

    /**
     * Precio neto sin impuestos cuando el precio publicado los incluye: precio / (1 + tasa).
     */
    public function precioNeto(int $precioCentavos, bool $incluyeImpuestos, ?string $tasa): int
    {
        if (! $incluyeImpuestos || $tasa === null || ! Decimal::esPositivo($tasa)) {
            return $precioCentavos;
        }

        return Decimal::redondearEntero(Decimal::dividir((string) $precioCentavos, Decimal::sumar('1', $tasa, self::ESCALA), self::ESCALA));
    }

    private function redondearAMultiplo(int $centavos, int $multiplo): int
    {
        if ($multiplo <= 1) {
            return $centavos;
        }

        return intdiv($centavos + $multiplo - 1, $multiplo) * $multiplo;
    }
}
