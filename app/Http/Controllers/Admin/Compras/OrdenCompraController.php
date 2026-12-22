<?php

namespace App\Http\Controllers\Admin\Compras;

use App\Actions\Compras\GestionarOrdenesCompra;
use App\Actions\Inventario\ConsultarArticulos;
use App\Enums\EstadoOrdenCompra;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Compras\CancelarOrdenCompraRequest;
use App\Http\Requests\Admin\Compras\GuardarOrdenCompraRequest;
use App\Models\Impuesto;
use App\Models\LineaOrdenCompra;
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
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Órdenes de compra: compromiso con el proveedor, no egreso (docs/FINANCIAL_RULES.md §2.2).
 * Totales calculados en el servidor por `GestionarOrdenesCompra`.
 */
class OrdenCompraController extends Controller
{
    public function __construct(private readonly GestionarOrdenesCompra $ordenes) {}

    public function index(Request $request): Response
    {
        Gate::authorize('compras.ordenes.consultar');

        $verPrecios = VisibilidadPreciosCompra::preciosOrden($request->user());
        $filtros = $request->validate([
            'buscar' => ['nullable', 'string', 'max:60'],
            'estado' => ['nullable', Rule::enum(EstadoOrdenCompra::class)],
            'proveedor' => ['nullable', 'integer'],
            'desde' => ['nullable', 'date_format:Y-m-d'],
            'hasta' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:desde'],
        ]);

        $ordenes = OrdenCompra::query()
            ->with(['proveedor' => fn ($q) => $q->withTrashed()->select(['id', 'nombre_comercial']), 'almacen:id,nombre'])
            ->when($filtros['buscar'] ?? null, fn (Builder $q, string $buscar) => $q->where('folio', 'like', '%'.mb_strtoupper($buscar).'%'))
            ->when($filtros['estado'] ?? null, fn (Builder $q, string $estado) => $q->where('estado', $estado))
            ->when($filtros['proveedor'] ?? null, fn (Builder $q, int|string $id) => $q->where('proveedor_id', $id))
            ->when($filtros['desde'] ?? null, fn (Builder $q, string $desde) => $q->whereDate('fecha_emision', '>=', $desde))
            ->when($filtros['hasta'] ?? null, fn (Builder $q, string $hasta) => $q->whereDate('fecha_emision', '<=', $hasta))
            ->orderByDesc('fecha_emision')
            ->orderByDesc('id')
            ->paginate(25)
            ->withQueryString()
            ->through(fn (OrdenCompra $orden): array => [
                'total_centavos' => $verPrecios ? $orden->total_centavos : null,
                'id' => $orden->id,
                'folio' => $orden->folio,
                'proveedor' => $orden->proveedor->nombre_comercial ?? '—',
                'almacen' => $orden->almacen->nombre ?? '—',
                'estado' => $orden->estado->value,
                'estado_etiqueta' => $orden->estado->etiqueta(),
                'fecha_emision' => $orden->fecha_emision->format('d/m/Y'),
                'fecha_esperada' => $orden->fecha_esperada?->format('d/m/Y'),
            ]);

        return Inertia::render('admin/compras/ordenes/Index', [
            'verPrecios' => $verPrecios,
            'ordenes' => $ordenes,
            'filtros' => [
                'buscar' => $filtros['buscar'] ?? '',
                'estado' => $filtros['estado'] ?? '',
                'proveedor' => (string) ($filtros['proveedor'] ?? ''),
                'desde' => $filtros['desde'] ?? '',
                'hasta' => $filtros['hasta'] ?? '',
            ],
            'estados' => EstadoOrdenCompra::opciones(),
            'proveedores' => Proveedor::query()->withTrashed()->orderBy('nombre_comercial')->get(['id', 'nombre_comercial'])
                ->map(fn (Proveedor $p): array => ['valor' => (string) $p->id, 'etiqueta' => $p->nombre_comercial]),
            'puedeCrear' => $request->user()?->can('compras.ordenes.gestionar') ?? false,
        ]);
    }

    public function create(Request $request, ConsultarArticulos $consulta): Response
    {
        Gate::authorize('compras.ordenes.gestionar');

        $proveedor = $request->integer('proveedor');

        return Inertia::render('admin/compras/ordenes/Formulario', [
            'orden' => null,
            'proveedorInicial' => $proveedor > 0 ? (string) $proveedor : '',
            ...$this->opcionesFormulario($consulta),
        ]);
    }

