<?php

namespace App\Services\Reportes;

use App\Models\User;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Definición de un reporte del ERP. Un reporte solo **consulta**: los importes de periodo y saldo se obtienen con las
 * mismas reglas de `IndicadoresFinancieros` (o directamente de él), de modo que sus totales cuadran con el tablero.
 *
 * La fuente es un `Builder` (cada alias del SELECT es la clave de una columna o un dato que usa `presentar()`) o una
 * lista de filas ya calculadas. `EjecutorReporte` pagina, totaliza, normaliza y quita las columnas sin permiso.
 */
abstract class Reporte
{
    public const string LEYENDA_GERENCIAL = 'Información gerencial interna. No es un comprobante fiscal ni contabilidad fiscal.';

    abstract public function clave(): string;

    abstract public function titulo(): string;

    abstract public function descripcion(): string;

    /** Grupo del índice de reportes (Ventas, Finanzas, Inventario…). */
    abstract public function grupo(): string;

    /**
     * Permisos requeridos para consultar el reporte (todos).
     *
     * @return list<string>
     */
    abstract public function permisos(): array;

    /**
     * @return list<Columna>
     */
    abstract public function columnas(): array;

    /**
     * @return Builder|list<array<string, mixed>>
     */
    abstract public function fuente(FiltrosReporte $filtros): Builder|array;

    /**
     * @return list<Filtro>
     */
    public function filtros(): array
    {
        return [Filtro::rango()];
    }

    /**
     * Valores derivados de una fila cruda (margen, nombre visible, etiquetas de enums). También se aplica a la fila
     * de totales, en la que solo existen las columnas totalizables.
     *
     * @param  array<string, mixed>  $fila
     * @return array<string, mixed>
     */
    public function presentar(array $fila): array
    {
        return $fila;
    }

    /**
     * Leyenda que acompaña pantalla, impresión y exportación (p. ej. «No es un comprobante fiscal»).
     */
    public function leyenda(): ?string
    {
        return null;
    }

    /**
     * Cómo se calcula el reporte, en lenguaje llano (se muestra bajo la tabla).
     *
     * @return list<string>
     */
    public function notas(): array
    {
        return [];
    }

    public function puedeConsultar(User $usuario): bool
    {
        foreach ($this->permisos() as $permiso) {
            if (! $usuario->can($permiso)) {
                return false;
            }
        }

        return true;
    }

    /**
     * Concatenación SQL portable (MySQL `CONCAT`, SQLite `||`) para unir con claves de idempotencia.
     *
     * @param  literal-string  ...$partes
     * @return literal-string
     */
    protected static function concatenar(string ...$partes): string
    {
        return DB::connection()->getDriverName() === 'sqlite'
            ? '('.implode(' || ', $partes).')'
            : 'CONCAT('.implode(', ', $partes).')';
    }

    /**
     * @param  array<string, mixed>  $fila
     */
    protected static function centavosDe(array $fila, string $clave): ?int
    {
        $valor = $fila[$clave] ?? null;

        return $valor === null ? null : (int) $valor;
    }
}
