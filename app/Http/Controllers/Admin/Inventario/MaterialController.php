<?php

namespace App\Http\Controllers\Admin\Inventario;

use App\Actions\Inventario\GestionarMateriales;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Inventario\GuardarMaterialRequest;
use App\Models\Almacen;
use App\Models\ArticuloInventario;
use App\Models\CategoriaMaterial;
use App\Models\Existencia;
use App\Models\LineaRecepcionCompra;
use App\Models\LoteInventario;
use App\Models\Material;
use App\Models\MovimientoInventario;
use App\Models\Proveedor;
use App\Models\UnidadMedida;
use App\Support\Decimal;
use App\Support\Formato;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Materiales e insumos con su artículo de inventario, existencias por almacén y kárdex.
 * Los costos solo se envían con `inventario.costos.consultar`.
 */
class MaterialController extends Controller
{
    public function __construct(private readonly GestionarMateriales $materiales) {}

    public function index(Request $request): Response
    {
        Gate::authorize('inventario.materiales.consultar');

        $filtros = $request->validate([
            'buscar' => ['nullable', 'string', 'max:100'],
            'categoria' => ['nullable', 'integer'],
            'bajo_minimo' => ['nullable', 'in:1'],
            'estado' => ['nullable', 'in:activos,inactivos'],
        ]);

        $verCostos = $request->user()?->can('inventario.costos.consultar') ?? false;

        $materiales = Material::query()
            ->with(['categoria:id,nombre', 'articulo.unidadMedida:id,clave,decimales'])
            ->addSelect(['existencia_total' => Existencia::query()
                ->selectRaw('coalesce(sum(cantidad), 0)')
                ->whereColumn('existencias.articulo_inventario_id', 'materiales.articulo_inventario_id')])
            ->when($filtros['buscar'] ?? null, fn (Builder $q, string $buscar) => $q->where(
                fn (Builder $q) => $q->where('nombre', 'like', "%{$buscar}%")->orWhere('sku', 'like', "%{$buscar}%")->orWhere('marca', 'like', "%{$buscar}%"),
            ))
            ->when($filtros['categoria'] ?? null, fn (Builder $q, int|string $categoria) => $q->where('categoria_material_id', $categoria))
            ->when($filtros['bajo_minimo'] ?? null, fn (Builder $q) => $q->whereHas('articulo', fn (Builder $a) => $a->bajoMinimo()))
            ->when($filtros['estado'] ?? null, fn (Builder $q, string $estado) => $q->whereHas(
                'articulo', fn (Builder $a) => $a->where('activo', $estado === 'activos'),
            ))
            ->orderBy('nombre')
            ->paginate(25)
            ->withQueryString()
            ->through(function (Material $material) use ($verCostos): array {
                $articulo = $material->articulo;
                $existencia = Decimal::normalizar((string) ($material->getAttribute('existencia_total') ?? '0'));
                $minimo = $articulo?->stock_minimo;

                return [
                    'id' => $material->id,
                    'nombre' => $material->nombre,
                    'sku' => $material->sku,
                    'marca' => $material->marca,
                    'categoria' => $material->categoria?->nombre,
                    'unidad' => $articulo?->unidadMedida->clave,
                    'existencia' => $existencia,
                    'stock_minimo' => $minimo,
                    'bajo_minimo' => $minimo !== null && Decimal::comparar($existencia, Decimal::normalizar($minimo)) < 0,
                    'activo' => $articulo->activo ?? false,
                    'costo_promedio' => $verCostos ? $articulo?->costo_promedio : null,
                ];
            });

        return Inertia::render('admin/inventario/materiales/Index', [
            'materiales' => $materiales,
            'filtros' => [
                'buscar' => $filtros['buscar'] ?? '',
                'categoria' => (string) ($filtros['categoria'] ?? ''),
                'bajo_minimo' => $filtros['bajo_minimo'] ?? '',
                'estado' => $filtros['estado'] ?? '',
            ],
            'categorias' => CategoriaMaterial::query()->orderBy('nombre')->get(['id', 'nombre'])
                ->map(fn (CategoriaMaterial $c): array => ['valor' => (string) $c->id, 'etiqueta' => $c->nombre]),
            'puedeGestionar' => $request->user()?->can('inventario.materiales.gestionar') ?? false,
            'puedeVerCostos' => $verCostos,
        ]);
    }

