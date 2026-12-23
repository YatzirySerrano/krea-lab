<?php

namespace App\Http\Controllers\Admin\Comercial;

use App\Actions\Catalogo\Importe;
use App\Actions\Comercial\GestionarCotizaciones;
use App\Enums\ConceptoLinea;
use App\Enums\EstadoCotizacion;
use App\Enums\EstadoProducto;
use App\Http\Controllers\Admin\Posventa\Concerns\PresentaPosventa;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Comercial\GuardarCotizacionRequest;
use App\Models\Cliente;
use App\Models\Cotizacion;
use App\Models\Impuesto;
use App\Models\LineaCotizacion;
use App\Models\PoliticaPosventa;
use App\Models\User;
use App\Models\VarianteProducto;
use App\Services\Configuracion\ServicioConfiguracion;
use App\Support\Decimal;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Cotizaciones a clientes en el ERP. Costo estándar y margen solo viajan con `comercial.costos.consultar` /
 * `comercial.margenes.consultar`; el documento imprimible nunca los lleva.
 */
class CotizacionController extends Controller
{
    use PresentaPosventa;

    public const string LEYENDA_NO_CFDI = VentaController::LEYENDA_NO_CFDI;

    public function __construct(private readonly GestionarCotizaciones $cotizaciones) {}

    public function index(Request $request): Response
    {
        Gate::authorize('viewAny', Cotizacion::class);
        $filtros = $request->validate([
            'buscar' => ['nullable', 'string', 'max:80'],
            'estado' => ['nullable', Rule::enum(EstadoCotizacion::class)],
        ]);

        $cotizaciones = Cotizacion::query()
            ->with('cliente:id,nombre')
            ->when($filtros['buscar'] ?? null, fn (Builder $q, string $buscar) => $q->where(fn (Builder $q) => $q
                ->where('folio', 'like', '%'.mb_strtoupper($buscar).'%')
                ->orWhere('titulo', 'like', "%{$buscar}%")
                ->orWhereHas('cliente', fn (Builder $q) => $q->where('nombre', 'like', "%{$buscar}%"))))
            ->when($filtros['estado'] ?? null, fn (Builder $q, string $estado) => $q->where('estado', $estado))
            ->orderByDesc('id')
            ->paginate(25)
            ->withQueryString()
            ->through(fn (Cotizacion $c): array => $this->cotizacionFila($c));

        return Inertia::render('admin/comercial/cotizaciones/Index', [
            'cotizaciones' => $cotizaciones,
            'filtros' => ['buscar' => $filtros['buscar'] ?? '', 'estado' => $filtros['estado'] ?? ''],
            'estados' => EstadoCotizacion::opciones(),
            'puedeCrear' => $request->user()?->can('create', Cotizacion::class) ?? false,
        ]);
    }

    public function create(): Response
    {
        Gate::authorize('create', Cotizacion::class);

        return Inertia::render('admin/comercial/cotizaciones/Formulario', ['cotizacion' => null, ...$this->opcionesFormulario()]);
    }

    public function store(GuardarCotizacionRequest $request): RedirectResponse
    {
        /** @var User $usuario */
        $usuario = $request->user();
        $cotizacion = $this->cotizaciones->crear($request->cliente(), $request->datos(), $request->lineas(), $request->descuentoGlobal(), $usuario);
        Inertia::flash('toast', ['type' => 'success', 'message' => "Cotización {$cotizacion->folioVersion()} guardada como borrador."]);

        return to_route('admin.comercial.cotizaciones.show', $cotizacion);
    }

    public function show(Request $request, Cotizacion $cotizacion): Response
    {
        Gate::authorize('view', $cotizacion);
        /** @var User $usuario */
        $usuario = $request->user();
        $verCostos = $usuario->can('comercial.costos.consultar');
        $verMargen = $usuario->can('comercial.margenes.consultar');

        return Inertia::render('admin/comercial/cotizaciones/Detalle', [
            'cotizacion' => $this->cotizacionDetalle($cotizacion, verCostos: $verCostos, verMargen: $verMargen),
            'eventos' => $this->lineaTiempo($cotizacion),
            'versiones' => Cotizacion::query()->where('folio', $cotizacion->folio)->orderBy('version')->get()->map(fn (Cotizacion $v): array => [
                'id' => $v->id,
                'version' => $v->version,
                'estado_etiqueta' => $v->etiquetaEstado(),
                'estado' => $v->estadoPresentado(),
                'total_centavos' => $v->total_centavos,
            ])->values(),
            'enlacePublico' => $cotizacion->estado === EstadoCotizacion::Enviada && ! $cotizacion->estaVencida() && $usuario->can('comercial.cotizaciones.enviar')
                ? $this->cotizaciones->enlacePublico($cotizacion)
                : null,
            'verCostos' => $verCostos,
            'verMargen' => $verMargen,
            'permisos' => [
                'editar' => $usuario->can('update', $cotizacion),
                'enviar' => $usuario->can('enviar', $cotizacion),
                'versionar' => $usuario->can('versionar', $cotizacion),
                'cancelar' => $usuario->can('cancelar', $cotizacion),
                'convertir' => $usuario->can('convertir', $cotizacion),
            ],
        ]);
    }

