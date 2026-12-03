<?php

namespace App\Support;

use InvalidArgumentException;

/**
 * Aritmética decimal exacta con BCMath. Nunca usar float para cantidades, costos o dinero.
 *
 * Cantidades físicas: escala 4. Costos unitarios (centavos por unidad): escala 6. Dinero: enteros en centavos.
 */
final class Decimal
{
    public const int ESCALA_CANTIDAD = 4;

    public const int ESCALA_COSTO = 6;

    public static function normalizar(string|int|float $valor, int $escala = self::ESCALA_CANTIDAD): string
    {
        $texto = is_float($valor) ? number_format($valor, $escala, '.', '') : trim((string) $valor);

        if (! preg_match('/^-?\d+(\.\d+)?$/', $texto)) {
            throw new InvalidArgumentException("Valor decimal inválido: {$texto}");
        }

        return bcadd(self::numero($texto), '0', $escala);
    }

    /**
     * @return numeric-string
     */
    private static function numero(string $valor): string
    {
        if (! is_numeric($valor)) {
            throw new InvalidArgumentException("Valor decimal inválido: {$valor}");
        }

        return $valor;
    }

    public static function sumar(string $a, string $b, int $escala = self::ESCALA_CANTIDAD): string
    {
        return bcadd(self::numero($a), self::numero($b), $escala);
    }

    public static function restar(string $a, string $b, int $escala = self::ESCALA_CANTIDAD): string
    {
        return bcsub(self::numero($a), self::numero($b), $escala);
    }

    public static function multiplicar(string $a, string $b, int $escala = self::ESCALA_COSTO): string
    {
        return bcmul(self::numero($a), self::numero($b), $escala);
    }

    public static function dividir(string $a, string $b, int $escala = self::ESCALA_COSTO): string
    {
        return bcdiv(self::numero($a), self::numero($b), $escala);
    }

    public static function comparar(string $a, string $b, int $escala = self::ESCALA_COSTO): int
    {
        return bccomp(self::numero($a), self::numero($b), $escala);
    }

    public static function esPositivo(string $valor): bool
    {
        return bccomp(self::numero($valor), '0', self::ESCALA_COSTO) === 1;
    }

    public static function negar(string $valor, int $escala = self::ESCALA_CANTIDAD): string
    {
        return bcmul(self::numero($valor), '-1', $escala);
    }

    /**
     * Redondea a entero con la regla "mitad hacia arriba" (alejándose de cero), p. ej. para centavos.
     */
    public static function redondearEntero(string $valor): int
    {
        $ajuste = str_starts_with($valor, '-') ? '-0.5' : '0.5';

        return (int) bcadd(self::numero($valor), $ajuste, 0);
    }

    /**
     * Importe en centavos de `cantidad × costo_unitario` (costo en centavos por unidad).
     */
    public static function importeCentavos(string $cantidad, string $costoUnitario): int
    {
        return self::redondearEntero(bcmul(self::numero($cantidad), self::numero($costoUnitario), self::ESCALA_COSTO));
    }
}