    public function store(GuardarOrdenCompraRequest $request): RedirectResponse
    {
        /** @var User $usuario */
        $usuario = $request->user();
        $orden = $this->ordenes->crear($request->datosOrden(), $usuario);

        Inertia::flash('toast', ['type' => 'success', 'message' => "Orden {$orden->folio} guardada como borrador."]);

        return to_route('admin.compras.ordenes.show', $orden);
    }

    public function show(Request $request, OrdenCompra $orden): Response
    {
        Gate::authorize('compras.ordenes.consultar');

        $usuario = $request->user();
        $orden->load([
            'proveedor' => fn ($q) => $q->withTrashed(),
            'almacen:id,nombre',
            'creador:id,name',
            'lineas.articulo.material:id,articulo_inventario_id,nombre,sku',
            'lineas.articulo.variante:id,articulo_inventario_id,producto_id,nombre,sku',
            'lineas.articulo.variante.producto:id,nombre',
            'lineas.articulo.unidadMedida:id,clave',
            'recepciones' => fn ($q) => $q->with(['almacen:id,nombre', 'receptor:id,name'])->withCount('lineas')->orderByDesc('id'),
            'solicitud:id,folio',
            'cotizacion:id,folio,orden_compra_id',
        ]);

        $verPrecios = VisibilidadPreciosCompra::preciosOrden($usuario);
        $esBorrador = $orden->estado === EstadoOrdenCompra::Borrador;
        $recibible = in_array($orden->estado, [EstadoOrdenCompra::Enviada, EstadoOrdenCompra::RecibidaParcial], true);
        $cancelable = in_array($orden->estado, [EstadoOrdenCompra::Borrador, EstadoOrdenCompra::Enviada], true) && $orden->recepciones->isEmpty();

        return Inertia::render('admin/compras/ordenes/Detalle', [
            'verPrecios' => $verPrecios,
            'orden' => [
                ...$this->datosOrden($orden, $verPrecios),
                'creador' => $orden->creador?->name,
                'creada' => Formato::fechaHora($orden->created_at),
                'solicitud' => $orden->solicitud === null ? null : ['id' => $orden->solicitud->id, 'folio' => $orden->solicitud->folio],
                'cotizacion' => $orden->cotizacion === null ? null : ['id' => $orden->cotizacion->id, 'folio' => $orden->cotizacion->folio],
            ],
            'lineas' => $orden->lineas->map(fn (LineaOrdenCompra $linea): array => [
                'id' => $linea->id,
                'articulo_id' => $linea->articulo_inventario_id,
                'material_id' => $linea->articulo?->material?->id,
                'descripcion' => $linea->descripcion,
                'sku' => $linea->articulo?->skuVisible(),
                'unidad' => $linea->articulo?->unidadMedida->clave,
                'cantidad' => $linea->cantidad,
                'cantidad_recibida' => $linea->cantidad_recibida,
                'pendiente' => Decimal::restar(Decimal::normalizar($linea->cantidad), Decimal::normalizar($linea->cantidad_recibida)),
                'costo_unitario' => $verPrecios ? $linea->costo_unitario : null,
                'tasa_impuesto' => $linea->tasa_impuesto,
                'subtotal_centavos' => $verPrecios ? $linea->subtotal_centavos : null,
                'impuestos_centavos' => $verPrecios ? $linea->impuestos_centavos : null,
            ]),
            'recepciones' => $orden->recepciones->map(fn (RecepcionCompra $r): array => [
                'id' => $r->id,
                'folio' => $r->folio,
                'fecha' => $r->fecha->format('d/m/Y'),
                'almacen' => $r->almacen->nombre ?? '—',
                'receptor' => $r->receptor?->name,
                'lineas' => (int) $r->getAttribute('lineas_count'),
            ]),
            'permisos' => [
                'editar' => $esBorrador && ($usuario?->can('compras.ordenes.gestionar') ?? false),
                'enviar' => $esBorrador && $orden->lineas->isNotEmpty() && ($usuario?->can('compras.ordenes.gestionar') ?? false),
                'cancelar' => $cancelable && ($usuario?->can('compras.ordenes.cancelar') ?? false),
                'recibir' => $recibible && ($usuario?->can('compras.recepciones.registrar') ?? false),
            ],
        ]);
    }