    public function edit(Cotizacion $cotizacion): Response
    {
        Gate::authorize('update', $cotizacion);
        $cotizacion->load(['cliente:id,nombre,correo', 'lineas']);

        return Inertia::render('admin/comercial/cotizaciones/Formulario', [
            'cotizacion' => [
                'id' => $cotizacion->id,
                'folio' => $cotizacion->folioVersion(),
                'cliente' => ['id' => $cotizacion->cliente->id, 'nombre' => $cotizacion->cliente->nombre, 'detalle' => $cotizacion->cliente->correo],
                'titulo' => $cotizacion->titulo,
                'descripcion' => $cotizacion->descripcion,
                'condiciones' => $cotizacion->condiciones,
                'notas_internas' => $cotizacion->notas_internas,
                'vigente_hasta' => $cotizacion->vigente_hasta->format('Y-m-d'),
                'descuento_global' => $this->pesos($cotizacion->descuento_global_centavos),
                'lineas' => $cotizacion->lineas->map(fn (LineaCotizacion $l): array => [
                    'variante' => $l->variante_producto_id === null ? null : [
                        'id' => $l->variante_producto_id,
                        'nombre' => $l->descripcion,
                        'detalle' => $l->sku,
                        'precio_centavos' => $l->precio_lista_centavos,
                        'precio_incluye_impuestos' => $l->precio_incluye_impuestos,
                    ],
                    'concepto' => $l->concepto->value,
                    'descripcion' => $l->variante_producto_id === null ? $l->descripcion : '',
                    'precio' => $l->variante_producto_id === null ? (string) Importe::aPesos($l->precio_lista_centavos) : '',
                    'precio_incluye_impuestos' => $l->precio_incluye_impuestos,
                    'impuesto_id' => $l->impuesto_id === null ? '' : (string) $l->impuesto_id,
                    'cantidad' => Decimal::normalizar($l->cantidad),
                    'descuento' => $this->pesos($l->descuento_linea_centavos),
                    'personalizacion' => $l->respuestas_personalizacion,
                ])->all(),
            ],
            ...$this->opcionesFormulario(),
        ]);
    }

    public function update(GuardarCotizacionRequest $request, Cotizacion $cotizacion): RedirectResponse
    {
        /** @var User $usuario */
        $usuario = $request->user();
        $this->cotizaciones->actualizar($cotizacion, $request->cliente(), $request->datos(), $request->lineas(), $request->descuentoGlobal(), $usuario);
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Borrador actualizado.']);

        return to_route('admin.comercial.cotizaciones.show', $cotizacion);
    }

    public function enviar(Request $request, Cotizacion $cotizacion): RedirectResponse
    {
        Gate::authorize('enviar', $cotizacion);
        $datos = $request->validate(['correo' => ['nullable', 'email', 'max:255']]);
        /** @var User $usuario */
        $usuario = $request->user();
        $this->cotizaciones->enviar($cotizacion, $usuario, $datos['correo'] ?? null);
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Cotización enviada al cliente.']);

        return to_route('admin.comercial.cotizaciones.show', $cotizacion);
    }

    public function versionar(Request $request, Cotizacion $cotizacion): RedirectResponse
    {
        Gate::authorize('versionar', $cotizacion);
        /** @var User $usuario */
        $usuario = $request->user();
        $nueva = $this->cotizaciones->nuevaVersion($cotizacion, $usuario);
        Inertia::flash('toast', ['type' => 'success', 'message' => "Versión {$nueva->version} creada como borrador."]);

        return to_route('admin.comercial.cotizaciones.edit', $nueva);
    }

    public function cancelar(Request $request, Cotizacion $cotizacion): RedirectResponse
    {
        Gate::authorize('cancelar', $cotizacion);
        $datos = $request->validate(['motivo' => ['required', 'string', 'max:500']], ['motivo.required' => 'Indica el motivo de la cancelación.']);
        /** @var User $usuario */
        $usuario = $request->user();
        $this->cotizaciones->cancelar($cotizacion, $datos['motivo'], $usuario);
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Cotización cancelada.']);

        return to_route('admin.comercial.cotizaciones.show', $cotizacion);
    }

