<?php

namespace App\Http\Controllers\Admin\Comercial;

use App\Actions\Catalogo\Importe;
use App\Actions\Comercial\EntregarPedido;
use App\Actions\Comercial\GestionarPedidos;
use App\Actions\Finanzas\RegistrarCobroCliente;
use App\Actions\Produccion\CancelarPedidoConProduccion;
use App\Enums\CanalPedido;
use App\Enums\ConceptoLinea;
use App\Enums\EstadoFabricacionPedido;
use App\Enums\EstadoPagoPedido;
use App\Enums\EstadoPedido;
use App\Http\Controllers\Admin\Finanzas\Concerns\PresentaRegistros;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Comercial\CancelarPedidoRequest;
use App\Http\Requests\Admin\Comercial\EntregarPedidoRequest;
use App\Http\Requests\Admin\Comercial\GuardarPedidoRequest;
use App\Http\Requests\Admin\Finanzas\RegistrarPagoRequest;
use App\Models\Almacen;
use App\Models\AplicacionPromocion;
use App\Models\DocumentoSaldo;
use App\Models\EventoPedido;
use App\Models\Impuesto;
use App\Models\LineaPedido;
use App\Models\OrdenProduccion;
use App\Models\Pago;
use App\Models\Pedido;
use App\Models\User;
use App\Models\UsoCupon;
use App\Models\Venta;
use App\Support\Decimal;
use App\Support\Formato;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Pedidos administrativos. Los importes los calcula `CalcularImportesPedido`; la venta nace solo al entregar.
 * Cada acción se autoriza con `PedidoPolicy` (permiso + estado).
 */
class PedidoController extends Controller
{
    use PresentaRegistros;

    public function __construct(private readonly GestionarPedidos $pedidos) {}

    public function index(Request $request): Response
    {
        Gate::authorize('viewAny', Pedido::class);

        $filtros = $request->validate([
            'buscar' => ['nullable', 'string', 'max:80'],
            'estado' => ['nullable', Rule::enum(EstadoPedido::class)],
            'estado_pago' => ['nullable', Rule::enum(EstadoPagoPedido::class)],
            'canal' => ['nullable', Rule::enum(CanalPedido::class)],
        ]);

        $pedidos = Pedido::query()
            ->with('cliente:id,nombre')
            ->when($filtros['buscar'] ?? null, fn (Builder $q, string $buscar) => $q->where(fn (Builder $q) => $q
                ->where('folio', 'like', '%'.mb_strtoupper($buscar).'%')
                ->orWhereHas('cliente', fn (Builder $q) => $q->where('nombre', 'like', "%{$buscar}%"))))
            ->when($filtros['estado'] ?? null, fn (Builder $q, string $v) => $q->where('estado', $v))
            ->when($filtros['estado_pago'] ?? null, fn (Builder $q, string $v) => $q->where('estado_pago', $v))
            ->when($filtros['canal'] ?? null, fn (Builder $q, string $v) => $q->where('canal', $v))
            ->orderByDesc('id')
            ->paginate(25)
            ->withQueryString()
            ->through(fn (Pedido $p): array => [
                'id' => $p->id,
                'folio' => $p->folio,
                'cliente' => $p->cliente->nombre ?? '—',
                'canal' => $p->canal->etiqueta(),
                'estado' => $p->estado->value,
                'estado_etiqueta' => $p->estado->etiqueta(),
                'estado_pago' => $p->estado_pago->value,
                'estado_pago_etiqueta' => $p->estado_pago->etiqueta(),
                'estado_entrega_etiqueta' => $p->estado_entrega->etiqueta(),
                'fecha' => Formato::fechaHora($p->created_at),
                'total_centavos' => $p->total_centavos,
            ]);

        return Inertia::render('admin/comercial/pedidos/Index', [
            'pedidos' => $pedidos,
            'filtros' => [
                'buscar' => $filtros['buscar'] ?? '',
                'estado' => $filtros['estado'] ?? '',
                'estado_pago' => $filtros['estado_pago'] ?? '',
                'canal' => $filtros['canal'] ?? '',
            ],
            'estados' => EstadoPedido::opciones(),
            'estadosPago' => EstadoPagoPedido::opciones(),
            'canales' => CanalPedido::opciones(),
            'puedeCrear' => $request->user()?->can('create', Pedido::class) ?? false,
        ]);
    }

    public function create(): Response
    {
        Gate::authorize('create', Pedido::class);

        return Inertia::render('admin/comercial/pedidos/Formulario', ['pedido' => null, ...$this->opcionesFormulario()]);
    }