    public function create(): Response
    {
        Gate::authorize('inventario.materiales.gestionar');

        return Inertia::render('admin/inventario/materiales/Formulario', [
            'material' => null,
            ...$this->opcionesFormulario(null),
        ]);
    }

    public function store(GuardarMaterialRequest $request): RedirectResponse
    {
        /** @var array{nombre: string, sku: string, categoria_material_id?: int|null, marca?: string|null, color?: string|null, descripcion?: string|null, unidad_medida_id: int, stock_minimo?: string|null, stock_maximo?: string|null, permite_negativo?: bool, controla_lotes?: bool, activo?: bool} $datos */
        $datos = $request->validated();
        $material = $this->materiales->crear($datos);

        Inertia::flash('toast', ['type' => 'success', 'message' => "Material «{$material->nombre}» creado."]);

        return to_route('admin.inventario.materiales.show', $material);
    }

    public function show(Request $request, Material $material): Response
    {
        Gate::authorize('inventario.materiales.consultar');

        $usuario = $request->user();
        $verCostos = $usuario?->can('inventario.costos.consultar') ?? false;
        $verMovimientos = $usuario?->can('inventario.existencias.consultar') ?? false;
        $verCompras = $usuario?->can('compras.proveedores.consultar') ?? false;

        $material->load(['categoria:id,nombre', 'articulo.unidadMedida']);
        /** @var ArticuloInventario $articulo */
        $articulo = $material->articulo;

        $filtroAlmacen = $request->validate(['almacen' => ['nullable', 'integer']])['almacen'] ?? null;

        $existencias = $articulo->existencias()->with(['almacen:id,nombre,clave,activo', 'ubicacion:id,codigo,nombre', 'lote:id,codigo,fecha_caducidad'])->get()
            ->sortBy(fn (Existencia $e): string => ($e->almacen->nombre ?? '').'|'.($e->ubicacion->codigo ?? '').'|'.($e->lote->codigo ?? ''))
            ->values()
            ->map(fn (Existencia $e): array => [
                'almacen_id' => $e->almacen_id,
                'almacen' => $e->almacen->nombre ?? '—',
                'almacen_activo' => $e->almacen->activo ?? false,
                'ubicacion' => $e->ubicacion?->codigo,
                'lote' => $e->lote?->codigo,
                'caducidad' => $e->lote?->fecha_caducidad?->format('d/m/Y'),
                'cantidad' => $e->cantidad,
                'reservada' => $e->cantidad_reservada,
                'valor_centavos' => $verCostos ? Decimal::importeCentavos($e->cantidad, $articulo->costo_promedio) : null,
            ]);

        $total = Decimal::normalizar((string) $articulo->existencias()->sum('cantidad'));

        return Inertia::render('admin/inventario/materiales/Detalle', [
            'material' => [
                'id' => $material->id,
                'nombre' => $material->nombre,
                'sku' => $material->sku,
                'marca' => $material->marca,
                'color' => $material->color,
                'descripcion' => $material->descripcion,
                'categoria' => $material->categoria?->nombre,
                'articulo_inventario_id' => $articulo->id,
                'unidad' => $articulo->unidadMedida->nombre,
                'unidad_clave' => $articulo->unidadMedida->clave,
                'stock_minimo' => $articulo->stock_minimo,
                'stock_maximo' => $articulo->stock_maximo,
                'permite_negativo' => $articulo->permite_negativo,
                'controla_lotes' => $articulo->controla_lotes,
                'activo' => $articulo->activo,
                'existencia_total' => $total,
                'bajo_minimo' => $articulo->stock_minimo !== null && Decimal::comparar($total, Decimal::normalizar($articulo->stock_minimo)) < 0,
                'costo_promedio' => $verCostos ? $articulo->costo_promedio : null,
                'valor_total_centavos' => $verCostos ? Decimal::importeCentavos($total, $articulo->costo_promedio) : null,
            ],
            'existencias' => $existencias,
            'lotes' => $articulo->controla_lotes ? $articulo->lotes()
                ->withSum('existencias as existencia', 'cantidad')
                ->orderByRaw('fecha_caducidad is null')->orderBy('fecha_caducidad')->orderBy('codigo')
                ->get()
                ->map(fn (LoteInventario $lote): array => [
                    'id' => $lote->id,
                    'codigo' => $lote->codigo,
                    'fecha_fabricacion' => $lote->fecha_fabricacion?->toDateString(),
                    'fecha_caducidad' => $lote->fecha_caducidad?->toDateString(),
                    'notas' => $lote->notas,
                    'existencia' => Decimal::normalizar((string) ($lote->getAttribute('existencia') ?? '0')),
                ])->values() : [],
            'kardex' => $verMovimientos ? $this->kardex($articulo, is_numeric($filtroAlmacen) ? (int) $filtroAlmacen : null, $verCostos) : null,
            'filtroAlmacen' => (string) ($filtroAlmacen ?? ''),
            'almacenes' => Almacen::query()->orderBy('nombre')->get(['id', 'nombre'])
                ->map(fn (Almacen $a): array => ['valor' => (string) $a->id, 'etiqueta' => $a->nombre]),
            'proveedores' => $verCompras ? $articulo->proveedores()->orderBy('nombre_comercial')->get()
                ->map(fn (Proveedor $p): array => [
                    'id' => $p->id,
                    'nombre' => $p->nombre_comercial,
                    'sku_proveedor' => $p->getRelationValue('pivot')?->getAttribute('sku_proveedor'),
                    'costo_referencia' => $p->getRelationValue('pivot')?->getAttribute('costo_referencia'),
                    'dias_entrega' => $p->getRelationValue('pivot')?->getAttribute('dias_entrega'),
                    'es_preferido' => (bool) $p->getRelationValue('pivot')?->getAttribute('es_preferido'),
                ]) : null,
            'historialCostos' => $verCompras ? LineaRecepcionCompra::query()->historialCostos(null, $articulo->id)->limit(20)->get()
                ->map(fn (LineaRecepcionCompra $l): array => [
                    'id' => $l->id,
                    'fecha' => $this->fecha($l->getAttribute('fecha')),
                    'orden_id' => (int) $l->getAttribute('orden_id'),
                    'orden_folio' => (string) $l->getAttribute('orden_folio'),
                    'recepcion_id' => (int) $l->getAttribute('recepcion_id'),
                    'recepcion_folio' => (string) $l->getAttribute('recepcion_folio'),
                    'proveedor_id' => (int) $l->getAttribute('proveedor_id'),
                    'proveedor' => (string) $l->getAttribute('proveedor_nombre'),
                    'cantidad' => $l->cantidad,
                    'costo_unitario' => $l->costo_unitario,
                ]) : null,
            'permisos' => [
                'gestionar' => $usuario?->can('inventario.materiales.gestionar') ?? false,
                'ajustar' => $usuario?->can('inventario.movimientos.ajustar') ?? false,
                'transferir' => $usuario?->can('inventario.movimientos.transferir') ?? false,
                'gestionarLotes' => $usuario?->can('inventario.lotes.gestionar') ?? false,
                'verCostos' => $verCostos,
            ],
        ]);
    }

