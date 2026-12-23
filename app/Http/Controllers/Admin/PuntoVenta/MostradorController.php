<?php

namespace App\Http\Controllers\Admin\PuntoVenta;

use App\Actions\Catalogo\Importe;
use App\Actions\PuntoVenta\CancelarVentaMostrador;
use App\Actions\PuntoVenta\CotizarVentaMostrador;
use App\Actions\PuntoVenta\RegistrarVentaMostrador;
use App\Enums\EstadoProducto;
use App\Enums\EstadoVentaMostrador;
use App\Enums\TipoPagoMostrador;
use App\Http\Controllers\Admin\Comercial\VentaController;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Finanzas\MotivoRequest;
use App\Http\Requests\Admin\PuntoVenta\VentaMostradorRequest;
use App\Models\AplicacionPromocion;
use App\Models\Caja;
use App\Models\Cliente;
use App\Models\LineaVenta;
use App\Models\PagoSesionCaja;
use App\Models\SesionCaja;
use App\Models\User;
use App\Models\VarianteProducto;
use App\Models\VentaSesionCaja;
use App\Rules\CodigoBarras;
use App\Services\Configuracion\ServicioConfiguracion;
use App\Services\Inventario\ServicioInventario;
use App\Support\Decimal;
use App\Support\Formato;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Pantalla de venta de mostrador (POS), búsquedas, cotización en el servidor, registro, ticket imprimible y
 * cancelación por reversa. Nunca expone costos: ni en la búsqueda, ni en la cotización, ni en el ticket.
 */
class MostradorController extends Controller
{
    public function index(Request $request): Response
    {
        Gate::authorize('punto_venta.vender');
        /** @var User $usuario */
        $usuario = $request->user();
        $sesion = SesionCaja::query()->with('caja')->where('usuario_abierto_id', $usuario->id)->first();

        return Inertia::render('admin/punto-venta/Mostrador', [
            'sesion' => $sesion === null ? null : [
                'id' => $sesion->id,
                'folio' => $sesion->folio,
                'abierta_en' => Formato::fechaHora($sesion->abierta_en),
                'caja' => [
                    'id' => $sesion->caja->id,
                    'nombre' => $sesion->caja->nombre,
                    'tarjeta' => $sesion->caja->cuenta_tarjeta_id !== null,
                    'transferencia' => $sesion->caja->cuenta_transferencia_id !== null,
                ],
            ],
            'recientes' => $sesion === null ? [] : VentaSesionCaja::query()->with('venta:id,folio,total_centavos,reconocida_en')
                ->where('sesion_caja_id', $sesion->id)->orderByDesc('id')->limit(8)->get()
                ->map(fn (VentaSesionCaja $v): array => [
                    'id' => $v->id,
                    'folio' => $v->venta->folio,
                    'hora' => Formato::fechaHora($v->venta->reconocida_en),
                    'total_centavos' => $v->venta->total_centavos,
                    'estado' => $v->estado->value,
                    'estado_etiqueta' => $v->estado->etiqueta(),
                ]),
            'puedeDescontar' => $usuario->can('punto_venta.descuentos.aplicar'),
            'puedeAbrir' => $usuario->can('create', SesionCaja::class),
            'hayCajas' => Caja::query()->where('activa', true)->exists(),
        ]);
    }

