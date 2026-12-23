<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Translation\PotentiallyTranslatedString;

/**
 * Código de barras GTIN: EAN-8, UPC-A (12), EAN-13 o GTIN-14, solo dígitos y con dígito verificador GS1 válido
 * (módulo 10 con pesos 3 y 1 desde la derecha, sin contar el verificador).
 */
class CodigoBarras implements ValidationRule
{
    /** @var list<int> */
    public const array LONGITUDES = [8, 12, 13, 14];

    /**
     * Quita espacios y guiones de captura (los lectores y etiquetas a veces los incluyen).
     */
    public static function normalizar(string $codigo): string
    {
        return (string) preg_replace('/[\s-]+/', '', $codigo);
    }

    public static function esValido(string $codigo): bool
    {
        if (preg_match('/^\d+$/', $codigo) !== 1 || ! in_array(strlen($codigo), self::LONGITUDES, true)) {
            return false;
        }

        $cuerpo = substr($codigo, 0, -1);
        $suma = 0;

        foreach (str_split(strrev($cuerpo)) as $posicion => $digito) {
            $suma += (int) $digito * ($posicion % 2 === 0 ? 3 : 1);
        }

        return (10 - $suma % 10) % 10 === (int) substr($codigo, -1);
    }

    /**
     * @param  Closure(string, ?string=): PotentiallyTranslatedString  $fail
     */
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || preg_match('/^\d+$/', $value) !== 1 || ! in_array(strlen($value), self::LONGITUDES, true)) {
            $fail('El código de barras debe tener 8, 12, 13 o 14 dígitos (EAN-8, UPC-A, EAN-13 o GTIN-14).');

            return;
        }

        if (! self::esValido($value)) {
            $fail('El dígito verificador del código de barras no es válido.');
        }
    }
}
