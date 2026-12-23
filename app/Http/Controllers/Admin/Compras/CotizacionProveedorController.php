<?php

namespace App\Http\Controllers\Admin\Compras;

use App\Actions\Compras\GestionarCotizacionesProveedor;
use App\Actions\Inventario\ConsultarArticulos;
use App\Enums\EstadoCotizacionProveedor;
use App\Enums\EstadoSolicitudCompra;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Compras\GuardarCotizacionProveedorRequest;
use App\Models\CotizacionProveedor;
use App\Models\Impuesto;
use App\Models\LineaCotizacionProveedor;
use App\Models\LineaSolicitudCompra;
use App\Models\Proveedor;
use App\Models\SolicitudCompra;
use App\Models\User;
use App\Support\Decimal;
use App\Support\Formato;
use App\Support\Permisos\VisibilidadPreciosCompra;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Cotizaciones de proveedor: registro con archivo opcional (disco privado), comparación por solicitud,
 * selección de la ganadora y generación de la orden de compra.
 *
 * Los precios ofertados son precios de adquisición: se envían solo con `VisibilidadPreciosCompra::preciosOrden()`.
 * Registrar, comparar y seleccionar exigen además ese permiso, porque no se puede decidir sin ver precios.
 */
class CotizacionProveedorController extends Controller
{
    public function __construct(private readonly GestionarCotizacionesProveedor $cotizaciones) {}

    public function index(Request $request): Response
    {
        Gate::authorize('compras.cotizaciones.consultar');

        $verPrecios = VisibilidadPreciosCompra::preciosOrden($request->user());
        $filtros = $request->validate([
            'buscar' => ['nullable', 'string', 'max:60'],
            'estado' => ['nullable', Rule::enum(EstadoCotizacionProveedor::class)],
            'proveedor' => ['nullable', 'integer'],
        ]);
        $hoy = $this->hoy();

        $cotizaciones = CotizacionProveedor::query()
            ->with(['proveedor' => fn ($q) => $q->withTrashed()->select(['id', 'nombre_comercial']), 'solicitud:id,folio', 'ordenCompra:id,folio'])
            ->when($filtros['buscar'] ?? null, fn (Builder $q, string $buscar) => $q->where(fn (Builder $q) => $q
                ->where('folio', 'like', '%'.mb_strtoupper($buscar).'%')
                ->orWhere('referencia_proveedor', 'like', "%{$buscar}%")))
            ->when($filtros['estado'] ?? null, fn (Builder $q, string $estado) => $q->where('estado', $estado))
            ->when($filtros['proveedor'] ?? null, fn (Builder $q, int|string $id) => $q->where('proveedor_id', $id))
            ->orderByDesc('fecha_cotizacion')
            ->orderByDesc('id')
            ->paginate(25)
            ->withQueryString()
            ->through(fn (CotizacionProveedor $c): array => [
                'id' => $c->id,
                'folio' => $c->folio,
                'proveedor' => $c->proveedor->nombre_comercial ?? '—',
                'referencia_proveedor' => $c->referencia_proveedor,
                'solicitud' => $c->solicitud === null ? null : ['id' => $c->solicitud->id, 'folio' => $c->solicitud->folio],
                'orden' => $c->ordenCompra === null ? null : ['id' => $c->ordenCompra->id, 'folio' => $c->ordenCompra->folio],
                'estado' => $c->estado->value,
                'estado_etiqueta' => $c->estado->etiqueta(),
                'fecha_cotizacion' => $c->fecha_cotizacion->format('d/m/Y'),
                'vigente_hasta' => $c->vigente_hasta?->format('d/m/Y'),
                'vigente' => $c->estaVigente($hoy),
                'total_centavos' => $verPrecios ? $c->total_centavos : null,
            ]);

        return Inertia::render('admin/compras/cotizaciones/Index', [
            'verPrecios' => $verPrecios,
            'cotizaciones' => $cotizaciones,
            'filtros' => [
                'buscar' => $filtros['buscar'] ?? '',
                'estado' => $filtros['estado'] ?? '',
                'proveedor' => (string) ($filtros['proveedor'] ?? ''),
            ],
            'estados' => EstadoCotizacionProveedor::opciones(),
            'proveedores' => Proveedor::query()->withTrashed()->orderBy('nombre_comercial')->get(['id', 'nombre_comercial'])
                ->map(fn (Proveedor $p): array => ['valor' => (string) $p->id, 'etiqueta' => $p->nombre_comercial]),
            'puedeRegistrar' => $this->puedeGestionar($request->user()),
        ]);
    }

