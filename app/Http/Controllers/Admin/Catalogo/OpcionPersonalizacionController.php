<?php

namespace App\Http\Controllers\Admin\Catalogo;

use App\Actions\Catalogo\GestionarPersonalizacion;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Catalogo\GuardarOpcionPersonalizacionRequest;
use App\Models\OpcionPersonalizacion;
use App\Models\Producto;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;

/**
 * Opciones de personalización de un producto.
 */
class OpcionPersonalizacionController extends Controller
{
    public function __construct(private readonly GestionarPersonalizacion $personalizacion) {}

    public function store(GuardarOpcionPersonalizacionRequest $request, Producto $producto): RedirectResponse
    {
        $this->personalizacion->guardarOpcion($producto, null, $request->datos());

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Opción de personalización agregada.']);

        return back();
    }

    public function update(GuardarOpcionPersonalizacionRequest $request, Producto $producto, OpcionPersonalizacion $opcion): RedirectResponse
    {
        abort_unless($opcion->producto_id === $producto->id, 404);

        $this->personalizacion->guardarOpcion($producto, $opcion, $request->datos());

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Opción de personalización actualizada.']);

        return back();
    }

    public function destroy(Producto $producto, OpcionPersonalizacion $opcion): RedirectResponse
    {
        Gate::authorize('catalogo.productos.editar');
        abort_unless($opcion->producto_id === $producto->id, 404);

        $this->personalizacion->eliminarOpcion($opcion);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Opción de personalización eliminada.']);

        return back();
    }
}
