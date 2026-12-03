<?php

namespace App\Actions\Catalogo;

use InvalidArgumentException;

/**
 * Conversión exacta entre pesos capturados en la interfaz (texto con hasta dos decimales) y centavos enteros.
 * Usa BCMath; nunca float.
 */
final class Importe
{
    /**
     * Patrón aceptado para importes en pesos: entero opcionalmente con 1 o 2 decimales, sin signo ni separadores de miles.
     */
    public const string PATRON_PESOS = '/^\d{1,10}(\.\d{1,2})?$/';

    public static function aCentavos(string $pesos): int
    {
        $pesos = trim($pesos);

        if (! preg_match(self::PATRON_PESOS, $pesos) || ! is_numeric($pesos)) {
            throw new InvalidArgumentException("Importe inválido: {$pesos}");
        }

        return (int) bcmul($pesos, '100', 0);
    }

    public static function aCentavosOpcional(mixed $pesos): ?int
    {
        if ($pesos === null || $pesos === '') {
            return null;
        }

        return self::aCentavos((string) $pesos);
    }

    /**
     * Representación en pesos con dos decimales (p. ej. 12345 → "123.45").
     */
    public static function aPesos(?int $centavos): ?string
    {
        if ($centavos === null) {
            return null;
        }

        $signo = $centavos < 0 ? '-' : '';
        $absoluto = abs($centavos);

        return $signo.intdiv($absoluto, 100).'.'.str_pad((string) ($absoluto % 100), 2, '0', STR_PAD_LEFT);
    }
}
