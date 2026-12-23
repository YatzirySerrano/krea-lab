<?php

namespace App\Http\Controllers\Tienda;

use App\Actions\Tienda\ConfirmarIntentoPago;
use App\Actions\Tienda\IniciarPagoPedido;
use App\Actions\Tienda\PromocionesPedidoTienda;
use App\Actions\Tienda\ReabrirCarritoDePedido;
use App\Enums\CanalPedido;
use App\Enums\EstadoIntentoPago;
use App\Enums\EstadoPedido;
use App\Enums\MetodoIntentoPago;
use App\Http\Controllers\Controller;
use App\Models\ConfiguracionPasarela;
use App\Models\IntentoPago;
use App\Models\Pedido;
use App\Models\User;
use App\Providers\PagosServiceProvider;
use App\Services\Pagos\DiscrepanciaPagoPasarela;
use App\Services\Pagos\ErrorPasarela;
use App\Services\Pagos\PasarelaPagos;
use App\Services\Pagos\SimuladorPasarela;
use App\Services\Tienda\PresentadorPedidoCliente;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

/**
 * Pago de un pedido de la tienda. Solo el cliente dueño del pedido (404 para cualquier otro).
 *
 * La página de resultado nunca marca pagado por la redirección: consulta el cargo (`ConfirmarIntentoPago`) y
 * muestra el estado que reporta la pasarela.
 */
class PagoController extends Controller
{
    public function __construct(
        private readonly PresentadorPedidoCliente $presentador,
        private readonly PasarelaPagos $pasarela,
        private readonly PromocionesPedidoTienda $promociones,
    ) {}

    public function show(Request $request, int $pedido): Response|RedirectResponse
    {
        $pedido = $this->pedidoPropio($request, $pedido);

        if ($pedido->estado !== EstadoPedido::Borrador || $pedido->intentosPago()->where('estado', EstadoIntentoPago::Completado)->exists()) {
            return to_route('cuenta.pedidos.show', $pedido->id);
        }

        $configuracion = ConfiguracionPasarela::vigente();
        $simulado = PagosServiceProvider::usaSimulador();
        $metodos = $configuracion->cuenta_financiera_id !== null && $this->pasarela->disponible() ? $configuracion->metodosHabilitados() : [];

        if ($pedido->total_centavos > IniciarPagoPedido::MAXIMO_TIENDA_CENTAVOS) {
            $metodos = array_values(array_filter($metodos, fn (MetodoIntentoPago $metodo): bool => $metodo !== MetodoIntentoPago::Tienda));
        }

        $pendiente = $pedido->intentosPago()
            ->whereIn('metodo', [MetodoIntentoPago::Tienda->value, MetodoIntentoPago::Spei->value])
            ->where('estado', EstadoIntentoPago::Pendiente)
            ->whereNotNull('id_cargo_pasarela')
            ->latest('id')
            ->first();

        return Inertia::render('tienda/checkout/Pago', [
            'pedido' => $this->presentador->detalle($pedido),
            'metodos' => array_map(fn (MetodoIntentoPago $metodo): array => ['valor' => $metodo->value, 'etiqueta' => $metodo->etiqueta()], $metodos),
            'referenciaPendiente' => $pendiente !== null ? $this->presentador->intento($pendiente, $pedido) : null,
            'promocionesNoVigentes' => $pendiente === null ? $this->promociones->promocionesQueImpidenPagar($pedido) : [],
            'simulado' => $simulado,
            'tarjeta' => $simulado ? [
                'simulada' => true,
                'tokens' => [
                    ['valor' => SimuladorPasarela::TOKEN_APROBADA, 'etiqueta' => 'Tarjeta aprobada'],
                    ['valor' => SimuladorPasarela::TOKEN_3DS, 'etiqueta' => 'Tarjeta con 3D Secure'],
                    ['valor' => SimuladorPasarela::TOKEN_RECHAZADA, 'etiqueta' => 'Tarjeta rechazada'],
                ],
            ] : [
                'simulada' => false,
                'merchantId' => $configuracion->merchantId(),
                'llavePublica' => $configuracion->llavePublica(),
                'sandbox' => true,
                'script' => config('pagos.openpay.js'),
                'scriptAntifraude' => config('pagos.openpay.js_antifraude'),
            ],
        ]);
    }