    public function store(GuardarPedidoRequest $request): RedirectResponse
    {
        /** @var User $usuario */
        $usuario = $request->user();
        $pedido = $this->pedidos->crear($request->cliente(), CanalPedido::Administrativo, $request->lineas(), $request->descuentoGlobal(), $usuario, $request->datos());

        Inertia::flash('toast', ['type' => 'success', 'message' => "Pedido {$pedido->folio} guardado como borrador."]);

        return to_route('admin.comercial.pedidos.show', $pedido);
    }

    public function edit(Pedido $pedido): Response
    {
        Gate::authorize('update', $pedido);
        $pedido->load(['cliente:id,nombre,correo', 'lineas.variante.producto:id,nombre']);

        return Inertia::render('admin/comercial/pedidos/Formulario', [
            'pedido' => [
                'id' => $pedido->id,
                'folio' => $pedido->folio,
                'cliente' => ['id' => $pedido->cliente->id, 'nombre' => $pedido->cliente->nombre, 'detalle' => $pedido->cliente->correo],
                'descuento_global' => $this->pesos($pedido->descuento_global_centavos),
                'notas' => $pedido->notas,
                'notas_internas' => $pedido->notas_internas,
                'lineas' => $pedido->lineas->map(fn (LineaPedido $l): array => [
                    'variante' => $l->variante === null ? null : [
                        'id' => $l->variante->id,
                        'nombre' => $l->descripcion,
                        'detalle' => $l->sku,
                        'precio_centavos' => $l->precio_lista_centavos,
                        'precio_incluye_impuestos' => $l->precio_incluye_impuestos,
                    ],
                    'concepto' => $l->concepto->value,
                    'descripcion' => $l->variante === null ? $l->descripcion : '',
                    'precio' => $l->variante === null ? $this->pesos($l->precio_lista_centavos) : '',
                    'precio_incluye_impuestos' => $l->precio_incluye_impuestos,
                    'impuesto_id' => $l->impuesto_id === null ? '' : (string) $l->impuesto_id,
                    'cantidad' => Decimal::normalizar($l->cantidad),
                    'descuento' => $this->pesos($l->descuento_linea_centavos),
                ])->all(),
            ],
            ...$this->opcionesFormulario(),
        ]);
    }

    public function update(GuardarPedidoRequest $request, Pedido $pedido): RedirectResponse
    {
        /** @var User $usuario */
        $usuario = $request->user();
        $this->pedidos->actualizar($pedido, $request->cliente(), $request->lineas(), $request->descuentoGlobal(), $usuario, $request->datos());

        Inertia::flash('toast', ['type' => 'success', 'message' => "Pedido {$pedido->folio} actualizado."]);

        return to_route('admin.comercial.pedidos.show', $pedido);
    }