    public function convertir(Request $request, Cotizacion $cotizacion): RedirectResponse
    {
        Gate::authorize('convertir', $cotizacion);
        /** @var User $usuario */
        $usuario = $request->user();
        $cotizacion = $this->cotizaciones->convertir($cotizacion, $usuario);
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Pedido confirmado a partir de la cotización.']);

        return $usuario->can('comercial.pedidos.consultar') && $cotizacion->pedido_id !== null
            ? to_route('admin.comercial.pedidos.show', $cotizacion->pedido_id)
            : to_route('admin.comercial.cotizaciones.show', $cotizacion);
    }

    public function documento(Cotizacion $cotizacion): Response
    {
        Gate::authorize('view', $cotizacion);

        return Inertia::render('admin/comercial/cotizaciones/Documento', [
            'cotizacion' => $this->cotizacionDetalle($cotizacion, paraCliente: true),
            ...self::datosImpresion(),
        ]);
    }

    public function buscarClientes(Request $request): JsonResponse
    {
        abort_unless(Gate::any(['comercial.cotizaciones.crear']), 403);
        $buscar = trim((string) ($request->validate(['buscar' => ['nullable', 'string', 'max:100']])['buscar'] ?? ''));

        $clientes = Cliente::query()
            ->where('activo', true)
            ->when($buscar !== '', fn (Builder $q) => $q->where(fn (Builder $q) => $q
                ->where('nombre', 'like', "%{$buscar}%")
                ->orWhere('correo', 'like', "%{$buscar}%")
                ->orWhere('telefono', 'like', "%{$buscar}%")))
            ->orderBy('nombre')
            ->limit(20)
            ->get()
            ->map(fn (Cliente $c): array => ['id' => $c->id, 'nombre' => $c->nombre, 'detalle' => $c->correo ?? $c->telefono]);

        return response()->json(['resultados' => $clientes]);
    }

    public function buscarVariantes(Request $request): JsonResponse
    {
        abort_unless(Gate::any(['comercial.cotizaciones.crear']), 403);
        $buscar = trim((string) ($request->validate(['buscar' => ['nullable', 'string', 'max:100']])['buscar'] ?? ''));

        $variantes = VarianteProducto::query()
            ->with('producto:id,nombre,precio_incluye_impuestos')
            ->where('activo', true)
            ->whereHas('producto', fn (Builder $q) => $q->where('estado', '!=', EstadoProducto::Archivado))
            ->when($buscar !== '', fn (Builder $q) => $q->where(fn (Builder $q) => $q
                ->where('sku', 'like', "%{$buscar}%")
                ->orWhere('nombre', 'like', "%{$buscar}%")
                ->orWhereHas('producto', fn (Builder $q) => $q->where('nombre', 'like', "%{$buscar}%"))))
            ->orderBy('sku')
            ->limit(20)
            ->get()
            ->map(fn (VarianteProducto $v): array => [
                'id' => $v->id,
                'nombre' => trim(($v->producto->nombre ?? '').($v->nombre ? " · {$v->nombre}" : '')),
                'detalle' => $v->sku,
                'precio_centavos' => $v->precio_centavos,
                'precio_incluye_impuestos' => (bool) ($v->producto->precio_incluye_impuestos ?? false),
            ]);

        return response()->json(['resultados' => $variantes]);
    }

    /**
     * Emisor y leyenda no-CFDI del documento imprimible (también lo usa la consulta pública).
     *
     * @return array{emisor: array<string, string|null>, leyenda: string}
     */
    public static function datosImpresion(): array
    {
        return [
            'emisor' => array_intersect_key(app(ServicioConfiguracion::class)->grupo('empresa'), array_flip(['nombre_comercial', 'razon_social', 'rfc', 'domicilio_fiscal', 'telefono', 'correo_contacto'])),
            'leyenda' => self::LEYENDA_NO_CFDI,
        ];
    }

    private function pesos(int $centavos): string
    {
        return $centavos === 0 ? '' : (string) Importe::aPesos($centavos);
    }

    /**
     * @return array<string, mixed>
     */
    private function opcionesFormulario(): array
    {
        $politica = PoliticaPosventa::vigente();

        return [
            'impuestos' => Impuesto::query()->where('activo', true)->orderBy('nombre')->get()
                ->map(fn (Impuesto $i): array => ['valor' => (string) $i->id, 'etiqueta' => $i->nombre, 'tasa' => (string) $i->tasa])->values(),
            'conceptos' => array_map(fn (ConceptoLinea $c): array => ['valor' => $c->value, 'etiqueta' => $c->etiqueta()], [ConceptoLinea::Producto, ConceptoLinea::Servicio, ConceptoLinea::Envio]),
            'puedeDescontar' => request()->user()?->can('comercial.cotizaciones.autorizar_descuentos') ?? false,
            'politica' => [
                'dias_vigencia' => $politica->dias_vigencia_cotizacion,
                'condiciones' => $politica->condiciones_cotizacion,
            ],
        ];
    }
}