    public function create(Request $request): Response
    {
        abort_unless($this->puedeGestionar($request->user()), 403);

        $solicitud = $request->integer('solicitud') > 0
            ? SolicitudCompra::query()->whereKey($request->integer('solicitud'))->whereIn('estado', [EstadoSolicitudCompra::Enviada, EstadoSolicitudCompra::Aprobada])->first()
            : null;

        return Inertia::render('admin/compras/cotizaciones/Formulario', [
            'cotizacion' => null,
            ...$this->opcionesFormulario($solicitud),
        ]);
    }

    public function store(GuardarCotizacionProveedorRequest $request): RedirectResponse
    {
        /** @var User $usuario */
        $usuario = $request->user();
        $cotizacion = $this->cotizaciones->registrar($request->datos(), $request->archivo(), $usuario);

        Inertia::flash('toast', ['type' => 'success', 'message' => "Cotización {$cotizacion->folio} registrada."]);

        return to_route('admin.compras.cotizaciones.show', $cotizacion);
    }

    public function show(Request $request, CotizacionProveedor $cotizacion): Response
    {
        Gate::authorize('compras.cotizaciones.consultar');

        /** @var User $usuario */
        $usuario = $request->user();
        $verPrecios = VisibilidadPreciosCompra::preciosOrden($usuario);
        $gestionar = $this->puedeGestionar($usuario);
        $cotizacion->load([
            'proveedor' => fn ($q) => $q->withTrashed(),
            'solicitud:id,folio,estado,almacen_id',
            'ordenCompra:id,folio',
            'registrador:id,name',
            'lineas.articulo.material:id,articulo_inventario_id,nombre,sku',
            'lineas.articulo.variante:id,articulo_inventario_id,producto_id,nombre,sku',
            'lineas.articulo.unidadMedida:id,clave',
        ]);
        $hoy = $this->hoy();
        $estado = $cotizacion->estado;
        $solicitudAprobada = $cotizacion->solicitud === null || $cotizacion->solicitud->estado === EstadoSolicitudCompra::Aprobada;

        return Inertia::render('admin/compras/cotizaciones/Detalle', [
            'verPrecios' => $verPrecios,
            'cotizacion' => [
                ...$this->datosEncabezado($cotizacion, $verPrecios, $hoy),
                'condiciones' => $cotizacion->condiciones,
                'registrador' => $cotizacion->registrador?->name,
                'registrada' => Formato::fechaHora($cotizacion->created_at),
                'seleccionada' => Formato::fechaHora($cotizacion->seleccionada_en),
                'archivo' => $cotizacion->archivo_ruta === null ? null : [
                    'nombre' => $cotizacion->archivo_nombre,
                    'tamano_bytes' => $cotizacion->archivo_tamano_bytes,
                ],
            ],
            'lineas' => $cotizacion->lineas->map(fn (LineaCotizacionProveedor $linea): array => [
                'id' => $linea->id,
                'articulo_id' => $linea->articulo_inventario_id,
                'material_id' => $linea->articulo?->material?->id,
                'descripcion' => $linea->descripcion,
                'sku' => $linea->articulo?->skuVisible(),
                'unidad' => $linea->articulo?->unidadMedida->clave,
                'cantidad' => $linea->cantidad,
                'costo_unitario' => $verPrecios ? $linea->costo_unitario : null,
                'tasa_impuesto' => $linea->tasa_impuesto,
                'subtotal_centavos' => $verPrecios ? $linea->subtotal_centavos : null,
                'impuestos_centavos' => $verPrecios ? $linea->impuestos_centavos : null,
            ])->values(),
            'almacenes' => $cotizacion->solicitud === null ? app(ConsultarArticulos::class)->almacenesActivos() : [],
            'fechaHoy' => $hoy,
            'permisos' => [
                'editar' => $estado === EstadoCotizacionProveedor::Recibida && $gestionar,
                'seleccionar' => in_array($estado, [EstadoCotizacionProveedor::Recibida, EstadoCotizacionProveedor::Descartada], true)
                    && $cotizacion->estaVigente($hoy) && $gestionar
                    && ($cotizacion->solicitud === null || in_array($cotizacion->solicitud->estado, [EstadoSolicitudCompra::Enviada, EstadoSolicitudCompra::Aprobada], true)),
                'generarOrden' => $estado === EstadoCotizacionProveedor::Seleccionada && $solicitudAprobada
                    && $usuario->can('compras.ordenes.gestionar') && $gestionar,
                'comparar' => $cotizacion->solicitud !== null && $verPrecios,
            ],
        ]);
    }

