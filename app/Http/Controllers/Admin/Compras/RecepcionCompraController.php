<?php

namespace App\Http\Controllers\Admin\Compras;

use App\Actions\Compras\RegistrarRecepcionCompra;
use App\Actions\Inventario\ConsultarArticulos;
use App\Enums\EstadoOrdenCompra;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Compras\RegistrarRecepcionCompraRequest;
use App\Models\Almacen;
use App\Models\LineaOrdenCompra;
use App\Models\LineaRecepcionCompra;
use App\Models\OrdenCompra;
use App\Models\Proveedor;
use App\Models\RecepcionCompra;
use App\Models\User;
use App\Support\Decimal;
use App\Support\Formato;
use App\Support\Permisos\VisibilidadPreciosCompra;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Recepciones de mercancía de órdenes enviadas o parcialmente recibidas, mediante `RegistrarRecepcionCompra`.
 *
 * Idempotencia: cada formulario lleva una clave UUID. Bajo un candado de caché se recuerda (24 h) qué recepción
 * produjo esa clave, de modo que un doble envío redirige a la recepción ya registrada en lugar de duplicarla.
 */
class RecepcionCompraController extends Controller
{
    /**
     * Listado global de recepciones. No incluye costos: el importe se consulta en el detalle.
     */
    public function index(Request $request): Response
    {
        abort_unless(Gate::any(['compras.ordenes.consultar', 'compras.recepciones.registrar']), 403);

        $filtros = $request->validate([
            'buscar' => ['nullable', 'string', 'max:60'],
            'almacen' => ['nullable', 'integer'],
            'proveedor' => ['nullable', 'integer'],
            'desde' => ['nullable', 'date_format:Y-m-d'],
            'hasta' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:desde'],
        ]);

        $recepciones = RecepcionCompra::query()
            ->with([
                'ordenCompra:id,folio,proveedor_id',
                'ordenCompra.proveedor' => fn ($q) => $q->withTrashed()->select(['id', 'nombre_comercial']),
                'almacen:id,nombre',
                'receptor:id,name',
            ])
            ->withCount('lineas')
            ->when($filtros['buscar'] ?? null, function (Builder $q, string $buscar): void {
                $termino = '%'.mb_strtoupper($buscar).'%';
                $q->where(fn (Builder $sub) => $sub->where('folio', 'like', $termino)
                    ->orWhereHas('ordenCompra', fn (Builder $orden) => $orden->where('folio', 'like', $termino)));
            })
            ->when($filtros['almacen'] ?? null, fn (Builder $q, int|string $id) => $q->where('almacen_id', $id))
            ->when($filtros['proveedor'] ?? null, fn (Builder $q, int|string $id) => $q->whereHas('ordenCompra', fn (Builder $orden) => $orden->where('proveedor_id', $id)))
            ->when($filtros['desde'] ?? null, fn (Builder $q, string $desde) => $q->whereDate('fecha', '>=', $desde))
            ->when($filtros['hasta'] ?? null, fn (Builder $q, string $hasta) => $q->whereDate('fecha', '<=', $hasta))
            ->orderByDesc('fecha')
            ->orderByDesc('id')
            ->paginate(25)
            ->withQueryString()
            ->through(fn (RecepcionCompra $recepcion): array => [
                'id' => $recepcion->id,
                'folio' => $recepcion->folio,
                'fecha' => $recepcion->fecha->format('d/m/Y'),
                'orden_id' => $recepcion->orden_compra_id,
                'orden_folio' => $recepcion->ordenCompra->folio ?? '—',
                'proveedor' => $recepcion->ordenCompra?->proveedor->nombre_comercial ?? '—',
                'almacen' => $recepcion->almacen->nombre ?? '—',
                'receptor' => $recepcion->receptor?->name,
                'lineas' => $recepcion->lineas_count,
            ]);

        return Inertia::render('admin/compras/recepciones/Index', [
            'recepciones' => $recepciones,
            'filtros' => [
                'buscar' => $filtros['buscar'] ?? '',
                'almacen' => (string) ($filtros['almacen'] ?? ''),
                'proveedor' => (string) ($filtros['proveedor'] ?? ''),
                'desde' => $filtros['desde'] ?? '',
                'hasta' => $filtros['hasta'] ?? '',
            ],
            'almacenes' => Almacen::query()->orderBy('nombre')->get(['id', 'nombre'])
                ->map(fn (Almacen $almacen): array => ['valor' => (string) $almacen->id, 'etiqueta' => $almacen->nombre])->all(),
            'proveedores' => Proveedor::query()->withTrashed()->orderBy('nombre_comercial')->get(['id', 'nombre_comercial'])
                ->map(fn (Proveedor $proveedor): array => ['valor' => (string) $proveedor->id, 'etiqueta' => $proveedor->nombre_comercial])->all(),
            'puedeVerOrden' => $request->user()?->can('compras.ordenes.consultar') ?? false,
        ]);
    }

