<?php

namespace App\Support;

/**
 * Normalización de listas provenientes de consultas (p. ej. `pluck`) a listas tipadas.
 */
final class Listas
{
    /**
     * @param  iterable<mixed>  $valores
     * @return list<string>
     */
    public static function cadenas(iterable $valores, bool $ordenar = false): array
    {
        $cadenas = [];

        foreach ($valores as $valor) {
            if (is_string($valor)) {
                $cadenas[] = $valor;
            }
        }

        if ($ordenar) {
            sort($cadenas);
        }

        return $cadenas;
    }
}
