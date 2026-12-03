<?php

namespace App\Actions\Inventario;

use App\Models\Almacen;
use App\Models\ArticuloInventario;
use App\Models\Existencia;
use App\Models\User;
use App\Support\Decimal;
use Illuminate\Database\Eloquent\Builder;

/**
 * Consultas de apoyo para formularios de inventario y compras: búsqueda de artículos (materiales y variantes
 * con inventario) y almacenes activos. Los costos solo se incluyen si el usuario tiene el permiso correspondiente.
 *
 * @phpstan-type ResumenArticulo array{id: int, nombre: string, sku: string|null, tipo: string, unidad: string, existencia: string, costo_promedio: string|null, costo_referencia: string|null}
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
            'existencia' => Decimal::normalizar((string) ($articulo->getAttribute('existencia') ?? '0')),
            'costo_promedio' => ($usuario?->can('inventario.costos.consultar') ?? false) ? $articulo->costo_promedio : null,
            'costo_referencia' => $conCostoReferencia && is_numeric($referencia) && ($usuario?->can('compras.ordenes.gestionar') ?? false)
                ? Decimal::normalizar((string) $referencia, Decimal::ESCALA_COSTO)
                : null,
        ];
    }
}