    public function create(Request $request, OrdenCompra $orden, ConsultarArticulos $consulta): Response|RedirectResponse
    {
        Gate::authorize('compras.recepciones.registrar');
        $verPrecios = VisibilidadPreciosCompra::preciosOrden($request->user());

        if (! in_array($orden->estado, [EstadoOrdenCompra::Enviada, EstadoOrdenCompra::RecibidaParcial], true)) {
            Inertia::flash('toast', ['type' => 'error', 'message' => 'Solo se reciben órdenes enviadas o parcialmente recibidas.']);

            return to_route('admin.compras.ordenes.show', $orden);
        }

        $orden->load([
            'proveedor' => fn ($q) => $q->withTrashed(),
            'lineas.articulo.material:id,articulo_inventario_id,nombre,sku',
            'lineas.articulo.variante:id,articulo_inventario_id,producto_id,nombre,sku',
            'lineas.articulo.unidadMedida:id,clave',
        ]);

        return Inertia::render('admin/compras/recepciones/Crear', [
            'orden' => [
                'id' => $orden->id,
                'folio' => $orden->folio,
                'proveedor' => $orden->proveedor->nombre_comercial ?? '—',
                'almacen_id' => $orden->almacen_id,
                'estado_etiqueta' => $orden->estado->etiqueta(),
            ],
            'lineas' => $orden->lineas->map(fn (LineaOrdenCompra $linea): array => [
                'id' => $linea->id,
                'descripcion' => $linea->descripcion,
                'sku' => $linea->articulo?->skuVisible(),
                'unidad' => $linea->articulo?->unidadMedida->clave,
                'cantidad' => $linea->cantidad,
                'cantidad_recibida' => $linea->cantidad_recibida,
                'pendiente' => Decimal::restar(Decimal::normalizar($linea->cantidad), Decimal::normalizar($linea->cantidad_recibida)),
                'costo_unitario' => $verPrecios ? $linea->costo_unitario : null,
                'controla_lotes' => $linea->articulo->controla_lotes ?? false,
            ]),
            'verPrecios' => $verPrecios,
            'almacenes' => $consulta->almacenesActivos(),
            'ubicaciones' => $consulta->ubicacionesPorAlmacen(),
            'fechaHoy' => CarbonImmutable::now(Formato::zonaHoraria())->toDateString(),
        ]);
    }

    public function store(RegistrarRecepcionCompraRequest $request, OrdenCompra $orden, RegistrarRecepcionCompra $registrar): RedirectResponse
    {
        /** @var User $usuario */
        $usuario = $request->user();
        $clave = 'compras:recepcion:'.$request->string('clave_idempotencia')->toString();

        /** @var array{0: int, 1: bool} $resultado */
        $resultado = Cache::lock("{$clave}:candado", 30)->block(10, function () use ($request, $orden, $registrar, $usuario, $clave): array {
            $existente = Cache::get($clave);

            if (is_int($existente)) {
                return [$existente, false];
            }

            $recepcion = $registrar->ejecutar(
                $orden,
                $request->lineasRecepcion(),
                Almacen::query()->findOrFail($request->integer('almacen_id')),
                $request->string('fecha')->toString(),
                $usuario,
                $request->filled('notas') ? $request->string('notas')->trim()->toString() : null,
            );

            Cache::put($clave, $recepcion->id, now()->addDay());

            return [$recepcion->id, true];
        });

        [$recepcionId, $nueva] = $resultado;

        Inertia::flash('toast', ['type' => 'success', 'message' => $nueva
            ? 'Recepción registrada; las existencias se actualizaron.'
            : 'Esta recepción ya se había registrado; no se duplicó.']);

        return to_route('admin.compras.recepciones.show', $recepcionId);
    }

    public function show(Request $request, RecepcionCompra $recepcion): Response
    {
        abort_unless(Gate::any(['compras.ordenes.consultar', 'compras.recepciones.registrar']), 403);

        $recepcion->load([
            'ordenCompra' => fn ($q) => $q->with(['proveedor' => fn ($p) => $p->withTrashed()]),
            'almacen:id,nombre',
            'receptor:id,name',
            'lineas.lineaOrden.articulo.material:id,articulo_inventario_id,nombre,sku',
            'lineas.lineaOrden.articulo.variante:id,articulo_inventario_id,producto_id,nombre,sku',
            'lineas.lineaOrden.articulo.unidadMedida:id,clave',
        ]);

        $verPrecios = VisibilidadPreciosCompra::preciosOrden($request->user());
        $total = 0;
        $lineas = $recepcion->lineas->map(function (LineaRecepcionCompra $linea) use (&$total, $verPrecios): array {
            $importe = Decimal::importeCentavos(Decimal::normalizar($linea->cantidad), Decimal::normalizar($linea->costo_unitario, Decimal::ESCALA_COSTO));
            $total += $importe;
            $articulo = $linea->lineaOrden?->articulo;

            return [
                'id' => $linea->id,
                'descripcion' => $linea->lineaOrden->descripcion ?? '—',
                'material_id' => $articulo?->material?->id,
                'sku' => $articulo?->skuVisible(),
                'unidad' => $articulo?->unidadMedida->clave,
                'cantidad' => $linea->cantidad,
                'costo_unitario' => $verPrecios ? $linea->costo_unitario : null,
                'costo_orden' => $verPrecios ? $linea->lineaOrden?->costo_unitario : null,
                'importe_centavos' => $verPrecios ? $importe : null,
            ];
        });

        return Inertia::render('admin/compras/recepciones/Detalle', [
            'recepcion' => [
                'id' => $recepcion->id,
                'folio' => $recepcion->folio,
                'fecha' => $recepcion->fecha->format('d/m/Y'),
                'almacen' => $recepcion->almacen->nombre ?? '—',
                'receptor' => $recepcion->receptor?->name,
                'notas' => $recepcion->notas,
                'registrada' => Formato::fechaHora($recepcion->created_at),
                'orden_id' => $recepcion->orden_compra_id,
                'orden_folio' => $recepcion->ordenCompra->folio ?? '—',
                'proveedor' => $recepcion->ordenCompra?->proveedor->nombre_comercial ?? '—',
                'importe_centavos' => $verPrecios ? $total : null,
            ],
            'verPrecios' => $verPrecios,
            'lineas' => $lineas,
            'puedeVerOrden' => $request->user()?->can('compras.ordenes.consultar') ?? false,
        ]);
    }
}