    public function edit(OrdenCompra $orden, ConsultarArticulos $consulta): Response|RedirectResponse
    {
        Gate::authorize('compras.ordenes.gestionar');

        if ($orden->estado !== EstadoOrdenCompra::Borrador) {
            Inertia::flash('toast', ['type' => 'error', 'message' => 'Solo se editan órdenes en borrador.']);

            return to_route('admin.compras.ordenes.show', $orden);
        }

        $orden->load([
            'lineas.articulo.material:id,articulo_inventario_id,nombre,sku',
            'lineas.articulo.variante:id,articulo_inventario_id,producto_id,nombre,sku',
            'lineas.articulo.variante.producto:id,nombre',
            'lineas.articulo.unidadMedida:id,clave',
        ]);

        $impuestos = Impuesto::query()->where('activo', true)->get();

        return Inertia::render('admin/compras/ordenes/Formulario', [
            'orden' => [
                ...$this->datosOrden($orden),
                'fecha_emision_valor' => $orden->fecha_emision->toDateString(),
                'fecha_esperada_valor' => $orden->fecha_esperada?->toDateString(),
                'lineas' => $orden->lineas->map(fn (LineaOrdenCompra $linea): array => [
                    'articulo' => [
                        'id' => $linea->articulo_inventario_id,
                        'nombre' => $linea->articulo?->nombreVisible() ?? $linea->descripcion,
                        'sku' => $linea->articulo?->skuVisible(),
                        'unidad' => $linea->articulo->unidadMedida->clave ?? '',
                    ],
                    'descripcion' => $linea->descripcion,
                    'cantidad' => $linea->cantidad,
                    'costo_unitario' => $linea->costo_unitario,
                    'impuesto_id' => $linea->impuesto_id,
                ]),
            ],
            'proveedorInicial' => (string) $orden->proveedor_id,
            ...$this->opcionesFormulario($consulta, $orden),
        ]);
    }

    public function update(GuardarOrdenCompraRequest $request, OrdenCompra $orden): RedirectResponse
    {
        $this->ordenes->actualizar($orden, $request->datosOrden());

        Inertia::flash('toast', ['type' => 'success', 'message' => "Orden {$orden->folio} actualizada."]);

        return to_route('admin.compras.ordenes.show', $orden);
    }

    public function enviar(OrdenCompra $orden): RedirectResponse
    {
        Gate::authorize('compras.ordenes.gestionar');

        $this->ordenes->enviar($orden);

        Inertia::flash('toast', ['type' => 'success', 'message' => "Orden {$orden->folio} marcada como enviada al proveedor."]);

        return to_route('admin.compras.ordenes.show', $orden);
    }

    public function cancelar(CancelarOrdenCompraRequest $request, OrdenCompra $orden): RedirectResponse
    {
        $this->ordenes->cancelar($orden, $request->string('motivo')->trim()->toString());

        Inertia::flash('toast', ['type' => 'success', 'message' => "Orden {$orden->folio} cancelada."]);

        return to_route('admin.compras.ordenes.show', $orden);
    }

    /**
     * @return array<string, mixed>
     */
    private function datosOrden(OrdenCompra $orden, bool $verPrecios = true): array
    {
        return [
            'id' => $orden->id,
            'folio' => $orden->folio,
            'estado' => $orden->estado->value,
            'estado_etiqueta' => $orden->estado->etiqueta(),
            'proveedor_id' => $orden->proveedor_id,
            'proveedor' => $orden->proveedor->nombre_comercial ?? '—',
            'almacen_id' => $orden->almacen_id,
            'almacen' => $orden->almacen->nombre ?? '—',
            'fecha_emision' => $orden->fecha_emision->format('d/m/Y'),
            'fecha_esperada' => $orden->fecha_esperada?->format('d/m/Y'),
            'notas' => $orden->notas,
            'motivo_cancelacion' => $orden->motivo_cancelacion,
            'subtotal_centavos' => $verPrecios ? $orden->subtotal_centavos : null,
            'impuestos_centavos' => $verPrecios ? $orden->impuestos_centavos : null,
            'total_centavos' => $verPrecios ? $orden->total_centavos : null,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function opcionesFormulario(ConsultarArticulos $consulta, ?OrdenCompra $orden = null): array
    {
        return [
            'proveedores' => Proveedor::query()
                ->where(fn (Builder $q) => $q->where('activo', true)->when($orden, fn (Builder $q, OrdenCompra $o) => $q->orWhere('id', $o->proveedor_id)))
                ->orderBy('nombre_comercial')
                ->get(['id', 'nombre_comercial'])
                ->map(fn (Proveedor $p): array => ['valor' => (string) $p->id, 'etiqueta' => $p->nombre_comercial]),
            'almacenes' => $consulta->almacenesActivos(),
            'impuestos' => Impuesto::query()->where('activo', true)->orderBy('nombre')->get()
                ->map(fn (Impuesto $i): array => ['valor' => (string) $i->id, 'etiqueta' => $i->nombre, 'tasa' => $i->tasa]),
            'fechaHoy' => CarbonImmutable::now(Formato::zonaHoraria())->toDateString(),
        ];
    }
}
