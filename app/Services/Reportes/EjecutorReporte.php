<?php

namespace App\Services\Reportes;

use App\Models\User;
use App\Support\Decimal;
use App\Support\Formato;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Closure;
use Illuminate\Database\Query\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

/**
 * Ejecuta un `Reporte` para un usuario: columnas visibles según sus permisos, filas paginadas o recorridas para
 * exportar, y totales sobre el conjunto filtrado completo (no solo la página). Pantalla, impresión, CSV y XLSX pasan
 * por aquí, así que muestran las mismas cifras y omiten las mismas columnas sensibles.
 */
class EjecutorReporte
{
    public const int POR_PAGINA = 50;

    /**
     * @return list<Columna>
     */
    public function columnas(Reporte $reporte, User $usuario): array
    {
        return array_values(array_filter($reporte->columnas(), fn (Columna $c): bool => $c->visiblePara($usuario)));
    }

    /**
     * @return LengthAwarePaginator<int, array<string, mixed>>
     */
    public function pagina(Reporte $reporte, FiltrosReporte $filtros, User $usuario, int $pagina = 1, int $porPagina = self::POR_PAGINA): LengthAwarePaginator
    {
        $columnas = $this->columnas($reporte, $usuario);
        $fuente = $reporte->fuente($filtros);

        if ($fuente instanceof Builder) {
            $paginador = $fuente->paginate($porPagina, ['*'], 'page', $pagina);
            $filas = collect($paginador->items())->map(fn (mixed $f): array => $this->fila($reporte, $columnas, (array) $f))->all();

            return new LengthAwarePaginator($filas, $paginador->total(), $porPagina, $paginador->currentPage());
        }

        $total = count($fuente);
        $pagina = max(1, min($pagina, (int) max(1, ceil($total / $porPagina))));
        $filas = array_map(fn (array $f): array => $this->fila($reporte, $columnas, $f), array_slice($fuente, ($pagina - 1) * $porPagina, $porPagina));

        return new LengthAwarePaginator($filas, $total, $porPagina, $pagina);
    }

    public function contar(Reporte $reporte, FiltrosReporte $filtros): int
    {
        $fuente = $reporte->fuente($filtros);

        return $fuente instanceof Builder ? $fuente->getCountForPagination() : count($fuente);
    }

    /**
     * Recorre todas las filas (en bloques) ya normalizadas y sin columnas sensibles. Devuelve cuántas entregó.
     *
     * @param  Closure(array<string, mixed>): void  $alRecibir
     */
    public function recorrer(Reporte $reporte, FiltrosReporte $filtros, User $usuario, Closure $alRecibir, ?int $limite = null): int
    {
        $columnas = $this->columnas($reporte, $usuario);
        $fuente = $reporte->fuente($filtros);
        $filas = $fuente instanceof Builder ? $fuente->lazy(500) : $fuente;
        $entregadas = 0;

        foreach ($filas as $fila) {
            if ($limite !== null && $entregadas >= $limite) {
                break;
            }

            $alRecibir($this->fila($reporte, $columnas, (array) $fila));
            $entregadas++;
        }

        return $entregadas;
    }

    /**
     * Totales del conjunto filtrado. Null si el reporte no tiene columnas totalizables visibles.
     *
     * @return array<string, mixed>|null
     */
    public function totales(Reporte $reporte, FiltrosReporte $filtros, User $usuario): ?array
    {
        $totalizables = array_values(array_filter($reporte->columnas(), fn (Columna $c): bool => $c->totalizable));
        $columnas = $this->columnas($reporte, $usuario);

        if (array_filter($columnas, fn (Columna $c): bool => $c->totalizable) === []) {
            return null;
        }

        $fuente = $reporte->fuente($filtros);
        $sumas = $fuente instanceof Builder
            ? $this->sumasSql($fuente, $totalizables)
            : $this->sumasArreglo($fuente, $totalizables);

        return $this->fila($reporte, $columnas, $sumas, esTotal: true);
    }

    /**
     * @param  list<Columna>  $totalizables
     * @return array<string, mixed>
     */
    private function sumasSql(Builder $fuente, array $totalizables): array
    {
        $base = $fuente->cloneWithout(['orders'])->cloneWithoutBindings(['order']);
        $selecciones = array_map(fn (Columna $c): string => 'COALESCE(SUM(reporte.'.$c->clave.'), 0) AS '.$c->clave, $totalizables);

        return (array) DB::query()->fromSub($base, 'reporte')->selectRaw(implode(', ', $selecciones))->first();
    }

    /**
     * @param  list<array<string, mixed>>  $filas
     * @param  list<Columna>  $totalizables
     * @return array<string, mixed>
     */
    private function sumasArreglo(array $filas, array $totalizables): array
    {
        $sumas = [];

        foreach ($totalizables as $columna) {
            $suma = $columna->tipo === Columna::CANTIDAD ? '0' : 0;

            foreach ($filas as $fila) {
                $valor = $fila[$columna->clave] ?? null;

                if ($valor === null) {
                    continue;
                }

                $suma = $columna->tipo === Columna::CANTIDAD
                    ? Decimal::sumar((string) $suma, Decimal::normalizar(is_float($valor) ? $valor : (string) $valor))
                    : (int) $suma + (int) $valor;
            }

            $sumas[$columna->clave] = $suma;
        }

        return $sumas;
    }

    /**
     * Presenta, normaliza y proyecta una fila a las columnas visibles (lo demás nunca sale del servidor).
     *
     * @param  list<Columna>  $columnas
     * @param  array<string, mixed>  $cruda
     * @return array<string, mixed>
     */
    private function fila(Reporte $reporte, array $columnas, array $cruda, bool $esTotal = false): array
    {
        $presentada = $reporte->presentar($cruda);
        $fila = [];

        foreach ($columnas as $columna) {
            $fila[$columna->clave] = $esTotal && ! $columna->totalizable && ! $columna->derivada
                ? null
                : self::normalizar($columna, $presentada[$columna->clave] ?? null);
        }

        return $fila;
    }

    /**
     * Valores homogéneos por tipo: centavos y enteros como `int`, cantidades como decimal exacto en texto,
     * fechas ya presentadas en la zona comercial (`d/m/Y`, `d/m/Y H:i`).
     */
    public static function normalizar(Columna $columna, mixed $valor): string|int|null
    {
        if ($valor === null || $valor === '') {
            return null;
        }

        return match ($columna->tipo) {
            Columna::CENTAVOS, Columna::ENTERO => is_numeric($valor) ? (int) $valor : null,
            Columna::CANTIDAD => self::cantidad($valor),
            Columna::PORCENTAJE => is_scalar($valor) ? (string) $valor : null,
            Columna::FECHA => $valor instanceof CarbonInterface
                ? $valor->format('d/m/Y')
                : CarbonImmutable::parse(substr((string) (is_scalar($valor) ? $valor : ''), 0, 10))->format('d/m/Y'),
            Columna::FECHA_HORA => Formato::fechaHora($valor instanceof CarbonInterface ? $valor : CarbonImmutable::parse((string) (is_scalar($valor) ? $valor : ''), 'UTC')),
            default => is_scalar($valor) ? (string) $valor : null,
        };
    }

    private static function cantidad(mixed $valor): ?string
    {
        if (is_float($valor) || is_int($valor) || (is_string($valor) && is_numeric($valor))) {
            $normalizada = Decimal::normalizar(is_float($valor) ? $valor : (string) $valor);

            return str_contains($normalizada, '.') ? rtrim(rtrim($normalizada, '0'), '.') : $normalizada;
        }

        return null;
    }
}
