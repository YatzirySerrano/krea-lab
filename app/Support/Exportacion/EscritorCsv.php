<?php

namespace App\Support\Exportacion;

use App\Services\Reportes\Columna;
use RuntimeException;

/**
 * CSV para Excel en español: UTF-8 con BOM, separador coma, comillas dobles y CRLF. Importes en pesos con punto
 * decimal y sin separador de miles. La última fila es «Total» cuando el reporte tiene totales.
 */
class EscritorCsv implements EscritorTabla
{
    public const string BOM = "\xEF\xBB\xBF";

    /** @var resource|null */
    private $archivo = null;

    public function extension(): string
    {
        return 'csv';
    }

    public function tipoMime(): string
    {
        return 'text/csv; charset=UTF-8';
    }

    public function abrir(string $ruta): void
    {
        $archivo = fopen($ruta, 'wb');

        if ($archivo === false) {
            throw new RuntimeException('No se pudo crear el archivo de exportación.');
        }

        $this->archivo = $archivo;
        fwrite($archivo, self::BOM);
    }

    public function encabezados(array $columnas): void
    {
        $this->escribir(array_map(fn (Columna $c): string => $c->titulo, $columnas));
    }

    public function fila(array $columnas, array $fila, bool $esTotal = false): void
    {
        $valores = [];

        foreach ($columnas as $indice => $columna) {
            $valor = $fila[$columna->clave] ?? null;

            if ($esTotal && $indice === 0 && ! $columna->esNumerica()) {
                $valores[] = 'Total';

                continue;
            }

            $valores[] = $columna->esNumerica()
                ? (ValorExportado::numero($columna, $valor) ?? '')
                : ValorExportado::textoSeguro(is_scalar($valor) ? (string) $valor : '');
        }

        $this->escribir($valores);
    }

    public function cerrar(array $metadatos): void
    {
        if (is_resource($this->archivo)) {
            fclose($this->archivo);
        }

        $this->archivo = null;
    }

    /**
     * @param  list<string>  $valores
     */
    private function escribir(array $valores): void
    {
        if (! is_resource($this->archivo)) {
            throw new RuntimeException('El archivo de exportación no está abierto.');
        }

        fputcsv($this->archivo, $valores, ',', '"', '', "\r\n");
    }
}