    public function edit(Material $material): Response
    {
        Gate::authorize('inventario.materiales.gestionar');

        $material->load('articulo');
        /** @var ArticuloInventario $articulo */
        $articulo = $material->articulo;

        return Inertia::render('admin/inventario/materiales/Formulario', [
            'material' => [
                'id' => $material->id,
                'nombre' => $material->nombre,
                'sku' => $material->sku,
                'categoria_material_id' => $material->categoria_material_id,
                'marca' => $material->marca,
                'color' => $material->color,
                'descripcion' => $material->descripcion,
                'unidad_medida_id' => $articulo->unidad_medida_id,
                'stock_minimo' => $articulo->stock_minimo,
                'stock_maximo' => $articulo->stock_maximo,
                'permite_negativo' => $articulo->permite_negativo,
                'controla_lotes' => $articulo->controla_lotes,
                'activo' => $articulo->activo,
                'tiene_movimientos' => $articulo->movimientos()->exists(),
            ],
            ...$this->opcionesFormulario($articulo),
        ]);
    }

    public function update(GuardarMaterialRequest $request, Material $material): RedirectResponse
    {
        /** @var array{nombre: string, sku: string, categoria_material_id?: int|null, marca?: string|null, color?: string|null, descripcion?: string|null, unidad_medida_id: int, stock_minimo?: string|null, stock_maximo?: string|null, permite_negativo?: bool, controla_lotes?: bool, activo?: bool} $datos */
        $datos = $request->validated();
        $this->materiales->actualizar($material, $datos);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Material actualizado.']);

        return to_route('admin.inventario.materiales.show', $material);
    }

