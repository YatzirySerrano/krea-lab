<?php

namespace App\Http\Controllers\Admin\Compras;

use App\Actions\Compras\GestionarSolicitudesCompra;
use App\Actions\Inventario\ConsultarArticulos;
use App\Enums\EstadoCotizacionProveedor;
use App\Enums\EstadoSolicitudCompra;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Compras\GuardarSolicitudCompraRequest;
use App\Models\CotizacionProveedor;
use App\Models\LineaSolicitudCompra;
use App\Models\OrdenCompra;
use App\Models\Proveedor;
use App\Models\SolicitudCompra;
use App\Models\User;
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
 * Solicitudes internas de compra: captura, envío a aprobación, aprobación o rechazo (permiso sensible) y
 * conversión en orden de compra. No llevan precios.
 */
class SolicitudCompraController extends Controller
{
    public function __construct(private readonly GestionarSolicitudesCompra $solicitudes) {}

    public function index(Request $request, ConsultarArticulos $consulta): Response
    {
        Gate::authorize('compras.solicitudes.consultar');

        $filtros = $request->validate([
            'buscar' => ['nullable', 'string', 'max:60'],
            'estado' => ['nullable', Rule::enum(EstadoSolicitudCompra::class)],
            'almacen' => ['nullable', 'integer'],
        ]);

        $solicitudes = SolicitudCompra::query()
            ->with(['almacen:id,nombre', 'solicitante:id,name'])
            ->withCount(['lineas', 'cotizaciones'])
            ->when($filtros['buscar'] ?? null, fn (Builder $q, string $buscar) => $q->where('folio', 'like', '%'.mb_strtoupper($buscar).'%'))
            ->when($filtros['estado'] ?? null, fn (Builder $q, string $estado) => $q->where('estado', $estado))
            ->when($filtros['almacen'] ?? null, fn (Builder $q, int|string $id) => $q->where('almacen_id', $id))
            ->orderByDesc('id')
            ->paginate(25)
            ->withQueryString()
            ->through(fn (SolicitudCompra $s): array => [
                'id' => $s->id,
                'folio' => $s->folio,
                'almacen' => $s->almacen->nombre ?? '—',
                'estado' => $s->estado->value,
                'estado_etiqueta' => $s->estado->etiqueta(),
                'fecha_requerida' => $s->fecha_requerida?->format('d/m/Y'),
                'solicitante' => $s->solicitante?->name,
                'lineas' => (int) $s->getAttribute('lineas_count'),
                'cotizaciones' => (int) $s->getAttribute('cotizaciones_count'),
                'creada' => Formato::fechaHora($s->created_at),
            ]);

        return Inertia::render('admin/compras/solicitudes/Index', [
            'solicitudes' => $solicitudes,
            'filtros' => [
                'buscar' => $filtros['buscar'] ?? '',
                'estado' => $filtros['estado'] ?? '',
                'almacen' => (string) ($filtros['almacen'] ?? ''),
            ],
            'estados' => EstadoSolicitudCompra::opciones(),
            'almacenes' => $consulta->almacenesActivos(),
            'puedeCrear' => $request->user()?->can('compras.solicitudes.crear') ?? false,
        ]);
    }

    public function create(ConsultarArticulos $consulta): Response
    {
        Gate::authorize('compras.solicitudes.crear');

        return Inertia::render('admin/compras/solicitudes/Formulario', [
            'solicitud' => null,
            'almacenes' => $consulta->almacenesActivos(),
            'fechaHoy' => CarbonImmutable::now(Formato::zonaHoraria())->toDateString(),
        ]);
    }

    public function store(GuardarSolicitudCompraRequest $request): RedirectResponse
    {
        /** @var User $usuario */
        $usuario = $request->user();
        $solicitud = $this->solicitudes->crear($request->datos(), $usuario);

        Inertia::flash('toast', ['type' => 'success', 'message' => "Solicitud {$solicitud->folio} guardada como borrador."]);

        return to_route('admin.compras.solicitudes.show', $solicitud);
    }

