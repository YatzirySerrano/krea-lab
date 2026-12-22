<?php

namespace App\Http\Controllers\Admin\Produccion;

use App\Actions\Produccion\GestionarVersionesReceta;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Produccion\GuardarComponenteRecetaRequest;
use App\Models\ComponenteReceta;
use App\Models\VersionReceta;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;

/**
 * Componentes de una versión en borrador. Cualquier intento sobre una versión inmutable falla con 422.
 */
class ComponenteRecetaController extends Controller
{
    public function store(GuardarComponenteRecetaRequest $request, VersionReceta $version, GestionarVersionesReceta $accion): RedirectResponse
    {
        $accion->guardarComponente($version, $request->datos());
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Componente agregado.']);

        return back();
    }

    public function update(GuardarComponenteRecetaRequest $request, VersionReceta $version, ComponenteReceta $componente, GestionarVersionesReceta $accion): RedirectResponse
    {
        abort_unless($componente->version_receta_id === $version->id, 404);

        $accion->guardarComponente($version, $request->datos(), $componente);
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Componente actualizado.']);

        return back();
    }

    public function destroy(VersionReceta $version, ComponenteReceta $componente, GestionarVersionesReceta $accion): RedirectResponse
    {
        Gate::authorize('produccion.recetas.editar');
        abort_unless($componente->version_receta_id === $version->id, 404);

        $accion->eliminarComponente($version, $componente);
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Componente eliminado.']);

        return back();
    }
}
