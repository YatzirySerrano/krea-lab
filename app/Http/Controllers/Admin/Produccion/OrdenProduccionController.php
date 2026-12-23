<?php

namespace App\Http\Controllers\Admin\Produccion;

use App\Actions\Produccion\CrearOrdenProduccion;
use App\Enums\EstadoEmpleado;
use App\Enums\EstadoOrdenProduccion;
use App\Enums\OrigenOrdenProduccion;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Produccion\CrearOrdenProduccionRequest;
use App\Models\Almacen;
use App\Models\Empleado;
use App\Models\LineaPedido;
use App\Models\Maquina;
use App\Models\OrdenProduccion;
use App\Models\Receta;
use App\Models\User;
use App\Models\VarianteProducto;
use App\Support\Formato;
use App\Support\Produccion\PresentadorOrdenProduccion;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Órdenes de producción: listado, alta para stock o desde una línea de pedido, detalle y hoja de taller.
 * Los costos solo viajan al navegador con `produccion.costos.consultar`; la hoja de taller nunca los incluye.
 */
class OrdenProduccionController extends Controller
{
    public function __construct(private readonly PresentadorOrdenProduccion $presentador) {}

    public function index(Request $request): Response
    {
        Gate::authorize('produccion.ordenes.consultar');

        $filtros = $request->validate([
            'buscar' => ['nullable', 'string', 'max:100'],
            'estado' => ['nullable', Rule::enum(EstadoOrdenProduccion::class)],
            'origen' => ['nullable', Rule::enum(OrigenOrdenProduccion::class)],
        ]);

        /** @var User $usuario */
        $usuario = $request->user();
        $verCostos = $usuario->can('produccion.costos.consultar');

        $ordenes = OrdenProduccion::query()
            ->with(['producto:id,nombre', 'variante:id,nombre,sku', 'maquina:id,codigo,nombre', 'pedido:id,folio'])
            ->when($filtros['buscar'] ?? null, fn (Builder $q, string $buscar) => $q->where(fn (Builder $q) => $q
                ->where('folio', 'like', "%{$buscar}%")
                ->orWhereHas('producto', fn (Builder $p) => $p->withTrashed()->where('nombre', 'like', "%{$buscar}%"))
                ->orWhereHas('pedido', fn (Builder $p) => $p->where('folio', 'like', "%{$buscar}%"))))
            ->when($filtros['estado'] ?? null, fn (Builder $q, string $estado) => $q->where('estado', $estado))
            ->when($filtros['origen'] ?? null, fn (Builder $q, string $origen) => $q->where('origen', $origen))
            ->orderByDesc('id')
            ->paginate(25)
            ->withQueryString()
            ->through(fn (OrdenProduccion $orden): array => [
                'id' => $orden->id,
                'folio' => $orden->folio,
                'estado' => $orden->estado->value,
                'estado_etiqueta' => $orden->estado->etiqueta(),
                'origen_etiqueta' => $orden->origen->etiqueta(),
                'prioridad_etiqueta' => $orden->etiquetaPrioridad(),
                'producto' => $orden->producto->nombre,
                'variante' => $orden->variante !== null ? ($orden->variante->nombre ?? $orden->variante->sku) : null,
                'pedido' => $orden->pedido?->folio,
                'maquina' => $orden->maquina !== null ? "{$orden->maquina->codigo} · {$orden->maquina->nombre}" : null,
                'cantidad_planeada' => $orden->cantidad_planeada,
                'cantidad_aprobada' => $orden->cantidad_aprobada,
                'fecha_compromiso' => $orden->fecha_compromiso?->toDateString(),
                'creada_en' => Formato::fechaHora($orden->created_at),
                'costo_real_total_centavos' => $verCostos ? $orden->costo_real_total_centavos : null,
            ]);

        return Inertia::render('admin/produccion/ordenes/Index', [
            'ordenes' => $ordenes,
            'filtros' => ['buscar' => $filtros['buscar'] ?? '', 'estado' => $filtros['estado'] ?? '', 'origen' => $filtros['origen'] ?? ''],
            'estados' => array_map(fn (EstadoOrdenProduccion $e): array => ['valor' => $e->value, 'etiqueta' => $e->etiqueta()], EstadoOrdenProduccion::cases()),
            'origenes' => array_map(fn (OrigenOrdenProduccion $o): array => ['valor' => $o->value, 'etiqueta' => $o->etiqueta()], OrigenOrdenProduccion::cases()),
            'permisos' => ['crear' => $usuario->can('produccion.ordenes.planificar'), 'verCostos' => $verCostos],
        ]);
    }

