<?php

namespace App\Services\Reportes\Inventario;

use App\Enums\TipoArticuloInventario;
use App\Services\Reportes\Columna;
use App\Services\Reportes\Filtro;
use App\Services\Reportes\FiltrosReporte;
use App\Support\Decimal;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Existencias por artículo con valoración al costo. El valor es Σ `movimientos_inventario.costo_total_centavos` del
 * artículo (en el almacén filtrado), la misma base de `IndicadoresFinancieros::inventario()`: sin filtro de almacén,
 * Σ valor = inventario del tablero − producción en proceso.
 */
class ExistenciasValoradas extends ReporteInventario
{
    public function clave(): string
    {
        return 'inventario-existencias';
    }

    public function titulo(): string
    {
        return 'Existencias y valoración';
    }

    public function descripcion(): string
    {
        return 'Existencia, apartado, disponible y mínimo por artículo; valor al costo con permiso de costos.';
    }

    public function filtros(): array
    {
        return [
            self::filtroAlmacen(),
            Filtro::seleccion('tipo', 'Tipo', TipoArticuloInventario::opciones()),
            Filtro::seleccion('bajo_minimo', 'Mínimo', [['valor' => '1', 'etiqueta' => 'Solo bajo mínimo']]),
        ];
    }

    public function columnas(): array
    {
        return [
            Columna::texto('articulo', 'Artículo', 40),
            Columna::texto('sku', 'SKU', 16),
            Columna::texto('tipo', 'Tipo', 18),
            Columna::texto('unidad', 'Unidad', 8),
            Columna::cantidad('existencia', 'Existencia'),
            Columna::cantidad('reservada', 'Apartada'),
            Columna::cantidad('disponible', 'Disponible'),
            Columna::cantidad('stock_minimo', 'Mínimo'),
            Columna::texto('bajo_minimo', 'Bajo mínimo', 10),
            Columna::centavos('valor_centavos', 'Valor al costo')->requiere(self::PERMISO_COSTOS),
        ];
    }

    public function notas(): array
    {
        return [
            'Existencias actuales. «Bajo mínimo» compara la existencia de todos los almacenes con el mínimo del artículo.',
            'El valor al costo suma los movimientos valuados al costo promedio; no incluye la producción en proceso.',
        ];
    }

    public function fuente(FiltrosReporte $filtros): Builder
    {
        $almacen = $filtros->entero('almacen');
        $existencias = fn (bool $reservada, bool $filtrarAlmacen): Builder => DB::table('existencias')
            ->selectRaw($reservada ? 'COALESCE(SUM(cantidad_reservada), 0)' : 'COALESCE(SUM(cantidad), 0)')
            ->whereColumn('existencias.articulo_inventario_id', 'articulos_inventario.id')
            ->when($filtrarAlmacen && $almacen !== null, fn (Builder $q) => $q->where('existencias.almacen_id', $almacen));

        $base = self::unirArticulo(DB::table('articulos_inventario'))
            ->where(fn (Builder $q) => $q
                ->where(fn (Builder $m) => $m->whereNotNull('materiales.id')->whereNull('materiales.deleted_at'))
                ->orWhere(fn (Builder $v) => $v->whereNotNull('variantes_producto.id')->whereNull('variantes_producto.deleted_at')))
            ->when($filtros->valor('tipo'), fn (Builder $q, string $tipo) => $q->where('articulos_inventario.tipo', $tipo))
            ->select(['articulos_inventario.id AS articulo_id', 'articulos_inventario.tipo AS tipo_articulo', 'articulos_inventario.stock_minimo', ...self::columnasArticulo()])
            ->selectSub($existencias(false, true), 'existencia')
            ->selectSub($existencias(true, true), 'reservada')
            ->selectSub($existencias(false, false), 'existencia_total')
            ->selectSub(DB::table('movimientos_inventario')
                ->selectRaw('COALESCE(SUM(costo_total_centavos), 0)')
                ->whereColumn('movimientos_inventario.articulo_inventario_id', 'articulos_inventario.id')
                ->when($almacen !== null, fn (Builder $q) => $q->where('movimientos_inventario.almacen_id', $almacen)), 'valor_centavos');

        return DB::query()->fromSub($base, 'existencias_articulo')
            ->where(fn (Builder $q) => $q->where('existencia', '!=', 0)->orWhere('valor_centavos', '!=', 0)->orWhereNotNull('stock_minimo'))
            ->when($filtros->valor('bajo_minimo'), fn (Builder $q) => $q->whereNotNull('stock_minimo')->whereColumn('existencia_total', '<', 'stock_minimo'))
            ->orderBy('tipo_articulo')->orderBy('articulo_id');
    }

    public function presentar(array $fila): array
    {
        $fila = self::conArticulo($fila);

        if (array_key_exists('tipo_articulo', $fila)) {
            $fila['tipo'] = TipoArticuloInventario::tryFrom((string) $fila['tipo_articulo'])?->etiqueta();
            $existencia = Decimal::normalizar(self::decimal($fila['existencia'] ?? 0));
            $reservada = Decimal::normalizar(self::decimal($fila['reservada'] ?? 0));
            $fila['disponible'] = Decimal::restar($existencia, $reservada);
            $fila['bajo_minimo'] = $fila['stock_minimo'] !== null
                && Decimal::comparar(Decimal::normalizar(self::decimal($fila['existencia_total'] ?? 0)), Decimal::normalizar(self::decimal($fila['stock_minimo']))) < 0
                ? 'Sí' : 'No';
        }

        return $fila;
    }

    private static function decimal(mixed $valor): string|float
    {
        return is_float($valor) ? $valor : (string) (is_scalar($valor) ? $valor : '0');
    }
}