    public function show(Request $request, Pedido $pedido): Response
    {
        Gate::authorize('view', $pedido);
        /** @var User $usuario */
        $usuario = $request->user();
        $pedido->load(['cliente', 'lineas.ordenesProduccion:id,linea_pedido_id,folio,estado',  'eventos.usuario:id,name', 'ventas', 'pagos.cuenta:id,nombre']);
        $verCostos = $usuario->can('comercial.costos.consultar');

        $ventaIds = $pedido->ventas->pluck('id');
        $porCobrar = (int) DocumentoSaldo::query()->where('origen_type', (new Venta)->getMorphClass())->whereIn('origen_id', $ventaIds)->sum('saldo_centavos');

        return Inertia::render('admin/comercial/pedidos/Detalle', [
            'pedido' => [
                'id' => $pedido->id,
                'folio' => $pedido->folio,
                'cliente' => ['id' => $pedido->cliente->id, 'nombre' => $pedido->cliente->nombre],
                'canal' => $pedido->canal->etiqueta(),
                'estado' => $pedido->estado->value,
                'estado_etiqueta' => $pedido->estado->etiqueta(),
                'estado_pago' => $pedido->estado_pago->value,
                'estado_pago_etiqueta' => $pedido->estado_pago->etiqueta(),
                'estado_fabricacion' => $pedido->estado_fabricacion->value,
                'estado_fabricacion_etiqueta' => $pedido->estado_fabricacion->etiqueta(),
                'estado_entrega' => $pedido->estado_entrega->value,
                'estado_entrega_etiqueta' => $pedido->estado_entrega->etiqueta(),
                'importe_bruto_centavos' => $pedido->importe_bruto_centavos,
                'descuento_centavos' => $pedido->descuento_centavos,
                'subtotal_centavos' => $pedido->subtotal_centavos,
                'impuesto_centavos' => $pedido->impuesto_centavos,
                'total_centavos' => $pedido->total_centavos,
                'notas' => $pedido->notas,
                'notas_internas' => $pedido->notas_internas,
                'direccion_entrega' => $pedido->direccion_entrega,
                'creado' => Formato::fechaHora($pedido->created_at),
                'confirmado' => Formato::fechaHora($pedido->confirmado_en),
                'entregado' => Formato::fechaHora($pedido->entregado_en),
                'motivo_cancelacion' => $pedido->motivo_cancelacion,
            ],
            'lineas' => $pedido->lineas->sortBy('orden')->values()->map(fn (LineaPedido $l): array => [
                'id' => $l->id,
                'descripcion' => $l->descripcion,
                'sku' => $l->sku,
                'concepto' => $l->concepto->etiqueta(),
                'cantidad' => Decimal::normalizar($l->cantidad),
                'cantidad_entregada' => Decimal::normalizar($l->cantidad_entregada),
                'pendiente' => Decimal::restar(Decimal::normalizar($l->cantidad), Decimal::normalizar($l->cantidad_entregada)),
                'precio_lista_centavos' => $l->precio_lista_centavos,
                'descuento_centavos' => $l->descuento_centavos,
                'subtotal_centavos' => $l->subtotal_centavos,
                'impuesto_centavos' => $l->impuesto_centavos,
                'total_centavos' => $l->total_centavos,
                'personalizacion' => $l->personalizacion,
                'fabricable' => $l->variante_producto_id !== null,
                'ordenes_produccion' => $l->ordenesProduccion->map(fn (OrdenProduccion $o): array => [
                    'id' => $o->id,
                    'folio' => $o->folio,
                    'estado' => $o->estado->etiqueta(),
                ])->values()->all(),
                ...($verCostos ? ['costo_unitario_estimado_centavos' => $l->costo_unitario_estimado_centavos] : []),
            ]),
            'eventos' => $pedido->eventos->sortByDesc('id')->values()->map(fn (EventoPedido $e): array => [
                'id' => $e->id,
                'descripcion' => $e->descripcion,
                'usuario' => $e->usuario?->name,
                'fecha' => Formato::fechaHora($e->ocurrio_en),
            ]),
            'pagos' => $pedido->pagos->sortBy('id')->values()->map(fn (Pago $p): array => $this->pagoFila($p)),
            'ventas' => $pedido->ventas->map(fn (Venta $v): array => [
                'id' => $v->id,
                'folio' => $v->folio,
                'fecha' => Formato::fechaHora($v->reconocida_en),
                'total_centavos' => $v->total_centavos,
            ]),
            'promociones' => $this->promocionesDelPedido($pedido),
            'saldos' => [
                'por_cobrar_centavos' => $porCobrar,
                'saldo_a_favor_centavos' => (int) $pedido->pagos->where('estado.value', 'registrado')->sum('saldo_no_aplicado_centavos'),
            ],
            'permisos' => [
                'editar' => $usuario->can('update', $pedido),
                'confirmar' => $usuario->can('confirmar', $pedido),
                'cancelar' => $usuario->can('cancelar', $pedido),
                'entregar' => $usuario->can('entregar', $pedido),
                'fabricacion' => $usuario->can('cambiarFabricacion', $pedido),
                'cobrar' => $usuario->can('registrarCobro', $pedido),
                'planificar_produccion' => $usuario->can('produccion.ordenes.planificar') && $pedido->estado === EstadoPedido::Confirmado,
                'ver_costos' => $verCostos,
            ],
            'opciones' => [
                'cuentas' => $this->opcionesCuentas(),
                'metodos' => $this->opcionesMetodos(),
                'impuestos' => $this->opcionesImpuestos(),
                'almacenes' => Almacen::query()->where('activo', true)->orderByDesc('es_predeterminado')->orderBy('nombre')->get()
                    ->map(fn (Almacen $a): array => ['valor' => (string) $a->id, 'etiqueta' => $a->nombre])->all(),
                'fabricacion' => array_map(
                    fn (EstadoFabricacionPedido $e): array => ['valor' => $e->value, 'etiqueta' => $e->etiqueta()],
                    $pedido->estado_fabricacion->transicionesPermitidas(),
                ),
                'hoy' => $this->hoyComercial(),
            ],
        ]);
    }