    /**
     * Variantes vendibles para el lector o la búsqueda. Una coincidencia exacta de SKU va primero. Incluye la
     * existencia en el almacén de la caja; nunca costos.
     */
    public function variantes(Request $request, SesionCaja $sesion, ServicioInventario $inventario): JsonResponse
    {
        Gate::authorize('vender', $sesion);
        $buscar = trim((string) ($request->validate(['buscar' => ['nullable', 'string', 'max:100']])['buscar'] ?? ''));
        $sesion->loadMissing('caja.almacen');

        $codigoBarras = CodigoBarras::normalizar($buscar);
        $esExacta = fn (VarianteProducto $v): bool => mb_strtoupper($v->sku) === mb_strtoupper($buscar)
            || ($v->codigo_barras !== null && $codigoBarras !== '' && $v->codigo_barras === $codigoBarras);

        $variantes = VarianteProducto::query()
            ->with(['producto:id,nombre,estado,precio_incluye_impuestos', 'articulo'])
            ->where('activo', true)
            ->whereHas('producto', fn (Builder $q) => $q->where('estado', '!=', EstadoProducto::Archivado))
            ->when($buscar !== '', fn (Builder $q) => $q->where(fn (Builder $q) => $q
                ->where('sku', $buscar)
                ->orWhere('codigo_barras', $codigoBarras)
                ->orWhere('sku', 'like', "%{$buscar}%")
                ->orWhere('nombre', 'like', "%{$buscar}%")
                ->orWhereHas('producto', fn (Builder $q) => $q->where('nombre', 'like', "%{$buscar}%")))
                // Las coincidencias exactas (lector de código) van primero aunque haya más de 20 resultados.
                ->orderByRaw('CASE WHEN sku = ? OR codigo_barras = ? THEN 0 ELSE 1 END', [$buscar, $codigoBarras]))
            ->orderBy('sku')
            ->limit(20)
            ->get()
            ->sortBy(fn (VarianteProducto $v): int => $esExacta($v) ? 0 : 1)
            ->values();
        // Lo vendible en mostrador: existencias de la caja menos lo apartado para pedidos y órdenes de producción.
        $disponibles = $inventario->disponiblesParaReserva(
            $variantes->pluck('articulo_inventario_id')->filter()->map(fn ($id): int => (int) $id)->values()->all(),
            $sesion->caja->almacen,
        );
        $variantes = $variantes
            ->map(fn (VarianteProducto $v): array => [
                'id' => $v->id,
                'nombre' => trim(($v->producto->nombre ?? '').($v->nombre ? " · {$v->nombre}" : '')),
                'detalle' => $v->codigo_barras !== null ? "{$v->sku} · {$v->codigo_barras}" : $v->sku,
                'sku' => $v->sku,
                'codigo_barras' => $v->codigo_barras,
                'exacta' => $esExacta($v),
                'precio_centavos' => $v->precio_centavos,
                'existencia' => $v->articulo_inventario_id !== null ? ($disponibles[(int) $v->articulo_inventario_id] ?? Decimal::normalizar('0')) : null,
            ]);

        return response()->json(['resultados' => $variantes]);
    }

