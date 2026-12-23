<?php

namespace App\Http\Controllers\Cuenta;

use App\Actions\Comercial\GestionarCotizaciones;
use App\Enums\EstadoCotizacion;
use App\Http\Controllers\Admin\Comercial\CotizacionController as CotizacionAdminController;
use App\Http\Controllers\Admin\Posventa\Concerns\PresentaPosventa;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Cuenta\Concerns\ClienteDelPortal;
use App\Models\Cotizacion;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Portal: cotizaciones enviadas al cliente; aceptar o rechazar la versión vigente. Nunca muestra borradores, notas
 * internas ni costos.
 */
class CotizacionController extends Controller
{
    use ClienteDelPortal, PresentaPosventa;

    public function __construct(private readonly GestionarCotizaciones $cotizaciones) {}

    public function index(Request $request): Response
    {
        $cliente = $this->clienteDe($request);

        return Inertia::render('cuenta/cotizaciones/Index', [
            'cotizaciones' => $cliente === null ? [] : Cotizacion::query()
                ->with('cliente:id,nombre')
                ->where('cliente_id', $cliente->id)
                ->where('estado', '!=', EstadoCotizacion::Borrador)
                ->whereNotNull('enviada_en')
                ->orderByDesc('id')
                ->limit(100)
                ->get()
                ->map(fn (Cotizacion $c): array => $this->cotizacionFila($c))
                ->values(),
        ]);
    }

    public function show(Request $request, Cotizacion $cotizacion): Response
    {
        Gate::authorize('verComoCliente', $cotizacion);
        /** @var User $usuario */
        $usuario = $request->user();

        return Inertia::render('cuenta/cotizaciones/Detalle', [
            'cotizacion' => $this->cotizacionDetalle($cotizacion, paraCliente: true),
            'eventos' => $this->lineaTiempo($cotizacion, paraCliente: true),
            'puedeResponder' => $usuario->can('responderComoCliente', $cotizacion),
            ...CotizacionAdminController::datosImpresion(),
        ]);
    }

    public function aceptar(Request $request, Cotizacion $cotizacion): RedirectResponse
    {
        Gate::authorize('verComoCliente', $cotizacion);
        /** @var User $usuario */
        $usuario = $request->user();
        $this->cotizaciones->responder($cotizacion, true, null, $request->ip(), $request->userAgent(), $usuario);
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Aceptaste la cotización. Te contactaremos para continuar.']);

        return to_route('cuenta.cotizaciones.show', $cotizacion);
    }

    public function rechazar(Request $request, Cotizacion $cotizacion): RedirectResponse
    {
        Gate::authorize('verComoCliente', $cotizacion);
        $datos = $request->validate(['motivo' => ['nullable', 'string', 'max:500']]);
        /** @var User $usuario */
        $usuario = $request->user();
        $this->cotizaciones->responder($cotizacion, false, $datos['motivo'] ?? null, $request->ip(), $request->userAgent(), $usuario);
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Registramos que rechazaste la cotización.']);

        return to_route('cuenta.cotizaciones.show', $cotizacion);
    }
}
