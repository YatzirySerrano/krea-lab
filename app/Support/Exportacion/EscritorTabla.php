<?php

namespace App\Support\Exportacion;

use App\Services\Reportes\Columna;

/**
 * Escritor de una tabla de reporte a archivo, fila por fila (sin cargar todo en memoria).
 */
interface EscritorTabla
{
    public function extension(): string;

    public function tipoMime(): string;

    public function abrir(string $ruta): void;

    /**
     * @param  list<Columna>  $columnas
     */
    public function encabezados(array $columnas): void;

    /**
     * @param  list<Columna>  $columnas
     * @param  array<string, mixed>  $fila  Valores normalizados por `EjecutorReporte`.
     */
    public function fila(array $columnas, array $fila, bool $esTotal = false): void;

    /**
     * @param  list<array{0: string, 1: string}>  $metadatos  Pares etiqueta/valor (filtros, fecha, usuario).
     */
    public function cerrar(array $metadatos): void;
}