    public function destroy(Material $material): RedirectResponse
    {
        Gate::authorize('inventario.materiales.gestionar');

        $eliminado = $this->materiales->eliminar($material);

        Inertia::flash('toast', ['type' => 'success', 'message' => $eliminado
            ? "Material «{$material->nombre}» eliminado."
            : 'El material tiene movimientos, existencias o compras: se desactivó en lugar de eliminarse.']);

        return $eliminado ? to_route('admin.inventario.materiales.index') : to_route('admin.inventario.materiales.show', $material);
    }

    /**
     * Kárdex paginado (más reciente primero) con saldo del almacén y saldo total acumulado del artículo.
     *
     * @return array<string, mixed>
     */
    private function kardex(ArticuloInventario $articulo, ?int $almacenId, bool $verCostos): array
    {
        $paginador = MovimientoInventario::query()
            ->with(['almacen:id,nombre', 'usuario:id,name', 'ubicacion:id,codigo', 'lote:id,codigo'])
            ->where('articulo_inventario_id', $articulo->id)
            ->when($almacenId, fn (Builder $q, int $id) => $q->where('almacen_id', $id))
            ->orderByDesc('id')
            ->paginate(25, pageName: 'pagina_kardex')
            ->withQueryString();

        /** @var MovimientoInventario|null $primero */
        $primero = $paginador->getCollection()->first();
        $saldo = $primero === null ? '0' : Decimal::normalizar((string) MovimientoInventario::query()
            ->where('articulo_inventario_id', $articulo->id)
            ->when($almacenId, fn (Builder $q, int $id) => $q->where('almacen_id', $id))
            ->where('id', '<=', $primero->id)
            ->sum('cantidad'));

        $filas = [];

        foreach ($paginador->getCollection() as $movimiento) {
            /** @var MovimientoInventario $movimiento */
            $filas[] = [
                'id' => $movimiento->id,
                'fecha' => Formato::fechaHora($movimiento->created_at),
                'tipo' => $movimiento->tipo->value,
                'tipo_etiqueta' => $movimiento->tipo->etiqueta(),
                'almacen' => $movimiento->almacen->nombre ?? '—',
                'ubicacion' => $movimiento->ubicacion?->codigo,
                'lote' => $movimiento->lote?->codigo,
                'cantidad' => $movimiento->cantidad,
                'saldo_almacen' => $movimiento->saldo_resultante,
                'saldo_total' => $saldo,
                'motivo' => $movimiento->motivo,
                'usuario' => $movimiento->usuario?->name,
                'costo_unitario' => $verCostos ? $movimiento->costo_unitario : null,
                'costo_total_centavos' => $verCostos ? $movimiento->costo_total_centavos : null,
                'costo_promedio_resultante' => $verCostos ? $movimiento->costo_promedio_resultante : null,
            ];
            $saldo = Decimal::restar($saldo, Decimal::normalizar($movimiento->cantidad));
        }

        $datos = $paginador->toArray();
        $datos['data'] = $filas;

        return $datos;
    }

    /**
     * @return array{unidades: list<array{valor: string, etiqueta: string}>, categorias: list<array{valor: string, etiqueta: string}>}
     */
    private function opcionesFormulario(?ArticuloInventario $articulo): array
    {
        return [
            'unidades' => array_values(UnidadMedida::query()
                ->where(fn (Builder $q) => $q->where('activo', true)->when($articulo, fn (Builder $q, ArticuloInventario $a) => $q->orWhere('id', $a->unidad_medida_id)))
                ->orderBy('magnitud')->orderBy('factor_base')
                ->get()
                ->map(fn (UnidadMedida $u): array => ['valor' => (string) $u->id, 'etiqueta' => "{$u->nombre} ({$u->clave})"])
                ->all()),
            'categorias' => array_values(CategoriaMaterial::query()->where('activo', true)->orderBy('nombre')->get()
                ->map(fn (CategoriaMaterial $c): array => ['valor' => (string) $c->id, 'etiqueta' => $c->nombre])
                ->all()),
        ];
    }

    private function fecha(mixed $valor): ?string
    {
        return is_string($valor) && $valor !== '' ? Carbon::parse($valor)->format('d/m/Y') : null;
    }
}
