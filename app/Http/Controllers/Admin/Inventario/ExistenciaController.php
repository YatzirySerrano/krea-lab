<?php

namespace App\Http\Controllers\Admin\Inventario;

use App\Enums\TipoArticuloInventario;
use App\Http\Controllers\Controller;
use App\Models\Almacen;
use App\Models\ArticuloInventario;
use App\Models\Existencia;
use App\Support\Decimal;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Existencias consolidadas de materiales y variantes con inventario, por almacén.
 * Valoración = existencia × costo promedio (centavos, redondeo mitad hacia arriba), solo con `inventario.costos.consultar`.
 */
class ExistenciaController extends Controller
{
    public function __invoke(Request $request): Response
    {
        Gate::authorize('inventario.existencias.consultar');

        $filtros = $request->validate([
            'buscar' => ['nullable', 'string', 'max:100'],
            'almacen' => ['nullable', 'integer'],
            'tipo' => ['nullable', Rule::enum(TipoArticuloInventario::class)],
            'bajo_minimo' => ['nullable', 'in:1'],
        ]);

        $verCostos = $request->user()?->can('inventario.costos.consultar') ?? false;
        $almacenId = isset($filtros['almacen']) ? (int) $filtros['almacen'] : null;

        $consulta = $this->consulta($filtros, $almacenId);

        $articulos = (clone $consulta)
            ->with(['material:id,articulo_inventario_id,nombre,sku', 'variante:id,articulo_inventario_id,producto_id,nombre,sku', 'variante.producto:id,nombre', 'unidadMedida:id,clave', 'existencias'])
            ->orderBy('tipo')
            ->orderBy('id')
            ->paginate(50)
            ->withQueryString()
            ->through(function (ArticuloInventario $articulo) use ($verCostos): array {
                $existencia = Decimal::normalizar((string) ($articulo->getAttribute('existencia_filtrada') ?? '0'));
                $total = Decimal::normalizar((string) ($articulo->getAttribute('existencia_total') ?? '0'));
                $porAlmacen = [];
                $reservada = '0';

                foreach ($articulo->existencias as $fila) {
                    // Un almacén puede tener varias filas (ubicaciones y lotes): se suman.
                    $clave = (string) $fila->almacen_id;
                    $porAlmacen[$clave] = Decimal::sumar($porAlmacen[$clave] ?? '0', Decimal::normalizar($fila->cantidad));
                    $reservada = Decimal::sumar($reservada, Decimal::normalizar($fila->cantidad_reservada));
                }

                return [
                    'id' => $articulo->id,
                    'material_id' => $articulo->material?->id,
                    'nombre' => $articulo->nombreVisible(),
                    'sku' => $articulo->skuVisible(),
                    'tipo' => $articulo->tipo->etiqueta(),
                    'unidad' => $articulo->unidadMedida->clave,
                    'activo' => $articulo->activo,
                    'por_almacen' => $porAlmacen,
                    'existencia' => $existencia,
                    'reservada' => $reservada,
                    'stock_minimo' => $articulo->stock_minimo,
                    'bajo_minimo' => $articulo->stock_minimo !== null && Decimal::comparar($total, Decimal::normalizar($articulo->stock_minimo)) < 0,
                    'costo_promedio' => $verCostos ? $articulo->costo_promedio : null,
                    'valor_centavos' => $verCostos ? Decimal::importeCentavos($existencia, Decimal::normalizar($articulo->costo_promedio, Decimal::ESCALA_COSTO)) : null,
                ];
            });

        return Inertia::render('admin/inventario/existencias/Index', [
            'articulos' => $articulos,
            'totales' => [
                'articulos' => $articulos->total(),
                'valor_centavos' => $verCostos ? $this->valorTotal($consulta) : null,
            ],
            'almacenes' => Almacen::query()
                ->where(fn (Builder $q) => $q->where('activo', true)->orWhereHas('existencias', fn (Builder $e) => $e->where('cantidad', '!=', 0)))
                ->orderByDesc('es_predeterminado')->orderBy('nombre')
                ->get(['id', 'nombre', 'clave'])
                ->map(fn (Almacen $a): array => ['id' => $a->id, 'nombre' => $a->nombre, 'clave' => $a->clave]),
            'filtros' => [
                'buscar' => $filtros['buscar'] ?? '',
                'almacen' => (string) ($filtros['almacen'] ?? ''),
                'tipo' => $filtros['tipo'] ?? '',
                'bajo_minimo' => $filtros['bajo_minimo'] ?? '',
            ],
            'tipos' => TipoArticuloInventario::opciones(),
            'puedeVerCostos' => $verCostos,
        ]);
    }

    /**
     * @param  array{buscar?: string|null, almacen?: int|string|null, tipo?: string|null, bajo_minimo?: string|null}  $filtros
     * @return Builder<ArticuloInventario>
     */
    private function consulta(array $filtros, ?int $almacenId): Builder
    {
        return ArticuloInventario::query()
            ->vigentes()
            ->select('articulos_inventario.*')
            ->addSelect([
                'existencia_total' => Existencia::query()->selectRaw('coalesce(sum(cantidad), 0)')
                    ->whereColumn('existencias.articulo_inventario_id', 'articulos_inventario.id'),
                'existencia_filtrada' => Existencia::query()->selectRaw('coalesce(sum(cantidad), 0)')
                    ->whereColumn('existencias.articulo_inventario_id', 'articulos_inventario.id')
                    ->when($almacenId, fn (Builder $q, int $id) => $q->where('existencias.almacen_id', $id)),
            ])
            ->when($filtros['buscar'] ?? null, fn (Builder $q, string $buscar) => $q->buscar($buscar))
            ->when($filtros['tipo'] ?? null, fn (Builder $q, string $tipo) => $q->where('tipo', $tipo))
            ->when($filtros['bajo_minimo'] ?? null, fn (Builder $q) => $q->bajoMinimo())
            ->when($almacenId, fn (Builder $q, int $id) => $q->whereHas('existencias', fn (Builder $e) => $e->where('almacen_id', $id)));
    }

    /**
     * Valor total del conjunto filtrado (no solo de la página): Σ redondeo(existencia × costo promedio) por artículo.
     *
     * @param  Builder<ArticuloInventario>  $consulta
     */
    private function valorTotal(Builder $consulta): int
    {
        $total = 0;

        foreach ((clone $consulta)->toBase()->cursor() as $fila) {
            $existencia = Decimal::normalizar((string) ($fila->existencia_filtrada ?? '0'));
            $costo = Decimal::normalizar((string) ($fila->costo_promedio ?? '0'), Decimal::ESCALA_COSTO);
            $total += Decimal::importeCentavos($existencia, $costo);
        }

        return $total;
    }
}
