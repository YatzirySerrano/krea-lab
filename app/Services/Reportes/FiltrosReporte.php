<?php

namespace App\Services\Reportes;

use App\Services\Finanzas\RangoComercial;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * Valores validados de los filtros de un reporte. Serializable (`aArreglo`) para la exportación en cola, de modo
 * que el archivo se genera con exactamente los mismos filtros que vio el usuario.
 */
final readonly class FiltrosReporte
{
    /**
     * @param  array<string, string>  $valores  Solo filtros con valor (sin el rango).
     */
    public function __construct(
        public ?RangoComercial $rango,
        public array $valores = [],
    ) {}

    /**
     * @param  array<string, mixed>  $entrada
     *
     * @throws ValidationException
     */
    public static function validar(Reporte $reporte, array $entrada): self
    {
        $reglas = [];

        foreach ($reporte->filtros() as $filtro) {
            $reglas += $filtro->reglas();
        }

        $datos = Validator::make($entrada, $reglas)->validate();
        $rango = null;
        $valores = [];

        foreach ($reporte->filtros() as $filtro) {
            if ($filtro->tipo === Filtro::RANGO) {
                $rango = self::rango(
                    is_string($datos['desde'] ?? null) ? $datos['desde'] : null,
                    is_string($datos['hasta'] ?? null) ? $datos['hasta'] : null,
                );

                continue;
            }

            $valor = $datos[$filtro->clave] ?? null;

            if (is_string($valor) && trim($valor) !== '') {
                $valores[$filtro->clave] = trim($valor);
            }
        }

        return new self($rango, $valores);
    }

    /**
     * Rango de días comerciales; por omisión, el mes comercial en curso hasta hoy (igual que el tablero financiero).
     */
    public static function rango(?string $desde, ?string $hasta): RangoComercial
    {
        $hoy = RangoComercial::diaComercial(CarbonImmutable::now());

        return RangoComercial::dias(
            $desde ?? CarbonImmutable::parse($hoy)->startOfMonth()->toDateString(),
            $hasta ?? $hoy,
        );
    }

    public function valor(string $clave): ?string
    {
        return $this->valores[$clave] ?? null;
    }

    public function entero(string $clave): ?int
    {
        $valor = $this->valor($clave);

        return $valor !== null && ctype_digit($valor) ? (int) $valor : null;
    }

    /**
     * Rango obligatorio para reportes que declaran el filtro de periodo.
     */
    public function rangoRequerido(): RangoComercial
    {
        return $this->rango ?? self::rango(null, null);
    }

    /**
     * Días comerciales del rango, inclusive.
     */
    public function diasDelRango(): int
    {
        $dias = $this->rangoRequerido()->diasComerciales();

        return (int) CarbonImmutable::parse($dias['desde'])->diffInDays(CarbonImmutable::parse($dias['hasta'])) + 1;
    }

    /**
     * @return array<string, string>
     */
    public function aArreglo(): array
    {
        return ($this->rango === null ? [] : $this->rango->diasComerciales()) + $this->valores;
    }

    /**
     * Descripción legible para la hoja de metadatos, la vista imprimible y la bitácora.
     *
     * @return list<array{etiqueta: string, valor: string}>
     */
    public function descripcion(Reporte $reporte): array
    {
        $descripcion = [];

        foreach ($reporte->filtros() as $filtro) {
            if ($filtro->tipo === Filtro::RANGO) {
                $dias = $this->rangoRequerido()->diasComerciales();
                $descripcion[] = [
                    'etiqueta' => $filtro->etiqueta,
                    'valor' => CarbonImmutable::parse($dias['desde'])->format('d/m/Y').' al '.CarbonImmutable::parse($dias['hasta'])->format('d/m/Y'),
                ];

                continue;
            }

            $valor = $this->valor($filtro->clave);

            if ($valor === null) {
                continue;
            }

            if ($filtro->tipo === Filtro::SELECCION) {
                $opcion = collect($filtro->opciones())->firstWhere('valor', $valor);
                $valor = is_array($opcion) ? $opcion['etiqueta'] : $valor;
            }

            $descripcion[] = ['etiqueta' => $filtro->etiqueta, 'valor' => $valor];
        }

        return $descripcion;
    }
}
