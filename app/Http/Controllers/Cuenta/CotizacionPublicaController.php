<?php

namespace App\Http\Controllers\Cuenta;

use App\Actions\Comercial\GestionarCotizaciones;
use App\Enums\EstadoCotizacion;
use App\Http\Controllers\Admin\Comercial\CotizacionController as CotizacionAdminController;
use App\Http\Controllers\Admin\Posventa\Concerns\PresentaPosventa;
use App\Http\Controllers\Controller;
use App\Models\Cotizacion;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\URL;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Consulta pública de una cotización por enlace firmado y con vencimiento (sin inicio de sesión). El middleware
 * `signed` rechaza enlaces manipulados o vencidos (403). Las acciones de aceptar/rechazar usan sus propios enlaces
 * firmados con la misma vigencia. Se identifica la versión por `uuid`, nunca por id consecutivo.
 */
class CotizacionPublicaController extends Controller
{
    use PresentaPosventa;

    public function __construct(private readonly GestionarCotizaciones $cotizaciones) {}

    public function show(Cotizacion $cotizacion): Response
    {
        abort_if($cotizacion->estado === EstadoCotizacion::Borrador || $cotizacion->enviada_en === null, 404);
        $responde = $cotizacion->estado === EstadoCotizacion::Enviada && ! $cotizacion->estaVencida();

        return Inertia::render('tienda/cotizaciones/Consulta', [
            'cotizacion' => $this->cotizacionDetalle($cotizacion, paraCliente: true),
            'acciones' => $responde ? [
                'aceptar' => URL::temporarySignedRoute('cuenta.cotizaciones.consulta.aceptar', $cotizacion->finVigencia(), ['cotizacion' => $cotizacion->uuid]),
                'rechazar' => URL::temporarySignedRoute('cuenta.cotizaciones.consulta.rechazar', $cotizacion->finVigencia(), ['cotizacion' => $cotizacion->uuid]),
            ] : null,
            ...CotizacionAdminController::datosImpresion(),
        ]);
    }

    public function aceptar(Request $request, Cotizacion $cotizacion): RedirectResponse
    {
        $this->cotizaciones->responder($cotizacion, true, null, $request->ip(), $request->userAgent());
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Gracias: registramos tu aceptación.']);

        return redirect()->to($this->cotizaciones->enlacePublico($cotizacion));
    }

    public function rechazar(Request $request, Cotizacion $cotizacion): RedirectResponse
    {
        $datos = $request->validate(['motivo' => ['nullable', 'string', 'max:500']]);
        $this->cotizaciones->responder($cotizacion, false, $datos['motivo'] ?? null, $request->ip(), $request->userAgent());
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Registramos tu respuesta.']);

        return redirect()->to($this->cotizaciones->enlacePublico($cotizacion));
    }
}
