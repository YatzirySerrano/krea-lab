<?php

namespace App\Actions\Inventario;

use App\Enums\TipoArticuloInventario;
use App\Models\ArticuloInventario;
use App\Models\LineaOrdenCompra;
use App\Models\Material;
use App\Services\Auditoria\RegistradorAuditoria;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Materiales e insumos. Cada material tiene su artículo de inventario (unidad, mínimos, máximos y
 * existencias negativas), creado y actualizado en la misma transacción.
 *
 * @phpstan-type DatosMaterial array{nombre: string, sku: string, categoria_material_id?: int|null, marca?: string|null, color?: string|null, descripcion?: string|null, unidad_medida_id: int, stock_minimo?: string|null, stock_maximo?: string|null, permite_negativo?: bool, controla_lotes?: bool, activo?: bool}
 */
class GestionarMateriales
{
    public function __construct(private readonly RegistradorAuditoria $auditoria) {}

    /**
     * @param  DatosMaterial  $datos
     */
    public function crear(array $datos): Material
    {
        return DB::transaction(function () use ($datos): Material {
            $articulo = ArticuloInventario::query()->create([
                'tipo' => TipoArticuloInventario::Material,
                ...$this->datosArticulo($datos),
            ]);

            return Material::query()->create([
                'articulo_inventario_id' => $articulo->id,
                ...$this->datosMaterial($datos),
            ]);
        });
    }

    /**
     * @param  DatosMaterial  $datos
     */
    public function actualizar(Material $material, array $datos): Material
    {
        return DB::transaction(function () use ($material, $datos): Material {
            /** @var ArticuloInventario $articulo */
            $articulo = ArticuloInventario::query()->whereKey($material->articulo_inventario_id)->lockForUpdate()->firstOrFail();

            if ((int) $datos['unidad_medida_id'] !== $articulo->unidad_medida_id && $articulo->movimientos()->exists()) {
                throw ValidationException::withMessages([
                    'unidad_medida_id' => 'No puedes cambiar la unidad de medida de un material con movimientos: las cantidades y costos registrados quedarían en otra unidad.',
                ]);
            }

            $controlaLotes = (bool) ($datos['controla_lotes'] ?? false);

            if ($controlaLotes !== $articulo->controla_lotes && $articulo->existencias()->where('cantidad', '!=', 0)->exists()) {
                throw ValidationException::withMessages([
                    'controla_lotes' => 'No puedes cambiar el control de lotes de un material con existencias: las existencias actuales quedarían sin lote o con lote. Llévalas a cero, cambia el control y vuelve a registrar el inventario.',
                ]);
            }

            $articulo->fill($this->datosArticulo($datos));
            $cambios = $articulo->getDirty();
            $anteriores = array_intersect_key($articulo->getOriginal(), $cambios);
            $articulo->save();

            if ($cambios !== []) {
                $this->auditoria->registrar(
                    accion: 'editar',
                    modulo: 'inventario',
                    entidad: $articulo,
                    valoresAnteriores: $anteriores,
                    valoresNuevos: $cambios,
                    descripcion: "Artículo de inventario del material {$material->sku}",
                );
            }

            $material->fill($this->datosMaterial($datos))->save();

            return $material;
        });
    }

    /**
     * Elimina (borrado lógico) un material sin historia; si tiene movimientos, existencias o compras, lo desactiva.
     *
     * @return bool `true` si se eliminó, `false` si se desactivó.
     */
    public function eliminar(Material $material): bool
    {
        return DB::transaction(function () use ($material): bool {
            /** @var ArticuloInventario $articulo */
            $articulo = ArticuloInventario::query()->whereKey($material->articulo_inventario_id)->lockForUpdate()->firstOrFail();

            $enUso = $articulo->movimientos()->exists()
                || $articulo->existencias()->where('cantidad', '!=', 0)->exists()
                || LineaOrdenCompra::query()->where('articulo_inventario_id', $articulo->id)->exists();

            $articulo->forceFill(['activo' => false])->save();

            if ($enUso) {
                return false;
            }

            $material->delete();

            return true;
        });
    }

    /**
     * @param  DatosMaterial  $datos
     * @return array<string, mixed>
     */
    private function datosArticulo(array $datos): array
    {
        return [
            'unidad_medida_id' => $datos['unidad_medida_id'],
            'stock_minimo' => $datos['stock_minimo'] ?? null,
            'stock_maximo' => $datos['stock_maximo'] ?? null,
            'permite_negativo' => $datos['permite_negativo'] ?? false,
            'controla_lotes' => $datos['controla_lotes'] ?? false,
            'activo' => $datos['activo'] ?? true,
        ];
    }

    /**
     * @param  DatosMaterial  $datos
     * @return array<string, mixed>
     */
    private function datosMaterial(array $datos): array
    {
        return [
            'categoria_material_id' => $datos['categoria_material_id'] ?? null,
            'nombre' => $datos['nombre'],
            'sku' => $datos['sku'],
            'marca' => $datos['marca'] ?? null,
            'color' => $datos['color'] ?? null,
            'descripcion' => $datos['descripcion'] ?? null,
        ];
    }
}