    public function edit(Request $request, CotizacionProveedor $cotizacion): Response|RedirectResponse
    {
        abort_unless($this->puedeGestionar($request->user()), 403);

        if ($cotizacion->estado !== EstadoCotizacionProveedor::Recibida) {
            Inertia::flash('toast', ['type' => 'error', 'message' => 'Solo se editan cotizaciones recibidas.']);

            return to_route('admin.compras.cotizaciones.show', $cotizacion);
        }

        $cotizacion->load([
            'lineas.articulo.material:id,articulo_inventario_id,nombre,sku',
            'lineas.articulo.variante:id,articulo_inventario_id,producto_id,nombre,sku',
            'lineas.articulo.variante.producto:id,nombre',
            'lineas.articulo.unidadMedida:id,clave',
        ]);

        return Inertia::render('admin/compras/cotizaciones/Formulario', [
            'cotizacion' => [
                'id' => $cotizacion->id,
                'folio' => $cotizacion->folio,
                'proveedor_id' => (string) $cotizacion->proveedor_id,
                'referencia_proveedor' => $cotizacion->referencia_proveedor,
                'fecha_cotizacion' => $cotizacion->fecha_cotizacion->toDateString(),
                'vigente_hasta' => $cotizacion->vigente_hasta?->toDateString(),
                'dias_entrega' => $cotizacion->dias_entrega,
                'condiciones' => $cotizacion->condiciones,
                'archivo_nombre' => $cotizacion->archivo_nombre,
                'lineas' => $cotizacion->lineas->map(fn (LineaCotizacionProveedor $linea): array => [
                    'articulo' => [
                        'id' => $linea->articulo_inventario_id,
                        'nombre' => $linea->articulo?->nombreVisible() ?? $linea->descripcion,
                        'sku' => $linea->articulo?->skuVisible(),
                        'unidad' => $linea->articulo->unidadMedida->clave ?? '',
                    ],
                    'linea_solicitud_compra_id' => $linea->linea_solicitud_compra_id,
                    'cantidad' => $linea->cantidad,
                    'costo_unitario' => $linea->costo_unitario,
                    'impuesto_id' => $linea->impuesto_id,
                ])->values(),
            ],
            ...$this->opcionesFormulario($cotizacion->solicitud()->first()),
        ]);
    }

    public function update(GuardarCotizacionProveedorRequest $request, CotizacionProveedor $cotizacion): RedirectResponse
    {
        $this->cotizaciones->actualizar($cotizacion, $request->datos(), $request->archivo(), $request->boolean('quitar_archivo'));

        Inertia::flash('toast', ['type' => 'success', 'message' => "Cotización {$cotizacion->folio} actualizada."]);

        return to_route('admin.compras.cotizaciones.show', $cotizacion);
    }

    public function seleccionar(Request $request, CotizacionProveedor $cotizacion): RedirectResponse
    {
        abort_unless($this->puedeGestionar($request->user()), 403);

        /** @var User $usuario */
        $usuario = $request->user();
        $this->cotizaciones->seleccionar($cotizacion, $usuario);

        Inertia::flash('toast', ['type' => 'success', 'message' => "Cotización {$cotizacion->folio} seleccionada como ganadora."]);

        return back();
    }

    public function generarOrden(Request $request, CotizacionProveedor $cotizacion): RedirectResponse
    {
        abort_unless($this->puedeGestionar($request->user()) && ($request->user()?->can('compras.ordenes.gestionar') ?? false), 403);

        $datos = $request->validate([
            'almacen_id' => [Rule::requiredIf($cotizacion->solicitud_compra_id === null), 'nullable', 'integer', Rule::exists('almacenes', 'id')->where('activo', true)],
            'fecha_emision' => ['required', 'date_format:Y-m-d'],
        ], attributes: ['almacen_id' => 'almacén', 'fecha_emision' => 'fecha de emisión']);

        /** @var User $usuario */
        $usuario = $request->user();
        $orden = $this->cotizaciones->generarOrden(
            $cotizacion,
            isset($datos['almacen_id']) ? (int) $datos['almacen_id'] : null,
            (string) $datos['fecha_emision'],
            $usuario,
        );

        Inertia::flash('toast', ['type' => 'success', 'message' => "Se creó la orden {$orden->folio} en borrador con los precios de la cotización."]);

        return to_route('admin.compras.ordenes.show', $orden);
    }

