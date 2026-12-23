<?php

namespace App\Http\Controllers\Cuenta;

use App\Actions\Tienda\ClienteDeUsuario;
use App\Enums\DireccionPago;
use App\Enums\EstadoIntentoPago;
use App\Enums\EstadoPago;
use App\Enums\EstadoPedido;
use App\Enums\MetodoIntentoPago;
use App\Http\Controllers\Controller;
use App\Models\Cliente;
use App\Models\IntentoPago;
use App\Models\Pago;
use App\Models\Pedido;
use App\Models\User;
use App\Services\Tienda\PresentadorPedidoCliente;
use App\Support\Formato;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Portal del cliente: pedidos, comprobantes y pagos. Todo se filtra por el cliente del usuario autenticado; un id
 * de otro cliente responde 404 (no revela su existencia). No se muestran borradores sin intento de pago.
 */
class ComprasController extends Controller
{
    public function __construct(
        private readonly ClienteDeUsuario $clientes,
        private readonly PresentadorPedidoCliente $presentador,
    ) {}

    /**
     * Resumen para la página de inicio del portal (se consulta con `useHttp`).
     */
    public function resumen(Request $request): JsonResponse
    {
        $cliente = $this->cliente($request);

        if ($cliente === null) {
            return response()->json(['pedidosActivos' => 0, 'referenciasPendientes' => 0, 'ultimoPedido' => null]);
        }

        $ultimo = $this->pedidos($cliente)->with('envio')->latest('id')->first();

        return response()->json([
            'pedidosActivos' => $this->pedidos($cliente)->whereIn('estado', [EstadoPedido::Borrador->value, EstadoPedido::Confirmado->value])->count(),
            'referenciasPendientes' => $this->referenciasPendientes($cliente)->count(),
            'ultimoPedido' => $ultimo !== null ? $this->presentador->resumen($ultimo) : null,
        ]);
    }

    public function index(Request $request): Response
    {
        $cliente = $this->cliente($request);
        $pedidos = $cliente === null ? null : $this->pedidos($cliente)->with('envio')->latest('id')->paginate(10)->withQueryString();

        return Inertia::render('cuenta/pedidos/Index', [
            'pedidos' => $pedidos === null
                ? ['data' => [], 'links' => [], 'current_page' => 1, 'last_page' => 1, 'total' => 0]
                : $pedidos->through(fn (Pedido $pedido): array => $this->presentador->resumen($pedido)),
        ]);
    }

    public function show(Request $request, int $pedido): Response
    {
        $pedido = $this->pedidoPropio($request, $pedido);
        $pagable = $pedido->estado === EstadoPedido::Borrador && ! $pedido->intentosPago()->where('estado', EstadoIntentoPago::Completado)->exists();

        return Inertia::render('cuenta/pedidos/Show', [
            'pedido' => $this->presentador->detalle($pedido),
            'pagoUrl' => $pagable ? route('tienda.pagos.show', $pedido->id) : null,
            'comprobanteUrl' => route('cuenta.pedidos.comprobante', $pedido->id),
        ]);
    }

    /**
     * Comprobante de compra imprimible. No es un CFDI (la facturación fiscal no está implementada).
     */
    public function comprobante(Request $request, int $pedido): Response
    {
        $pedido = $this->pedidoPropio($request, $pedido);
        $pagos = Pago::query()->where('pedido_id', $pedido->id)->where('direccion', DireccionPago::Entrada->value)->where('estado', EstadoPago::Registrado->value)->orderBy('fecha_pago')->get();

        return Inertia::render('cuenta/pedidos/Comprobante', [
            'pedido' => $this->presentador->detalle($pedido),
            'cliente' => ['nombre' => $pedido->cliente->nombre, 'correo' => $pedido->cliente->correo],
            'cobros' => array_values($pagos->map(fn (Pago $pago): array => [
                'id' => $pago->id,
                'folio' => $pago->folio,
                'fecha' => Formato::fechaHora($pago->fecha_pago),
                'metodo' => $pago->metodo->etiqueta(),
                'montoCentavos' => $pago->monto_centavos,
            ])->all()),
            'emitido' => Formato::fechaHora(CarbonImmutable::now()),
            'negocio' => config('app.name'),
        ]);
    }

    public function pagos(Request $request): Response
    {
        $cliente = $this->cliente($request);
        $intentos = $cliente === null ? collect() : IntentoPago::query()
            ->with('pedido')
            ->whereHas('pedido', fn ($q) => $q->where('cliente_id', $cliente->id))
            ->latest('id')
            ->limit(50)
            ->get();

        return Inertia::render('cuenta/pagos/Index', [
            'pagos' => array_values($intentos->map(fn (IntentoPago $intento): array => $this->presentador->intento($intento, $intento->pedido))->all()),
        ]);
    }

    private function cliente(Request $request): ?Cliente
    {
        /** @var User $usuario */
        $usuario = $request->user();

        return $this->clientes->obtener($usuario);
    }

    /**
     * Pedidos visibles para el cliente: todos menos los borradores sin intento de pago (checkout abandonado).
     *
     * @return Builder<Pedido>
     */
    private function pedidos(Cliente $cliente): Builder
    {
        return Pedido::query()
            ->where('cliente_id', $cliente->id)
            ->where(fn ($q) => $q->where('estado', '!=', EstadoPedido::Borrador->value)->orWhereHas('intentosPago')->orWhereHas('envio'));
    }

    /**
     * @return Builder<IntentoPago>
     */
    private function referenciasPendientes(Cliente $cliente): Builder
    {
        return IntentoPago::query()
            ->whereHas('pedido', fn ($q) => $q->where('cliente_id', $cliente->id))
            ->whereIn('metodo', [MetodoIntentoPago::Tienda->value, MetodoIntentoPago::Spei->value])
            ->where('estado', EstadoIntentoPago::Pendiente->value)
            ->where('vence_en', '>', CarbonImmutable::now());
    }

    private function pedidoPropio(Request $request, int $pedido): Pedido
    {
        $cliente = $this->cliente($request);
        abort_if($cliente === null, 404);

        return $this->pedidos($cliente)->with('cliente')->findOrFail($pedido);
    }
}