    public function show(Request $request, SolicitudCompra $solicitud): Response
    {
        Gate::authorize('compras.solicitudes.consultar');

        /** @var User $usuario */
        $usuario = $request->user();
        $solicitud->load([
            'almacen:id,nombre',
            'solicitante:id,name',
            'revisor:id,name',
            'lineas.articulo.material:id,articulo_inventario_id,nombre,sku',
            'lineas.articulo.variante:id,articulo_inventario_id,producto_id,nombre,sku',
            'lineas.articulo.unidadMedida:id,clave',
            'ordenes:id,folio,estado,solicitud_compra_id',
            'cotizaciones' => fn ($q) => $q->with(['proveedor' => fn ($p) => $p->withTrashed()->select(['id', 'nombre_comercial'])])->orderBy('id'),
        ]);

        $verPrecios = VisibilidadPreciosCompra::preciosOrden($usuario);
        $estado = $solicitud->estado;
        $hoy = CarbonImmutable::now(Formato::zonaHoraria())->toDateString();

        return Inertia::render('admin/compras/solicitudes/Detalle', [
            'verPrecios' => $verPrecios,
            'solicitud' => [
                'id' => $solicitud->id,
                'folio' => $solicitud->folio,
                'estado' => $estado->value,
                'estado_etiqueta' => $estado->etiqueta(),
                'almacen' => $solicitud->almacen->nombre ?? '—',
                'fecha_requerida' => $solicitud->fecha_requerida?->format('d/m/Y'),
                'justificacion' => $solicitud->justificacion,
                'motivo_rechazo' => $solicitud->motivo_rechazo,
                'solicitante' => $solicitud->solicitante?->name,
                'creada' => Formato::fechaHora($solicitud->created_at),
                'enviada' => Formato::fechaHora($solicitud->enviada_en),
                'revisor' => $solicitud->revisor?->name,
                'revisada' => Formato::fechaHora($solicitud->revisada_en),
            ],
            'lineas' => $solicitud->lineas->map(fn (LineaSolicitudCompra $linea): array => [
                'id' => $linea->id,
                'articulo_id' => $linea->articulo_inventario_id,
                'material_id' => $linea->articulo?->material?->id,
                'descripcion' => $linea->descripcion,
                'sku' => $linea->articulo?->skuVisible(),
                'unidad' => $linea->articulo?->unidadMedida->clave,
                'cantidad' => $linea->cantidad,
                'notas' => $linea->notas,
            ])->values(),
            'ordenes' => $solicitud->ordenes->map(fn (OrdenCompra $orden): array => [
                'id' => $orden->id,
                'folio' => $orden->folio,
                'estado_etiqueta' => $orden->estado->etiqueta(),
            ])->values(),
            'cotizaciones' => $solicitud->cotizaciones->map(fn (CotizacionProveedor $c): array => [
                'id' => $c->id,
                'folio' => $c->folio,
                'proveedor' => $c->proveedor->nombre_comercial ?? '—',
                'estado' => $c->estado->value,
                'estado_etiqueta' => $c->estado->etiqueta(),
                'vigente_hasta' => $c->vigente_hasta?->format('d/m/Y'),
                'vigente' => $c->estaVigente($hoy),
                'total_centavos' => $verPrecios ? $c->total_centavos : null,
            ])->values(),
            'proveedores' => in_array($estado, [EstadoSolicitudCompra::Aprobada], true)
                ? Proveedor::query()->where('activo', true)->orderBy('nombre_comercial')->get(['id', 'nombre_comercial'])
                    ->map(fn (Proveedor $p): array => ['valor' => (string) $p->id, 'etiqueta' => $p->nombre_comercial])->values()
                : [],
            'fechaHoy' => $hoy,
            'permisos' => [
                'editar' => $estado === EstadoSolicitudCompra::Borrador && $usuario->can('compras.solicitudes.crear'),
                'enviar' => $estado === EstadoSolicitudCompra::Borrador && $usuario->can('compras.solicitudes.crear'),
                'aprobar' => $estado === EstadoSolicitudCompra::Enviada && $usuario->can('compras.solicitudes.aprobar'),
                'convertir' => $estado === EstadoSolicitudCompra::Aprobada && $usuario->can('compras.ordenes.gestionar')
                    && $solicitud->cotizaciones->doesntContain(fn (CotizacionProveedor $c): bool => $c->estado === EstadoCotizacionProveedor::Seleccionada),
                'cotizar' => in_array($estado, [EstadoSolicitudCompra::Enviada, EstadoSolicitudCompra::Aprobada], true)
                    && $usuario->can('compras.cotizaciones.gestionar') && $verPrecios,
                'comparar' => $solicitud->cotizaciones->isNotEmpty() && $usuario->can('compras.cotizaciones.consultar') && $verPrecios,
            ],
        ]);
    }

