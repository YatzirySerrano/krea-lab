<?php

namespace App\Http\Controllers\Admin\Inventario;

use App\Enums\TipoMovimientoInventario;
use App\Http\Controllers\Controller;
use App\Models\Almacen;
use App\Models\ArticuloInventario;
use App\Models\LineaRecepcionCompra;
use App\Models\MovimientoInventario;
use App\Support\Formato;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Bitácora global de movimientos de inventario. Las fechas del filtro se interpretan en la zona comercial.
 */
class MovimientoController extends Controller
{
    public function index(Request $request): Response
    {
        Gate::authorize('inventario.existencias.consultar');

        $filtros = $request->validate([
            'buscar' => ['nullable', 'string', 'max:100'],
            'tipo' => ['nullable', Rule::enum(TipoMovimientoInventario::class)],
            'almacen' => ['nullable', 'integer'],
            'articulo' => ['nullable', 'integer'],
            'desde' => ['nullable', 'date_format:Y-m-d'],
            'hasta' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:desde'],
        ]);

        $usuario = $request->user();
        $verCostos = $usuario?->can('inventario.costos.consultar') ?? false;
        $zona = Formato::zonaHoraria();

        $movimientos = MovimientoInventario::query()
            ->with([
                'almacen:id,nombre',
                'usuario:id,name',
                'articulo.material:id,articulo_inventario_id,nombre,sku',
                'articulo.variante:id,articulo_inventario_id,producto_id,nombre,sku',
                'articulo.variante.producto:id,nombre',
                'articulo.unidadMedida:id,clave',
                'origen' => fn (MorphTo $origen) => $origen->morphWith([LineaRecepcionCompra::class => ['recepcion:id,folio']]),
            ])
            ->when($filtros['tipo'] ?? null, fn (Builder $q, string $tipo) => $q->where('tipo', $tipo))
            ->when($filtros['almacen'] ?? null, fn (Builder $q, int|string $id) => $q->where('almacen_id', $id))
            ->when($filtros['articulo'] ?? null, fn (Builder $q, int|string $id) => $q->where('articulo_inventario_id', $id))
            ->when($filtros['buscar'] ?? null, fn (Builder $q, string $buscar) => $q->whereHas('articulo', fn (Builder $a) => $a->buscar($buscar)))
            ->when($filtros['desde'] ?? null, fn (Builder $q, string $desde) => $q->where('created_at', '>=', CarbonImmutable::parse($desde, $zona)->startOfDay()->utc()))
            ->when($filtros['hasta'] ?? null, fn (Builder $q, string $hasta) => $q->where('created_at', '<=', CarbonImmutable::parse($hasta, $zona)->endOfDay()->utc()))
            ->orderByDesc('id')
            ->paginate(50)
            ->withQueryString()
            ->through(function (MovimientoInventario $movimiento) use ($verCostos): array {
                $articulo = $movimiento->articulo;
                $origen = $movimiento->origen;

                return [
                    'id' => $movimiento->id,
                    'fecha' => Formato::fechaHora($movimiento->created_at),
                    'tipo' => $movimiento->tipo->value,
                    'tipo_etiqueta' => $movimiento->tipo->etiqueta(),
                    'es_entrada' => $movimiento->tipo->esEntrada(),
                    'articulo_id' => $movimiento->articulo_inventario_id,
                    'material_id' => $articulo?->material?->id,
                    'articulo' => $articulo?->nombreVisible() ?? '—',
                    'sku' => $articulo?->skuVisible(),
                    'unidad' => $articulo?->unidadMedida->clave,
                    'almacen' => $movimiento->almacen->nombre ?? '—',
                    'cantidad' => $movimiento->cantidad,
                    'saldo' => $movimiento->saldo_resultante,
                    'motivo' => $movimiento->motivo,
                    'usuario' => $movimiento->usuario?->name,
                    'recepcion' => $origen instanceof LineaRecepcionCompra && $origen->recepcion !== null
                        ? ['id' => $origen->recepcion->id, 'folio' => $origen->recepcion->folio]
                        : null,
                    'costo_unitario' => $verCostos ? $movimiento->costo_unitario : null,
                    'costo_total_centavos' => $verCostos ? $movimiento->costo_total_centavos : null,
                ];
            });

        $articuloFiltrado = isset($filtros['articulo'])
            ? ArticuloInventario::query()->with(['material', 'variante.producto'])->whereKey((int) $filtros['articulo'])->first()
            : null;

        return Inertia::render('admin/inventario/movimientos/Index', [
            'movimientos' => $movimientos,
            'filtros' => [
                'buscar' => $filtros['buscar'] ?? '',
                'tipo' => $filtros['tipo'] ?? '',
                'almacen' => (string) ($filtros['almacen'] ?? ''),
                'articulo' => (string) ($filtros['articulo'] ?? ''),
                'desde' => $filtros['desde'] ?? '',
                'hasta' => $filtros['hasta'] ?? '',
            ],
            'articuloFiltrado' => $articuloFiltrado === null ? null : [
                'id' => $articuloFiltrado->id,
                'nombre' => $articuloFiltrado->nombreVisible(),
            ],
            'tipos' => TipoMovimientoInventario::opciones(),
            'almacenes' => Almacen::query()->orderBy('nombre')->get(['id', 'nombre'])
                ->map(fn (Almacen $a): array => ['valor' => (string) $a->id, 'etiqueta' => $a->nombre]),
            'permisos' => [
                'ajustar' => $usuario?->can('inventario.movimientos.ajustar') ?? false,
                'transferir' => $usuario?->can('inventario.movimientos.transferir') ?? false,
                'verCostos' => $verCostos,
            ],
        ]);
    }
}