    /**
     * Descarga autorizada del archivo de la cotización (disco privado; nunca una URL pública). Exige además poder ver
     * precios de compra.
     */
    public function archivo(Request $request, CotizacionProveedor $cotizacion): StreamedResponse
    {
        Gate::authorize('compras.cotizaciones.consultar');
        // El documento del proveedor trae sus precios: misma regla que las cifras de la cotización.
        abort_unless(VisibilidadPreciosCompra::preciosOrden($request->user()), 403);

        $disco = Storage::disk(GestionarCotizacionesProveedor::DISCO);
        abort_if($cotizacion->archivo_ruta === null || ! $disco->exists($cotizacion->archivo_ruta), 404);

        return $disco->download($cotizacion->archivo_ruta, $cotizacion->archivo_nombre ?? basename($cotizacion->archivo_ruta));
    }

    /**
     * Comparativo de las cotizaciones de una solicitud: precio unitario por artículo, total y vigencia.
     */
    public function comparar(Request $request, SolicitudCompra $solicitud): Response
    {
        Gate::authorize('compras.cotizaciones.consultar');
        abort_unless(VisibilidadPreciosCompra::preciosOrden($request->user()), 403);

        $hoy = $this->hoy();
        $solicitud->load([
            'lineas' => fn ($q) => $q->orderBy('id'),
            'lineas.articulo.material:id,articulo_inventario_id,nombre,sku',
            'lineas.articulo.variante:id,articulo_inventario_id,producto_id,nombre,sku',
            'lineas.articulo.unidadMedida:id,clave',
            'cotizaciones' => fn ($q) => $q->with(['lineas', 'proveedor' => fn ($p) => $p->withTrashed()])->orderBy('total_centavos'),
        ]);

        $cotizaciones = $solicitud->cotizaciones;
        $mejoresPorArticulo = [];

        foreach ($solicitud->lineas as $linea) {
            $mejor = null;

            foreach ($cotizaciones as $cotizacion) {
                $ofertada = $cotizacion->lineas->firstWhere('articulo_inventario_id', $linea->articulo_inventario_id);

                if ($ofertada !== null && $cotizacion->estaVigente($hoy) && ($mejor === null || Decimal::comparar($ofertada->costo_unitario, $mejor) < 0)) {
                    $mejor = $ofertada->costo_unitario;
                }
            }

            $mejoresPorArticulo[$linea->articulo_inventario_id] = $mejor;
        }

        $gestionar = $this->puedeGestionar($request->user());

        return Inertia::render('admin/compras/cotizaciones/Comparativo', [
            'solicitud' => [
                'id' => $solicitud->id,
                'folio' => $solicitud->folio,
                'estado' => $solicitud->estado->value,
                'estado_etiqueta' => $solicitud->estado->etiqueta(),
            ],
            'articulos' => $solicitud->lineas->map(fn (LineaSolicitudCompra $linea): array => [
                'articulo_id' => $linea->articulo_inventario_id,
                'descripcion' => $linea->descripcion,
                'sku' => $linea->articulo?->skuVisible(),
                'unidad' => $linea->articulo?->unidadMedida->clave,
                'cantidad' => $linea->cantidad,
            ])->values(),
            'cotizaciones' => $cotizaciones->map(function (CotizacionProveedor $cotizacion) use ($solicitud, $mejoresPorArticulo, $hoy, $gestionar): array {
                $precios = [];

                foreach ($solicitud->lineas as $linea) {
                    $ofertada = $cotizacion->lineas->firstWhere('articulo_inventario_id', $linea->articulo_inventario_id);
                    $precios[(string) $linea->articulo_inventario_id] = $ofertada === null ? null : [
                        'cantidad' => $ofertada->cantidad,
                        'costo_unitario' => $ofertada->costo_unitario,
                        'subtotal_centavos' => $ofertada->subtotal_centavos,
                        'es_mejor' => $mejoresPorArticulo[$linea->articulo_inventario_id] !== null
                            && $cotizacion->estaVigente($hoy)
                            && Decimal::comparar($ofertada->costo_unitario, (string) $mejoresPorArticulo[$linea->articulo_inventario_id]) === 0,
                    ];
                }

                $cubiertas = count(array_filter($precios, fn (?array $precio): bool => $precio !== null));

                return [
                    ...$this->datosEncabezado($cotizacion, true, $hoy),
                    'precios' => $precios,
                    'articulos_cubiertos' => $cubiertas,
                    'puede_seleccionar' => $gestionar
                        && in_array($cotizacion->estado, [EstadoCotizacionProveedor::Recibida, EstadoCotizacionProveedor::Descartada], true)
                        && $cotizacion->estaVigente($hoy)
                        && in_array($solicitud->estado, [EstadoSolicitudCompra::Enviada, EstadoSolicitudCompra::Aprobada], true),
                ];
            })->values(),
        ]);
    }