    public function create(): Response
    {
        Gate::authorize('produccion.ordenes.planificar');

        $productosConReceta = Receta::query()->where('activo', true)->whereHas('versionActiva')->pluck('producto_id');

        return Inertia::render('admin/produccion/ordenes/Crear', [
            'variantes' => VarianteProducto::query()
                ->whereIn('producto_id', $productosConReceta)
                ->whereNotNull('articulo_inventario_id')
                ->with('producto:id,nombre')
                ->orderBy('producto_id')->orderBy('id')
                ->limit(500)
                ->get()
                ->map(fn (VarianteProducto $v): array => [
                    'id' => $v->id,
                    'etiqueta' => "{$v->producto->nombre} · ".($v->nombre ?? 'Predeterminada')." ({$v->sku})",
                ]),
            'almacenes' => Almacen::query()->where('activo', true)->orderByDesc('es_predeterminado')->orderBy('nombre')->get(['id', 'nombre', 'es_predeterminado']),
        ]);
    }

    public function store(CrearOrdenProduccionRequest $request, CrearOrdenProduccion $crear): RedirectResponse
    {
        /** @var User $usuario */
        $usuario = $request->user();
        $variante = VarianteProducto::query()->findOrFail((int) $request->validated('variante_producto_id'));
        $almacen = Almacen::query()->findOrFail((int) $request->validated('almacen_id'));

        $orden = $crear->paraStock($variante, $request->cantidad(), $almacen, $usuario, $request->datos());
        Inertia::flash('toast', ['type' => 'success', 'message' => "Orden {$orden->folio} creada en borrador. Planifícala para congelar la receta."]);

        return to_route('admin.produccion.ordenes.show', $orden);
    }

    /**
     * Crea (o devuelve, si ya existe) la OP de una línea de pedido fabricable: división 1, idempotente.
     */
    public function desdeLinea(Request $request, LineaPedido $linea, CrearOrdenProduccion $crear): RedirectResponse
    {
        Gate::authorize('produccion.ordenes.planificar');

        /** @var User $usuario */
        $usuario = $request->user();
        $orden = $crear->desdeLineaPedido($linea, $usuario);
        Inertia::flash('toast', ['type' => 'success', 'message' => "Orden {$orden->folio} lista para planificar."]);

        return to_route('admin.produccion.ordenes.show', $orden);
    }

    public function show(Request $request, OrdenProduccion $orden): Response
    {
        Gate::authorize('produccion.ordenes.consultar');

        /** @var User $usuario */
        $usuario = $request->user();
        $verCostos = $usuario->can('produccion.costos.consultar');

        return Inertia::render('admin/produccion/ordenes/Detalle', [
            'orden' => $this->presentador->resumen($orden),
            'consumos' => $this->presentador->consumos($orden, $verCostos),
            'tiempos' => $this->presentador->tiempos($orden),
            'eventos' => $this->presentador->eventos($orden),
            'operaciones' => $this->presentador->operaciones($orden),
            'costos' => $verCostos ? $this->presentador->costos($orden) : null,
            'transiciones' => array_map(fn (EstadoOrdenProduccion $e): string => $e->value, $orden->estado->transicionesPermitidas()),
            'maquinas' => $orden->estado->esFinal() ? [] : Maquina::query()->disponibles()->orderBy('codigo')->get(['id', 'codigo', 'nombre'])
                ->map(fn (Maquina $m): array => ['id' => $m->id, 'nombre' => "{$m->codigo} · {$m->nombre}"]),
            'empleados' => $orden->estado->admiteAvance() ? $this->empleadosActivos() : [],
            'permisos' => [
                'planificar' => $usuario->can('produccion.ordenes.planificar'),
                'dividir' => $usuario->can('produccion.ordenes.dividir'),
                'ejecutar' => $usuario->can('produccion.ordenes.ejecutar'),
                'cancelar' => $usuario->can('produccion.ordenes.cancelar'),
                'cancelarEnProceso' => $usuario->can('produccion.ordenes.cancelar_en_proceso'),
                'verCostos' => $verCostos,
            ],
        ]);
    }

    /**
     * Hoja de trabajo imprimible: componentes, operaciones y tiempos estimados. Nunca incluye costos.
     */
    public function hojaTrabajo(OrdenProduccion $orden): Response
    {
        Gate::authorize('produccion.ordenes.consultar');

        return Inertia::render('admin/produccion/ordenes/HojaTrabajo', [
            'orden' => $this->presentador->resumen($orden),
            'consumos' => $this->presentador->consumos($orden, false),
            'operaciones' => $this->presentador->operaciones($orden),
            'impresa_en' => Formato::fechaHora(now()),
        ]);
    }

    /**
     * @return list<array{id: int, nombre: string}>
     */
    private function empleadosActivos(): array
    {
        return array_values(Empleado::query()->where('estado', EstadoEmpleado::Activo->value)->orderBy('nombres')->limit(300)->get(['id', 'nombres', 'apellidos'])
            ->map(fn (Empleado $e): array => ['id' => $e->id, 'nombre' => $e->nombre_completo])->all());
    }
}