    public function clientes(Request $request): JsonResponse
    {
        Gate::authorize('punto_venta.vender');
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

    public function cotizar(VentaMostradorRequest $request, SesionCaja $sesion, CotizarVentaMostrador $cotizar): JsonResponse
    {
        $lineas = $request->lineas();

        if (array_sum(array_column($lineas, 'descuento_manual_centavos')) > 0 && ! ($request->user()?->can('punto_venta.descuentos.aplicar') ?? false)) {
            return response()->json(['message' => 'No tienes autorización para otorgar descuentos manuales.', 'errors' => ['lineas' => ['No tienes autorización para otorgar descuentos manuales.']]], 422);
        }

        $cotizacion = $cotizar->ejecutar($lineas, $request->cupones(), $request->cliente());
        $importes = $cotizacion['importes'];

        return response()->json([
            'lineas' => array_map(fn (array $l): array => [
                'indice' => $l['orden'],
                'descripcion' => $l['descripcion'],
                'sku' => $l['sku'],
                'cantidad' => Decimal::normalizar($l['cantidad']),
                'precio_lista_centavos' => $l['precio_lista_centavos'],
                'descuento_centavos' => $l['descuento_linea_centavos'],
                'total_centavos' => $l['total_centavos'],
            ], $importes['lineas']),
            'subtotal_centavos' => $importes['subtotal_centavos'],
            'impuesto_centavos' => $importes['impuesto_centavos'],
            'total_centavos' => $importes['total_centavos'],
            'descuento_promociones_centavos' => $cotizacion['promociones']->descuentoTotalCentavos,
            'promociones' => array_map(fn ($a): array => ['nombre' => $a->nombre, 'cupon' => $a->codigoCupon, 'descuento_centavos' => $a->descuentoCentavos], $cotizacion['promociones']->aplicadas),
            'avisos' => [
                ...array_map(fn (string $c): string => "Cupón no válido: {$c}.", $cotizacion['codigos_invalidos']),
                ...array_values(array_map(
                    fn ($r): string => "Cupón {$r->codigoCupon}: {$r->motivo}",
                    array_filter($cotizacion['promociones']->rechazadas, fn ($r): bool => $r->codigoCupon !== null),
                )),
            ],
        ]);
    }

    public function store(VentaMostradorRequest $request, SesionCaja $sesion, RegistrarVentaMostrador $registrar): RedirectResponse
    {
        /** @var User $usuario */
        $usuario = $request->user();
        $ticket = $registrar->ejecutar(
            $sesion, $request->lineas(), $request->pagos(), $usuario, $request->string('clave_idempotencia')->toString(),
            $request->cliente(), $request->cupones(),
        );
        $ticket->loadMissing('venta:id,folio');
        $cambio = (int) PagoSesionCaja::query()->where('venta_sesion_caja_id', $ticket->id)->sum('cambio_centavos');
        Inertia::flash('toast', ['type' => 'success', 'message' => "Venta {$ticket->venta->folio} registrada.".($cambio > 0 ? ' Cambio: $'.Importe::aPesos($cambio).'.' : '')]);

        return to_route('admin.punto-venta.tickets.show', $ticket);
    }

    public function ticket(Request $request, VentaSesionCaja $ticket): Response
    {
        Gate::authorize('view', $ticket);
        /** @var User $usuario */
        $usuario = $request->user();
        $ticket->load(['venta.lineas', 'venta.cliente', 'sesion.caja', 'sesion.usuario:id,name', 'pagos']);
        $venta = $ticket->venta;
        $promociones = AplicacionPromocion::query()->with('promocion:id,nombre')->where('venta_id', $venta->id)->get()
            ->groupBy('promocion_id')
            ->map(fn ($grupo): array => ['nombre' => $grupo->first()->promocion->nombre ?? '—', 'descuento_centavos' => (int) $grupo->sum('descuento_centavos')])
            ->values();

        return Inertia::render('admin/punto-venta/Ticket', [
            'ticket' => [
                'id' => $ticket->id,
                'folio' => $venta->folio,
                'fecha' => Formato::fechaHora($venta->reconocida_en),
                'estado' => $ticket->estado->value,
                'estado_etiqueta' => $ticket->estado->etiqueta(),
                'motivo_cancelacion' => $ticket->motivo_cancelacion,
                'caja' => $ticket->sesion->caja->nombre,
                'sesion' => $ticket->sesion->folio,
                'sesion_id' => $ticket->sesion_caja_id,
                'cajero' => $ticket->sesion->usuario->name ?? '—',
                'cliente' => $venta->cliente->nombre ?? 'Público en general',
                'importe_bruto_centavos' => $venta->importe_bruto_centavos,
                'descuento_centavos' => $venta->descuento_centavos,
                'subtotal_centavos' => $venta->subtotal_centavos,
                'impuesto_centavos' => $venta->impuesto_centavos,
                'total_centavos' => $venta->total_centavos,
            ],
            'lineas' => $venta->lineas->sortBy('id')->values()->map(fn (LineaVenta $l): array => [
                'id' => $l->id,
                'descripcion' => $l->descripcion,
                'sku' => $l->sku,
                'cantidad' => Decimal::normalizar($l->cantidad),
                'descuento_centavos' => $l->descuento_centavos,
                'total_centavos' => $l->total_centavos,
            ]),
            'pagos' => $ticket->pagos->sortBy('id')->values()->map(fn (PagoSesionCaja $p): array => [
                'id' => $p->id,
                'tipo' => $p->tipo->value,
                'es_reembolso' => $p->tipo === TipoPagoMostrador::Reembolso,
                'metodo' => $p->metodo->etiqueta(),
                'monto_centavos' => $p->monto_centavos,
                'recibido_centavos' => $p->efectivo_recibido_centavos,
                'cambio_centavos' => $p->cambio_centavos,
                'referencia' => $p->referencia,
            ]),
            'promociones' => $promociones,
            'emisor' => array_intersect_key(app(ServicioConfiguracion::class)->grupo('empresa'), array_flip(['nombre_comercial', 'razon_social', 'rfc', 'domicilio_fiscal', 'telefono', 'correo_contacto'])),
            'leyenda' => VentaController::LEYENDA_NO_CFDI,
            'puedeCancelar' => $usuario->can('cancelar', $ticket),
            'cancelada' => $ticket->estado === EstadoVentaMostrador::Cancelada,
        ]);
    }

    public function cancelar(MotivoRequest $request, VentaSesionCaja $ticket, CancelarVentaMostrador $cancelar): RedirectResponse
    {
        /** @var User $usuario */
        $usuario = $request->user();
        $cancelar->ejecutar($ticket, $request->motivo(), $usuario);
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Venta cancelada con nota de crédito y reembolso.']);

        return to_route('admin.punto-venta.tickets.show', $ticket);
    }
}
