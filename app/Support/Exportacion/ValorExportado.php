<?php

namespace App\Support\Exportacion;

use App\Services\Reportes\Columna;
use App\Support\Decimal;

/**
 * Conversión de valores normalizados a texto de archivo. Los centavos se convierten a pesos con 2 decimales con
 * BCMath (nunca float); las cantidades y porcentajes ya son decimales exactos en texto.
 */
final class ValorExportado
{
    public static function pesos(int $centavos): string
    {
        return Decimal::dividir((string) $centavos, '100', 2);
    }

    /**
     * Valor numérico en texto (punto decimal, sin separador de miles) o null si la celda va vacía.
     */
    public static function numero(Columna $columna, mixed $valor): ?string
    {
        if ($valor === null || $valor === '' || ! is_numeric($valor)) {
            return null;
        }

        return $columna->tipo === Columna::CENTAVOS ? self::pesos((int) $valor) : (string) $valor;
    }

    /**
     * Texto seguro para hojas de cálculo: un valor que empieza con `=`, `+`, `-`, `@`, tabulador o retorno se
     * antepone con apóstrofo para que Excel no lo interprete como fórmula (inyección CSV).
     */
    public static function textoSeguro(string $texto): string
    {
        return $texto !== '' && in_array($texto[0], ['=', '+', '-', '@', "\t", "\r"], true) ? "'{$texto}" : $texto;
    }
}