    public function store(Request $request, int $pedido, IniciarPagoPedido $iniciar): SymfonyResponse
    {
        $pedido = $this->pedidoPropio($request, $pedido);
        $datos = $request->validate([
            'metodo' => ['required', Rule::enum(MetodoIntentoPago::class)],
            'token_id' => ['nullable', 'required_if:metodo,tarjeta', 'string', 'max:100'],
            'device_session_id' => ['nullable', 'required_if:metodo,tarjeta', 'string', 'max:255'],
        ], [
            'token_id.required_if' => 'No se pudo validar la tarjeta. Revisa los datos e inténtalo de nuevo.',
            'device_session_id.required_if' => 'No se pudo validar el dispositivo. Recarga la página e inténtalo de nuevo.',
        ]);

        $intento = $iniciar->ejecutar(
            $pedido,
            MetodoIntentoPago::from($datos['metodo']),
            (string) $request->ip(),
            route('tienda.pagos.regreso', ['pedido' => $pedido->id]),
            ['token_id' => $datos['token_id'] ?? null, 'device_session_id' => $datos['device_session_id'] ?? null],
        );

        if ($intento->estado === EstadoIntentoPago::RequiereAutenticacion && $intento->url_redireccion_3ds !== null) {
            // Visita externa (409 + X-Inertia-Location): el navegador sale a la página del banco.
            return Inertia::location($intento->url_redireccion_3ds);
        }

        if ($intento->estado === EstadoIntentoPago::Fallido) {
            throw ValidationException::withMessages(['pago' => 'El pago fue rechazado. Prueba con otra tarjeta o con otro método.']);
        }

        return to_route('tienda.pagos.resultado', ['pedido' => $pedido->id, 'intento' => $intento->id]);
    }

    /**
     * La promoción del pedido ya no permite pagarlo: se cancela el pedido (liberando reservas y usos) y sus productos
     * regresan al carrito, donde el precio se recalcula sin esa promoción.
     */
    public function volverAlCarrito(Request $request, int $pedido, ReabrirCarritoDePedido $reabrir): RedirectResponse
    {
        $pedido = $this->pedidoPropio($request, $pedido);
        /** @var User $usuario */
        $usuario = $request->user();
        $reabrir->ejecutar($pedido, $usuario);
        Inertia::flash('toast', ['type' => 'success', 'message' => "Cancelamos el pedido {$pedido->folio} y sus productos están de nuevo en tu carrito, con el precio actualizado."]);

        return to_route('tienda.carrito.index');
    }

    /**
     * Regreso del banco tras 3D Secure (`?id=` del cargo). El parámetro solo se usa para encontrar el intento; el
     * estado se consulta a la pasarela.
     */
    public function regreso(Request $request, int $pedido, ConfirmarIntentoPago $confirmar): RedirectResponse
    {
        $pedido = $this->pedidoPropio($request, $pedido);
        $idCargo = $request->query('id');
        $intento = $pedido->intentosPago()
            ->when(is_string($idCargo) && $idCargo !== '', fn ($q) => $q->where('id_cargo_pasarela', $idCargo))
            ->latest('id')
            ->firstOrFail();

        $this->consultar($confirmar, $intento);

        return to_route('tienda.pagos.resultado', ['pedido' => $pedido->id, 'intento' => $intento->id]);
    }

    public function resultado(Request $request, int $pedido, int $intento, ConfirmarIntentoPago $confirmar): Response
    {
        $pedido = $this->pedidoPropio($request, $pedido);
        /** @var IntentoPago $intento */
        $intento = $pedido->intentosPago()->findOrFail($intento);

        if (in_array($intento->estado, [EstadoIntentoPago::Pendiente, EstadoIntentoPago::RequiereAutenticacion], true) && $intento->metodo === MetodoIntentoPago::Tarjeta) {
            $this->consultar($confirmar, $intento);
            $intento->refresh();
        }

        return Inertia::render('tienda/checkout/Resultado', [
            'pedido' => $this->presentador->resumen($pedido->refresh()),
            'intento' => $this->presentador->intento($intento, $pedido),
            'pagoUrl' => route('tienda.pagos.show', $pedido->id),
            'simulado' => PagosServiceProvider::usaSimulador(),
            'simularPagoUrl' => PagosServiceProvider::usaSimulador() && $intento->estado === EstadoIntentoPago::Pendiente && $intento->metodo !== MetodoIntentoPago::Tarjeta && $intento->id_cargo_pasarela !== null
                ? route('tienda.simulador-pagos.referencias.pagar', $intento->id)
                : null,
        ]);
    }

    private function consultar(ConfirmarIntentoPago $confirmar, IntentoPago $intento): void
    {
        try {
            $confirmar->ejecutar($intento);
        } catch (ErrorPasarela|DiscrepanciaPagoPasarela|ValidationException $excepcion) {
            Log::warning('Pago en línea: no se pudo confirmar el intento al volver del pago', ['intento' => $intento->uuid, 'motivo' => $excepcion::class]);
        }
    }

    private function pedidoPropio(Request $request, int $pedido): Pedido
    {
        return Pedido::query()
            ->where('canal', CanalPedido::TiendaEnLinea->value)
            ->whereHas('cliente', fn ($q) => $q->where('usuario_id', $request->user()?->id))
            ->findOrFail($pedido);
    }
}
