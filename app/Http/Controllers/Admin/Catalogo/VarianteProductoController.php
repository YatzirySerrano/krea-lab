<?php

namespace App\Http\Controllers\Admin\Catalogo;

use App\Actions\Catalogo\GestionarVariantes;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Catalogo\GuardarVarianteRequest;
use App\Models\Producto;
use App\Models\VarianteProducto;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;

/**
 * Variantes de un producto: alta manual, edición (incluye activar/desactivar) y generación de combinaciones.
 */
class VarianteProductoController extends Controller
{
    public function __construct(private readonly GestionarVariantes $variantes) {}

    public function store(GuardarVarianteRequest $request, Producto $producto): RedirectResponse
    {
        $variante = $this->variantes->crear($producto, $request->datos());

        Inertia::flash('toast', ['type' => 'success', 'message' => "Variante {$variante->sku} agregada."]);

        return back();
    }

    public function update(GuardarVarianteRequest $request, Producto $producto, VarianteProducto $variante): RedirectResponse
    {
        abort_unless($variante->producto_id === $producto->id, 404);

        $this->variantes->actualizar($variante, $request->datos());

        Inertia::flash('toast', ['type' => 'success', 'message' => "Variante {$variante->sku} actualizada."]);

        return back();
    }

    public function generar(Request $request, Producto $producto): RedirectResponse
    {
        Gate::authorize('catalogo.productos.editar');

        $datos = $request->validate([
            'valores' => ['required', 'array', 'min:1', 'max:200'],
            'valores.*' => ['integer', 'distinct'],
        ]);

        $creadas = $this->variantes->generarCombinaciones($producto, array_values(array_map('intval', $datos['valores'])));

        Inertia::flash('toast', ['type' => 'success', 'message' => match ($creadas) {
            0 => 'Todas las combinaciones ya existían; no se creó ninguna variante.',
            1 => 'Se generó 1 variante.',
            default => "Se generaron {$creadas} variantes.",
        }]);

        return back();
    }
}
