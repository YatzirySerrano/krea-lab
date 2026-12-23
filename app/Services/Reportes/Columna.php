<?php

namespace App\Services\Reportes;

use App\Models\User;

/**
 * Columna de un reporte. El tipo decide cómo se normaliza el valor, cómo se presenta en pantalla y cómo se escribe
 * en CSV/XLSX (los centavos se convierten a pesos solo al escribir el archivo, con BCMath).
 *
 * `permisos` es una lista «cualquiera de»: sin alguno de ellos la columna no se calcula para la salida, no viaja a
 * la interfaz y no se escribe en las exportaciones (costos, márgenes, sueldos, datos personales).
 */
final readonly class Columna
{
    public const string TEXTO = 'texto';

    public const string ENTERO = 'entero';

    public const string CANTIDAD = 'cantidad';

    public const string CENTAVOS = 'centavos';

    public const string PORCENTAJE = 'porcentaje';

    public const string FECHA = 'fecha';

    public const string FECHA_HORA = 'fecha_hora';

    /**
     * @param  literal-string  $clave  Identificador snake_case: alias del SELECT de la fuente.
     * @param  list<string>  $permisos
     */
    public function __construct(
        public string $clave,
        public string $titulo,
        public string $tipo = self::TEXTO,
        public bool $totalizable = false,
        public array $permisos = [],
        public ?int $ancho = null,
        public bool $derivada = false,
    ) {}

    /**
     * @param  literal-string  $clave
     */
    public static function texto(string $clave, string $titulo, ?int $ancho = null): self
    {
        return new self($clave, $titulo, self::TEXTO, ancho: $ancho);
    }

    /**
     * @param  literal-string  $clave
     */
    public static function entero(string $clave, string $titulo, bool $totalizable = false): self
    {
        return new self($clave, $titulo, self::ENTERO, $totalizable);
    }

    /**
     * @param  literal-string  $clave
     */
    public static function cantidad(string $clave, string $titulo, bool $totalizable = false): self
    {
        return new self($clave, $titulo, self::CANTIDAD, $totalizable);
    }

    /**
     * @param  literal-string  $clave
     */
    public static function centavos(string $clave, string $titulo, bool $totalizable = true): self
    {
        return new self($clave, $titulo, self::CENTAVOS, $totalizable);
    }

    /**
     * @param  literal-string  $clave
     */
    public static function porcentaje(string $clave, string $titulo): self
    {
        return new self($clave, $titulo, self::PORCENTAJE, derivada: true);
    }

    /**
     * @param  literal-string  $clave
     */
    public static function fecha(string $clave, string $titulo): self
    {
        return new self($clave, $titulo, self::FECHA);
    }

    /**
     * @param  literal-string  $clave
     */
    public static function fechaHora(string $clave, string $titulo): self
    {
        return new self($clave, $titulo, self::FECHA_HORA);
    }

    /**
     * La columna solo se muestra o exporta con alguno de estos permisos.
     */
    public function requiere(string ...$permisos): self
    {
        return new self($this->clave, $this->titulo, $this->tipo, $this->totalizable, array_values($permisos), $this->ancho, $this->derivada);
    }

    /**
     * Valor calculado en `Reporte::presentar()` a partir de otras columnas: no se suma en SQL, pero sí aparece en la
     * fila de totales recalculado desde los totales (utilidad, margen, disponible).
     */
    public function derivada(): self
    {
        return new self($this->clave, $this->titulo, $this->tipo, false, $this->permisos, $this->ancho, true);
    }

    public function esSensible(): bool
    {
        return $this->permisos !== [];
    }

    public function visiblePara(User $usuario): bool
    {
        if ($this->permisos === []) {
            return true;
        }

        foreach ($this->permisos as $permiso) {
            if ($usuario->can($permiso)) {
                return true;
            }
        }

        return false;
    }

    public function esNumerica(): bool
    {
        return in_array($this->tipo, [self::ENTERO, self::CANTIDAD, self::CENTAVOS, self::PORCENTAJE], true);
    }

    /**
     * @return array{clave: string, titulo: string, tipo: string, totalizable: bool}
     */
    public function aArreglo(): array
    {
        return ['clave' => $this->clave, 'titulo' => $this->titulo, 'tipo' => $this->tipo, 'totalizable' => $this->totalizable];
    }
}
