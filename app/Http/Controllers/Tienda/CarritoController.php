<?php

namespace App\Http\Controllers\Tienda;

use App\Actions\Tienda\CalcularCarrito;
use App\Actions\Tienda\GestionarCarrito;
use App\Http\Controllers\Controller;
use App\Http\Requests\Tienda\AgregarAlCarritoRequest;
use App\Models\Carrito;
use App\Models\LineaCarrito;
use App\Models\VarianteProducto;
use App\Services\Tienda\ResolutorCarrito;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Carrito de la tienda (invitado o con cuenta). Cada línea se resuelve contra el carrito de la solicitud: nunca se
 * modifica una línea de otro carrito (404).
 */
class CarritoController extends Controller
{
    public function __construct(
        private readonly ResolutorCarrito $resolutor,
        private readonly GestionarCarrito $carritos,
        private readonly CalcularCarrito $calcular,
    ) {}

    public function index(Request $request): Response
    {
        $resumen = $this->calcular->ejecutar($this->resolutor->actual($request));
        unset($resumen['entradas']);

        return Inertia::render('tienda/carrito/Index', [
            'carrito' => [
                'lineas' => $resumen['lineas'],
                'subtotalCentavos' => $resumen['subtotalCentavos'],
                'descuentoCentavos' => $resumen['descuentoCentavos'],
                'totalCentavos' => $resumen['totalCentavos'],
                'impuestoCentavos' => $resumen['impuestoCentavos'],
                'cantidad' => $resumen['cantidad'],
                'puedeComprar' => $resumen['puedeComprar'],
                'promociones' => $resumen['promociones'],
                'cupon' => $resumen['cupon'],
            ],
            'checkoutUrl' => route('tienda.checkout.show'),
            'catalogoUrl' => route('tienda.catalogo'),
            'requiereCuenta' => $request->user() === null,
        ]);
    }

    public function store(AgregarAlCarritoRequest $request): RedirectResponse
    {
        /** @var VarianteProducto $variante */
        $variante = VarianteProducto::query()->with('producto')->findOrFail($request->integer('variante_id'));
        /** @var Carrito $carrito */
        $carrito = $this->resolutor->actual($request, crear: true);
        /** @var array<int|string, mixed> $respuestas */
        $respuestas = $request->input('personalizacion', []) ?? [];

        $this->carritos->agregar($carrito, $variante, $request->integer('cantidad'), $respuestas);
        Inertia::flash('toast', ['type' => 'success', 'message' => "«{$variante->producto->nombre}» se agregó al carrito."]);

        return back();
    }

    public function update(Request $request, int $linea): RedirectResponse
    {
        $datos = $request->validate(['cantidad' => ['required', 'integer', 'min:1', 'max:'.GestionarCarrito::cantidadMaxima()]]);
        $this->carritos->actualizarCantidad($this->lineaPropia($request, $linea), (int) $datos['cantidad']);

        return back();
    }

    public function destroy(Request $request, int $linea): RedirectResponse
    {
        $this->carritos->eliminar($this->lineaPropia($request, $linea));
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Producto retirado del carrito.']);

        return back();
    }

    /**
     * Guarda el código de cupón del carrito (uno a la vez). Solo se acepta si existe y está activo; si aplica o no
     * a lo que hay en el carrito lo decide el motor de promociones en cada cálculo.
     */
    public function aplicarCupon(Request $request): RedirectResponse
    {
        $datos = $request->validate(['codigo' => ['required', 'string', 'max:40']], [], ['codigo' => 'código del cupón']);
        /** @var Carrito $carrito */
        $carrito = $this->resolutor->actual($request, crear: true);
        $this->carritos->aplicarCupon($carrito, (string) $datos['codigo']);

        return back();
    }

    public function quitarCupon(Request $request): RedirectResponse
    {
        $carrito = $this->resolutor->actual($request);

        if ($carrito !== null) {
            $this->carritos->quitarCupon($carrito);
        }

        return back();
    }

    private function lineaPropia(Request $request, int $linea): LineaCarrito
    {
        $carrito = $this->resolutor->actual($request);
        abort_if($carrito === null, 404);

        return LineaCarrito::query()->where('carrito_id', $carrito->id)->findOrFail($linea);
    }
}