    private function puedeGestionar(?User $usuario): bool
    {
        return $usuario !== null && $usuario->can('compras.cotizaciones.gestionar') && VisibilidadPreciosCompra::preciosOrden($usuario);
    }

    private function hoy(): string
    {
        return CarbonImmutable::now(Formato::zonaHoraria())->toDateString();
    }

    /**
     * @return array<string, mixed>
     */
    private function datosEncabezado(CotizacionProveedor $cotizacion, bool $verPrecios, string $hoy): array
    {
        return [
            'id' => $cotizacion->id,
            'folio' => $cotizacion->folio,
            'estado' => $cotizacion->estado->value,
            'estado_etiqueta' => $cotizacion->estado->etiqueta(),
            'proveedor_id' => $cotizacion->proveedor_id,
            'proveedor' => $cotizacion->proveedor->nombre_comercial ?? '—',
            'referencia_proveedor' => $cotizacion->referencia_proveedor,
            'solicitud' => $cotizacion->solicitud === null ? null : ['id' => $cotizacion->solicitud->id, 'folio' => $cotizacion->solicitud->folio],
            'orden' => $cotizacion->ordenCompra === null ? null : ['id' => $cotizacion->ordenCompra->id, 'folio' => $cotizacion->ordenCompra->folio],
            'fecha_cotizacion' => $cotizacion->fecha_cotizacion->format('d/m/Y'),
            'vigente_hasta' => $cotizacion->vigente_hasta?->format('d/m/Y'),
            'vigente' => $cotizacion->estaVigente($hoy),
            'dias_entrega' => $cotizacion->dias_entrega,
            'subtotal_centavos' => $verPrecios ? $cotizacion->subtotal_centavos : null,
            'impuestos_centavos' => $verPrecios ? $cotizacion->impuestos_centavos : null,
            'total_centavos' => $verPrecios ? $cotizacion->total_centavos : null,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function opcionesFormulario(?SolicitudCompra $solicitud): array
    {
        $solicitud?->load([
            'lineas.articulo.material:id,articulo_inventario_id,nombre,sku',
            'lineas.articulo.variante:id,articulo_inventario_id,producto_id,nombre,sku',
            'lineas.articulo.variante.producto:id,nombre',
            'lineas.articulo.unidadMedida:id,clave',
        ]);

        return [
            'solicitud' => $solicitud === null ? null : [
                'id' => $solicitud->id,
                'folio' => $solicitud->folio,
                'lineas' => $solicitud->lineas->map(fn (LineaSolicitudCompra $linea): array => [
                    'id' => $linea->id,
                    'articulo' => [
                        'id' => $linea->articulo_inventario_id,
                        'nombre' => $linea->articulo?->nombreVisible() ?? $linea->descripcion,
                        'sku' => $linea->articulo?->skuVisible(),
                        'unidad' => $linea->articulo->unidadMedida->clave ?? '',
                    ],
                    'cantidad' => $linea->cantidad,
                ])->values(),
            ],
            'proveedores' => Proveedor::query()->where('activo', true)->orderBy('nombre_comercial')->get(['id', 'nombre_comercial'])
                ->map(fn (Proveedor $p): array => ['valor' => (string) $p->id, 'etiqueta' => $p->nombre_comercial]),
            'impuestos' => Impuesto::query()->where('activo', true)->orderBy('nombre')->get()
                ->map(fn (Impuesto $i): array => ['valor' => (string) $i->id, 'etiqueta' => $i->nombre, 'tasa' => $i->tasa]),
            'fechaHoy' => $this->hoy(),
        ];
    }
}
