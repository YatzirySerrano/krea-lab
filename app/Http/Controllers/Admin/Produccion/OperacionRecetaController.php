<?php

namespace App\Http\Controllers\Admin\Produccion;

use App\Actions\Produccion\GestionarVersionesReceta;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Produccion\GuardarOperacionRecetaRequest;
use App\Models\OperacionReceta;
use App\Models\VersionReceta;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;

/**
 * Operaciones (proceso) de una versión en borrador.
 */
class OperacionRecetaController extends Controller
{
    public function store(GuardarOperacionRecetaRequest $request, VersionReceta $version, GestionarVersionesReceta $accion): RedirectResponse
    {
        $accion->guardarOperacion($version, $request->datos());
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Operación agregada.']);

        return back();
    }

    public function update(GuardarOperacionRecetaRequest $request, VersionReceta $version, OperacionReceta $operacion, GestionarVersionesReceta $accion): RedirectResponse
    {
        abort_unless($operacion->version_receta_id === $version->id, 404);

        $accion->guardarOperacion($version, $request->datos(), $operacion);
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Operación actualizada.']);

        return back();
    }

    public function destroy(VersionReceta $version, OperacionReceta $operacion, GestionarVersionesReceta $accion): RedirectResponse
    {
        Gate::authorize('produccion.recetas.editar');
        abort_unless($operacion->version_receta_id === $version->id, 404);

        $accion->eliminarOperacion($version, $operacion);
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Operación eliminada.']);

        return back();
    }
}