    /**
     * Desglose de promociones y cupones aplicados (origen de los descuentos de línea): uno por promoción, con el
     * cupón y el estado de su uso.
     *
     * @return list<array{promocion: string, cupon: string|null, descuento_centavos: int, lineas: int, estado: string, estado_etiqueta: string, estado_cupon: string|null}>
     */
    private function promocionesDelPedido(Pedido $pedido): array
    {
        $aplicaciones = AplicacionPromocion::query()->with('promocion:id,nombre')->where('pedido_id', $pedido->id)->orderBy('id')->get();
        $usos = UsoCupon::query()->with('cupon:id,codigo')->where('pedido_id', $pedido->id)->get()->keyBy('promocion_id');

        return array_values($aplicaciones->groupBy('promocion_id')->map(function (Collection $grupo) use ($usos): array {
            /** @var AplicacionPromocion $primera */
            $primera = $grupo->first();
            $uso = $usos->get($primera->promocion_id);

            return [
                'promocion' => $primera->promocion->nombre,
                'cupon' => $uso?->cupon->codigo,
                'descuento_centavos' => (int) $grupo->sum('descuento_centavos'),
                'lineas' => $grupo->count(),
                'estado' => $primera->estado->value,
                'estado_etiqueta' => $primera->estado->etiqueta(),
                'estado_cupon' => $uso?->estado->etiqueta(),
            ];
        })->all());
    }

    public function confirmar(Request $request, Pedido $pedido): RedirectResponse
    {
        Gate::authorize('confirmar', $pedido);
        /** @var User $usuario */
        $usuario = $request->user();
        $this->pedidos->confirmar($pedido, $usuario);

        return $this->volver($pedido, "Pedido {$pedido->folio} confirmado.");
    }

    /**
     * Cancela el pedido y, en la misma transacción, sus órdenes de producción activas (E07-B).
     */
    public function cancelar(CancelarPedidoRequest $request, Pedido $pedido, CancelarPedidoConProduccion $cancelar): RedirectResponse
    {
        /** @var User $usuario */
        $usuario = $request->user();
        $cancelar->ejecutar($pedido, $request->string('motivo')->trim()->toString(), $usuario, $request->cargo(), $request->string('clave_idempotencia')->toString());

        return $this->volver($pedido, "Pedido {$pedido->folio} cancelado.");
    }

    public function fabricacion(Request $request, Pedido $pedido): RedirectResponse
    {
        Gate::authorize('cambiarFabricacion', $pedido);
        $datos = $request->validate(['estado_fabricacion' => ['required', Rule::enum(EstadoFabricacionPedido::class)]]);
        /** @var User $usuario */
        $usuario = $request->user();
        $this->pedidos->cambiarFabricacion($pedido, EstadoFabricacionPedido::from($datos['estado_fabricacion']), $usuario);

        return $this->volver($pedido, 'Estado de fabricación actualizado.');
    }

    public function entregar(EntregarPedidoRequest $request, Pedido $pedido, EntregarPedido $entregar): RedirectResponse
    {
        /** @var User $usuario */
        $usuario = $request->user();
        $almacen = $request->filled('almacen_id') ? Almacen::query()->find($request->integer('almacen_id')) : null;
        $venta = $entregar->ejecutar($pedido, $usuario, $request->string('clave_idempotencia')->toString(), $request->cantidades(), $almacen, fechaVencimiento: $request->fechaVencimiento());

        return $this->volver($pedido, "Entrega registrada: venta {$venta->folio}.");
    }

    public function cobrar(RegistrarPagoRequest $request, Pedido $pedido, RegistrarCobroCliente $cobros): RedirectResponse
    {
        /** @var User $usuario */
        $usuario = $request->user();
        $datos = $request->datosPago();
        $pago = $cobros->ejecutar($datos['cuenta'], $datos['metodo'], $datos['monto'], $datos['fecha'], 'manual:'.$datos['clave'], $usuario, $pedido, referencia: $datos['referencia'], notas: $datos['notas']);

        return $this->volver($pedido, "Cobro {$pago->folio} registrado.");
    }

    private function volver(Pedido $pedido, string $mensaje): RedirectResponse
    {
        Inertia::flash('toast', ['type' => 'success', 'message' => $mensaje]);

        return to_route('admin.comercial.pedidos.show', $pedido);
    }

    private function pesos(int $centavos): string
    {
        return $centavos === 0 ? '' : (string) Importe::aPesos($centavos);
    }

    /**
     * @return list<array{valor: string, etiqueta: string, tasa: string}>
     */
    private function opcionesImpuestos(): array
    {
        return array_values(Impuesto::query()->where('activo', true)->orderBy('nombre')->get()
            ->map(fn (Impuesto $i): array => ['valor' => (string) $i->id, 'etiqueta' => $i->nombre, 'tasa' => (string) $i->tasa])
            ->all());
    }

    /**
     * @return array<string, mixed>
     */
    private function opcionesFormulario(): array
    {
        return [
            'impuestos' => $this->opcionesImpuestos(),
            'conceptos' => array_map(fn (ConceptoLinea $c): array => ['valor' => $c->value, 'etiqueta' => $c->etiqueta()], [ConceptoLinea::Servicio, ConceptoLinea::Envio]),
            'puedeDescontar' => request()->user()?->can('comercial.pedidos.autorizar_descuentos') ?? false,
        ];
    }
}
