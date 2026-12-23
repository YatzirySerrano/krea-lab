<?php

namespace App\Services\Reportes;

use Closure;
use Illuminate\Validation\Rule;

/**
 * Filtro declarado por un reporte. Todos los reportes usan los mismos tipos para que la barra de filtros, la
 * exportación en cola y la hoja de metadatos los traten igual.
 */
final readonly class Filtro
{
    public const string RANGO = 'rango';

    public const string SELECCION = 'seleccion';

    public const string TEXTO = 'texto';

    /**
     * @param  (Closure(): list<array{valor: string, etiqueta: string}>)|list<array{valor: string, etiqueta: string}>  $opciones
     */
    public function __construct(
        public string $clave,
        public string $etiqueta,
        public string $tipo,
        public Closure|array $opciones = [],
    ) {}

    /**
     * Periodo en días comerciales (`desde`/`hasta`, zona America/Mexico_City).
     */
    public static function rango(string $etiqueta = 'Periodo'): self
    {
        return new self('rango', $etiqueta, self::RANGO);
    }

    /**
     * @param  (Closure(): list<array{valor: string, etiqueta: string}>)|list<array{valor: string, etiqueta: string}>  $opciones
     */
    public static function seleccion(string $clave, string $etiqueta, Closure|array $opciones): self
    {
        return new self($clave, $etiqueta, self::SELECCION, $opciones);
    }

    public static function texto(string $clave, string $etiqueta): self
    {
        return new self($clave, $etiqueta, self::TEXTO);
    }

    /**
     * @return list<array{valor: string, etiqueta: string}>
     */
    public function opciones(): array
    {
        return $this->opciones instanceof Closure ? ($this->opciones)() : $this->opciones;
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function reglas(): array
    {
        return match ($this->tipo) {
            self::RANGO => [
                'desde' => ['nullable', 'date_format:Y-m-d'],
                'hasta' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:desde'],
            ],
            self::SELECCION => [$this->clave => ['nullable', 'string', Rule::in(array_column($this->opciones(), 'valor'))]],
            default => [$this->clave => ['nullable', 'string', 'max:100']],
        };
    }

    /**
     * @return array{clave: string, etiqueta: string, tipo: string, opciones: list<array{valor: string, etiqueta: string}>}
     */
    public function aArreglo(): array
    {
        return [
            'clave' => $this->clave,
            'etiqueta' => $this->etiqueta,
            'tipo' => $this->tipo,
            'opciones' => $this->tipo === self::SELECCION ? $this->opciones() : [],
        ];
    }
}
