<?php

namespace App\Http\Controllers\Tienda;

use App\Actions\Tienda\CalcularCarrito;
use App\Actions\Tienda\ClienteDeUsuario;
use App\Actions\Tienda\CrearPedidoTienda;
use App\Http\Controllers\Controller;
use App\Http\Requests\Tienda\CheckoutRequest;
use App\Models\ConfiguracionPasarela;
use App\Models\DireccionCliente;
use App\Models\User;
use App\Services\Pagos\PasarelaPagos;
use App\Services\Tienda\CotizadorEnvios;
use App\Services\Tienda\DocumentosLegalesCompra;
use App\Services\Tienda\ResolutorCarrito;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Checkout (requiere cuenta verificada): contacto, dirección, envío, resumen y términos. Crea el pedido en
 * borrador con sus reservas y lleva al paso de pago. Las opciones de envío se recalculan en el servidor según el
 * código postal (recarga parcial `only: ['envio']`).
 */
class CheckoutController extends Controller
{
    public function __construct(
        private readonly ResolutorCarrito $resolutor,
        private readonly CalcularCarrito $calcular,
        private readonly CotizadorEnvios $envios,
        private readonly ClienteDeUsuario $clientes,
        private readonly DocumentosLegalesCompra $legales,
        private readonly PasarelaPagos $pasarela,
    ) {}

    public function show(Request $request): Response|RedirectResponse
    {
        /** @var User $usuario */
        $usuario = $request->user();
        $resumen = $this->calcular->ejecutar($this->resolutor->actual($request));

        if (! $resumen['puedeComprar']) {
            return to_route('tienda.carrito.index');
        }

        $cliente = $this->clientes->obtener($usuario);
        $direcciones = $cliente === null ? collect() : $cliente->direcciones()->orderByDesc('es_predeterminada')->orderBy('id')->get();
        $codigoPostal = $request->query('codigo_postal');
        $codigoPostal = is_string($codigoPostal) && preg_match('/^\d{5}$/', $codigoPostal) === 1 ? $codigoPostal : $direcciones->first()?->codigo_postal;

        $opciones = array_map(function (array $opcion): array {
            unset($opcion['metodo']);

            return $opcion;
        }, $this->envios->opciones($codigoPostal, $resumen['totalCentavos'], $resumen['pesoGramos'], $resumen['pesoCompleto']));

        $configuracion = ConfiguracionPasarela::vigente();

        return Inertia::render('tienda/checkout/Show', [
            'resumen' => [
                'lineas' => $resumen['lineas'],
                'subtotalCentavos' => $resumen['subtotalCentavos'],
                'descuentoCentavos' => $resumen['descuentoCentavos'],
                'totalCentavos' => $resumen['totalCentavos'],
                'impuestoCentavos' => $resumen['impuestoCentavos'],
                'cantidad' => $resumen['cantidad'],
                'promociones' => $resumen['promociones'],
                'cupon' => $resumen['cupon'],
            ],
            'contacto' => ['nombre' => $usuario->name, 'correo' => $usuario->email, 'telefono' => $cliente?->telefono],
            'direcciones' => array_values($direcciones->map(fn (DireccionCliente $direccion): array => $this->direccion($direccion))->all()),
            'envio' => ['codigoPostal' => $codigoPostal, 'opciones' => $opciones],
            'legales' => $this->legales->enlaces(),
            'pagosDisponibles' => $this->pasarela->disponible() && $configuracion->cuenta_financiera_id !== null && $configuracion->metodosHabilitados() !== [],
            'carritoUrl' => route('tienda.carrito.index'),
        ]);
    }

    public function store(CheckoutRequest $request, CrearPedidoTienda $crear): RedirectResponse
    {
        /** @var User $usuario */
        $usuario = $request->user();
        $carrito = $this->resolutor->actual($request);

        if ($carrito === null) {
            return to_route('tienda.carrito.index');
        }

        $pedido = $crear->ejecutar($carrito, $usuario, $request->datos());

        return to_route('tienda.pagos.show', $pedido->id);
    }

    /**
     * @return array<string, mixed>
     */
    private function direccion(DireccionCliente $direccion): array
    {
        return [
            'id' => $direccion->id,
            'etiqueta' => $direccion->etiqueta,
            'destinatario' => $direccion->destinatario,
            'resumen' => trim("{$direccion->calle} {$direccion->numero_exterior}".($direccion->numero_interior ? " int. {$direccion->numero_interior}" : '').", {$direccion->colonia}, {$direccion->municipio}, {$direccion->estado}"),
            'codigoPostal' => $direccion->codigo_postal,
            'predeterminada' => $direccion->es_predeterminada,
        ];
    }
}
