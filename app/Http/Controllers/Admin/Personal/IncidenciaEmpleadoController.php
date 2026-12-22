<?php

namespace App\Http\Controllers\Admin\Personal;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Personal\GuardarIncidenciaRequest;
use App\Models\Empleado;
use App\Models\IncidenciaEmpleado;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;

/**
 * Incidencias del empleado. Eliminar una incidencia capturada por error queda en la bitácora.
 */
class IncidenciaEmpleadoController extends Controller
{
    public function store(GuardarIncidenciaRequest $request, Empleado $empleado): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        IncidenciaEmpleado::query()->create([...$request->validated(), 'empleado_id' => $empleado->id, 'registrada_por' => $actor->id]);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Incidencia registrada.']);

        return back();
    }

    public function destroy(Empleado $empleado, IncidenciaEmpleado $incidencia): RedirectResponse
    {
        abort_unless($incidencia->empleado_id === $empleado->id, 404);
        Gate::authorize('gestionarIncidencias', $empleado);

        $incidencia->delete();

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Incidencia eliminada.']);

        return back();
    }
}
