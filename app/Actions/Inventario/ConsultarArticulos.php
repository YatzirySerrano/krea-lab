<?php

namespace App\Actions\Inventario;

use App\Models\Almacen;
use App\Models\ArticuloInventario;
use App\Models\Existencia;
use App\Models\UbicacionAlmacen;
use App\Models\User;
use App\Support\Decimal;
use Illuminate\Database\Eloquent\Builder;

/**
 * Consultas de apoyo para formularios de inventario y compras: búsqueda de artículos (materiales y variantes
 * con inventario) y almacenes activos. Los costos solo se incluyen si el usuario tiene el permiso correspondiente.
 *
 * @phpstan-type ResumenArticulo array{id: int, nombre: string, sku: string|null, tipo: string, unidad: string, controla_lotes: bool, existencia: string, costo_promedio: string|null, costo_referencia: string|null}
 */
class ConsultarArticulos
{
    /**
     * @return list<ResumenArticulo>
     */
    public function buscar(string $texto, ?User $usuario, ?int $almacenId = null, ?int $proveedorId = null, int $limite = 20): array
    {
        $articulos = $this->consultaBase($almacenId, $proveedorId)
            ->where('articulos_inventario.activo', true)
            ->when(trim($texto) !== '', fn (Builder $q) => $q->buscar(trim($texto)))
            ->orderBy('articulos_inventario.tipo')
            ->orderBy('articulos_inventario.id')
            ->limit($limite)
            ->get();

        return array_values($articulos->map(fn (ArticuloInventario $a): array => $this->resumen($a, $usuario, $proveedorId !== null))->all());
    }

    /**
     * @return ResumenArticulo|null
     */
    public function encontrar(int $id, ?User $usuario, ?int $almacenId = null): ?array
    {
        $articulo = $this->consultaBase($almacenId, null)->where('articulos_inventario.id', $id)->first();

        return $articulo === null ? null : $this->resumen($articulo, $usuario, false);
    }

    /**
     * @return list<array{valor: string, etiqueta: string, es_predeterminado: bool}>
     */
    public function almacenesActivos(): array
    {
        return array_values(Almacen::query()->activos()->orderByDesc('es_predeterminado')->orderBy('nombre')->get()
            ->map(fn (Almacen $a): array => ['valor' => (string) $a->id, 'etiqueta' => $a->nombre, 'es_predeterminado' => $a->es_predeterminado])
            ->all());
    }

    /**
     * Ubicaciones activas agrupadas por almacén (clave = id del almacén; en JSON llega como objeto).
     *
     * @return array<int, list<array{valor: string, etiqueta: string}>>
     */
    public function ubicacionesPorAlmacen(): array
    {
        $grupos = [];

        foreach (UbicacionAlmacen::query()->where('activo', true)->orderBy('codigo')->get(['id', 'almacen_id', 'codigo', 'nombre']) as $ubicacion) {
            $grupos[$ubicacion->almacen_id][] = ['valor' => (string) $ubicacion->id, 'etiqueta' => $ubicacion->etiqueta()];
        }

        return $grupos;
    }

    /**
     * Filas de existencia del artículo (almacén, ubicación y lote) con cantidad distinta de cero.
     *
     * @return list<array{almacen_id: int, almacen: string, ubicacion_almacen_id: int|null, ubicacion: string|null, lote_inventario_id: int|null, lote: string|null, caducidad: string|null, cantidad: string}>
     */
    public function existenciasDetalladas(ArticuloInventario $articulo, ?int $almacenId = null): array
    {
        return array_values(Existencia::query()
            ->with(['almacen:id,nombre', 'ubicacion:id,codigo,nombre', 'lote:id,codigo,fecha_caducidad'])
            ->where('articulo_inventario_id', $articulo->id)
            ->when($almacenId, fn (Builder $q, int $id) => $q->where('almacen_id', $id))
            ->where('cantidad', '!=', 0)
            ->orderBy('almacen_id')->orderBy('clave_ubicacion')->orderBy('clave_lote')
            ->get()
            ->map(fn (Existencia $e): array => [
                'almacen_id' => $e->almacen_id,
                'almacen' => $e->almacen->nombre ?? '—',
                'ubicacion_almacen_id' => $e->ubicacion_almacen_id,
                'ubicacion' => $e->ubicacion?->etiqueta(),
                'lote_inventario_id' => $e->lote_inventario_id,
                'lote' => $e->lote?->codigo,
                'caducidad' => $e->lote?->fecha_caducidad?->format('d/m/Y'),
                'cantidad' => Decimal::normalizar($e->cantidad),
            ])
            ->all());
    }

    /**
     * @return Builder<ArticuloInventario>
     */
    private function consultaBase(?int $almacenId, ?int $proveedorId): Builder
    {
        return ArticuloInventario::query()
            ->vigentes()
            ->with(['material:id,articulo_inventario_id,nombre,sku', 'variante:id,articulo_inventario_id,producto_id,nombre,sku', 'variante.producto:id,nombre', 'unidadMedida:id,clave'])
            ->select('articulos_inventario.*')
            ->addSelect(['existencia' => Existencia::query()->selectRaw('coalesce(sum(cantidad), 0)')
                ->whereColumn('existencias.articulo_inventario_id', 'articulos_inventario.id')
                ->when($almacenId, fn (Builder $q, int $id) => $q->where('existencias.almacen_id', $id))])
            ->when($proveedorId, fn (Builder $q, int $id) => $q
                ->leftJoin('articulo_proveedor', fn ($join) => $join
                    ->on('articulo_proveedor.articulo_inventario_id', '=', 'articulos_inventario.id')
                    ->where('articulo_proveedor.proveedor_id', '=', $id))
                ->addSelect(['articulo_proveedor.costo_referencia as costo_referencia_proveedor']));
    }

    /**
     * @return ResumenArticulo
     */
    private function resumen(ArticuloInventario $articulo, ?User $usuario, bool $conCostoReferencia): array
    {
        $referencia = $articulo->getAttribute('costo_referencia_proveedor');

        return [
            'id' => $articulo->id,
            'nombre' => $articulo->nombreVisible(),
            'sku' => $articulo->skuVisible(),
            'tipo' => $articulo->tipo->etiqueta(),
            'unidad' => $articulo->unidadMedida->clave,
            'controla_lotes' => $articulo->controla_lotes,
            'existencia' => Decimal::normalizar((string) ($articulo->getAttribute('existencia') ?? '0')),
            'costo_promedio' => ($usuario?->can('inventario.costos.consultar') ?? false) ? $articulo->costo_promedio : null,
            'costo_referencia' => $conCostoReferencia && is_numeric($referencia) && ($usuario?->can('compras.ordenes.gestionar') ?? false)
                ? Decimal::normalizar((string) $referencia, Decimal::ESCALA_COSTO)
                : null,
        ];
    }
}
