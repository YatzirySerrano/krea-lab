<?php

namespace App\Http\Controllers\Admin\Personal;

use App\Enums\EstadoActividadEmpleado;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Personal\GuardarActividadRequest;
use App\Models\ActividadEmpleado;
use App\Models\Empleado;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;

/**
 * Actividades asignadas al empleado. Al completarse se fija `completada_en`.
 */
class ActividadEmpleadoController extends Controller
{
    public function store(GuardarActividadRequest $request, Empleado $empleado): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        $actividad = new ActividadEmpleado([...$request->validated(), 'empleado_id' => $empleado->id, 'asignada_por' => $actor->id]);
        $this->sincronizarCompletada($actividad);
        $actividad->save();

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Actividad asignada.']);

        return back();
    }

    public function update(GuardarActividadRequest $request, Empleado $empleado, ActividadEmpleado $actividad): RedirectResponse
    {
        abort_unless($actividad->empleado_id === $empleado->id, 404);

        $actividad->fill($request->validated());
        $this->sincronizarCompletada($actividad);
        $actividad->save();

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Actividad actualizada.']);

        return back();
    }

    private function sincronizarCompletada(ActividadEmpleado $actividad): void
    {
        if ($actividad->estado === EstadoActividadEmpleado::Completada) {
            $actividad->setAttribute('completada_en', $actividad->completada_en ?? now());
        } else {
            $actividad->completada_en = null;
        }
    }
}