    public function edit(SolicitudCompra $solicitud, ConsultarArticulos $consulta): Response|RedirectResponse
    {
        Gate::authorize('compras.solicitudes.crear');

        if ($solicitud->estado !== EstadoSolicitudCompra::Borrador) {
            Inertia::flash('toast', ['type' => 'error', 'message' => 'Solo se editan solicitudes en borrador.']);

            return to_route('admin.compras.solicitudes.show', $solicitud);
        }

        $solicitud->load([
            'lineas.articulo.material:id,articulo_inventario_id,nombre,sku',
            'lineas.articulo.variante:id,articulo_inventario_id,producto_id,nombre,sku',
            'lineas.articulo.variante.producto:id,nombre',
            'lineas.articulo.unidadMedida:id,clave',
        ]);

        return Inertia::render('admin/compras/solicitudes/Formulario', [
            'solicitud' => [
                'id' => $solicitud->id,
                'folio' => $solicitud->folio,
                'almacen_id' => (string) $solicitud->almacen_id,
                'fecha_requerida' => $solicitud->fecha_requerida?->toDateString(),
                'justificacion' => $solicitud->justificacion,
                'lineas' => $solicitud->lineas->map(fn (LineaSolicitudCompra $linea): array => [
                    'articulo' => [
                        'id' => $linea->articulo_inventario_id,
                        'nombre' => $linea->articulo?->nombreVisible() ?? $linea->descripcion,
                        'sku' => $linea->articulo?->skuVisible(),
                        'unidad' => $linea->articulo->unidadMedida->clave ?? '',
                    ],
                    'cantidad' => $linea->cantidad,
                    'notas' => $linea->notas,
                ])->values(),
            ],
            'almacenes' => $consulta->almacenesActivos(),
            'fechaHoy' => CarbonImmutable::now(Formato::zonaHoraria())->toDateString(),
        ]);
    }

    public function update(GuardarSolicitudCompraRequest $request, SolicitudCompra $solicitud): RedirectResponse
    {
        $this->solicitudes->actualizar($solicitud, $request->datos());

        Inertia::flash('toast', ['type' => 'success', 'message' => "Solicitud {$solicitud->folio} actualizada."]);

        return to_route('admin.compras.solicitudes.show', $solicitud);
    }

    public function enviar(SolicitudCompra $solicitud): RedirectResponse
    {
        Gate::authorize('compras.solicitudes.crear');

        $this->solicitudes->enviar($solicitud);

        Inertia::flash('toast', ['type' => 'success', 'message' => "Solicitud {$solicitud->folio} enviada a aprobación."]);

        return to_route('admin.compras.solicitudes.show', $solicitud);
    }

    public function aprobar(Request $request, SolicitudCompra $solicitud): RedirectResponse
    {
        Gate::authorize('compras.solicitudes.aprobar');

        /** @var User $usuario */
        $usuario = $request->user();
        $this->solicitudes->aprobar($solicitud, $usuario);

        Inertia::flash('toast', ['type' => 'success', 'message' => "Solicitud {$solicitud->folio} aprobada."]);

        return to_route('admin.compras.solicitudes.show', $solicitud);
    }

    public function rechazar(Request $request, SolicitudCompra $solicitud): RedirectResponse
    {
        Gate::authorize('compras.solicitudes.aprobar');

        $datos = $request->validate(['motivo' => ['required', 'string', 'min:3', 'max:500']]);

        /** @var User $usuario */
        $usuario = $request->user();
        $this->solicitudes->rechazar($solicitud, $usuario, trim((string) $datos['motivo']));

        Inertia::flash('toast', ['type' => 'success', 'message' => "Solicitud {$solicitud->folio} rechazada."]);

        return to_route('admin.compras.solicitudes.show', $solicitud);
    }

    /**
     * Crea la orden de compra en borrador con el proveedor elegido; los costos se revisan en la orden.
     */
    public function convertir(Request $request, SolicitudCompra $solicitud): RedirectResponse
    {
        Gate::authorize('compras.ordenes.gestionar');

        $datos = $request->validate([
            'proveedor_id' => ['required', 'integer', Rule::exists('proveedores', 'id')->where('activo', true)->whereNull('deleted_at')],
            'fecha_emision' => ['required', 'date_format:Y-m-d'],
        ], attributes: ['proveedor_id' => 'proveedor', 'fecha_emision' => 'fecha de emisión']);

        /** @var User $usuario */
        $usuario = $request->user();
        $orden = $this->solicitudes->convertir(
            $solicitud,
            Proveedor::query()->findOrFail((int) $datos['proveedor_id']),
            (string) $datos['fecha_emision'],
            $usuario,
        );

        Inertia::flash('toast', ['type' => 'success', 'message' => "Se creó la orden {$orden->folio} en borrador. Revisa costos e impuestos antes de enviarla."]);

        return to_route('admin.compras.ordenes.show', $orden);
    }
}
