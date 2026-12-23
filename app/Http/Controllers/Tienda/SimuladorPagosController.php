<?php

namespace App\Http\Controllers\Tienda;

use App\Actions\Tienda\RegistrarEventoPasarela;
use App\Enums\EstadoCargoPasarela;
use App\Enums\EstadoIntentoPago;
use App\Enums\MetodoIntentoPago;
use App\Enums\PasarelaPago;
use App\Http\Controllers\Controller;
use App\Models\IntentoPago;
use App\Services\Pagos\SimuladorPasarela;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Herramientas del simulador de pagos (solo local/testing; las rutas no se registran en otro entorno).
 * Imitan lo que haría el banco (3D Secure) o la tienda de conveniencia (pago de la referencia). El pago se aplica
 * por el mismo camino real: evento de la pasarela → consulta del cargo → `ConfirmarIntentoPago`.
 */
class SimuladorPagosController extends Controller
{
    public function __construct(private readonly SimuladorPasarela $simulador) {}

    public function autenticacion(Request $request, string $cargo): Response
    {
        $intento = $this->intentoPropio($request, $cargo);

        return Inertia::render('tienda/checkout/Simulador3ds', [
            'montoCentavos' => $intento->monto_centavos,
            'orden' => $intento->orden_id_pasarela,
            'accionUrl' => route('tienda.simulador-pagos.autenticacion.resolver', ['cargo' => $cargo]),
        ]);
    }

    public function resolverAutenticacion(Request $request, string $cargo): RedirectResponse
    {
        $intento = $this->intentoPropio($request, $cargo);
        $datos = $request->validate(['resultado' => ['required', 'in:aprobar,rechazar']]);

        $this->simulador->simularEstado($cargo, $datos['resultado'] === 'aprobar' ? EstadoCargoPasarela::Completado : EstadoCargoPasarela::Fallido);
        $regreso = $this->simulador->urlRegreso($cargo) ?? route('tienda.pagos.regreso', ['pedido' => $intento->pedido_id]);

        return redirect()->to($regreso.(str_contains($regreso, '?') ? '&' : '?').'id='.urlencode($cargo));
    }

    public function pagarReferencia(Request $request, int $intento, RegistrarEventoPasarela $eventos): RedirectResponse
    {
        /** @var IntentoPago $intento */
        $intento = IntentoPago::query()
            ->whereHas('pedido.cliente', fn ($q) => $q->where('usuario_id', $request->user()?->id))
            ->whereIn('metodo', [MetodoIntentoPago::Tienda->value, MetodoIntentoPago::Spei->value])
            ->where('estado', EstadoIntentoPago::Pendiente)
            ->whereNotNull('id_cargo_pasarela')
            ->findOrFail($intento);

        $cargo = $this->simulador->simularEstado((string) $intento->id_cargo_pasarela, EstadoCargoPasarela::Completado);
        $eventos->ejecutar(PasarelaPago::Simulador, [
            'type' => 'charge.succeeded',
            'event_date' => CarbonImmutable::now()->toIso8601String(),
            'transaction' => ['id' => $cargo->idCargoPasarela, 'order_id' => $cargo->ordenId, 'status' => 'completed', 'method' => $intento->metodo === MetodoIntentoPago::Tienda ? 'store' : 'bank_account'],
        ]);

        return to_route('tienda.pagos.resultado', ['pedido' => $intento->pedido_id, 'intento' => $intento->id]);
    }

    private function intentoPropio(Request $request, string $cargo): IntentoPago
    {
        return IntentoPago::query()
            ->where('id_cargo_pasarela', $cargo)
            ->whereHas('pedido.cliente', fn ($q) => $q->where('usuario_id', $request->user()?->id))
            ->firstOrFail();
    }
}
