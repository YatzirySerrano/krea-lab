<?php

namespace App\Http\Controllers\Admin\Produccion;

use App\Actions\Produccion\RegistrarTiempoProduccion;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Produccion\RegistrarTiempoProduccionRequest;
use App\Models\Empleado;
use App\Models\Maquina;
use App\Models\OperacionReceta;
use App\Models\OrdenProduccion;
use App\Models\TiempoOrdenProduccion;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;

/**
 * Tiempos de máquina (con registro de uso y horómetro) y de mano de obra por empleado. Nunca se editan: se anulan.
 */
class TiempoOrdenProduccionController extends Controller
{
    public function store(RegistrarTiempoProduccionRequest $request, OrdenProduccion $orden, RegistrarTiempoProduccion $tiempos): RedirectResponse
    {
        /** @var User $usuario */
        $usuario = $request->user();
        $operacion = $request->idOpcional('operacion_receta_id');
        $maquina = $request->idOpcional('maquina_id');
        $empleado = $request->idOpcional('empleado_id');

        $tiempos->registrar(
            $orden,
            $request->tipo(),
            $request->inicio(),
            $request->fin(),
            $usuario,
            $operacion !== null ? OperacionReceta::query()->findOrFail($operacion) : null,
            $maquina !== null ? Maquina::query()->findOrFail($maquina) : null,
            $empleado !== null ? Empleado::query()->findOrFail($empleado) : null,
            $request->notas(),
        );

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Tiempo registrado.']);

        return back();
    }

    public function anular(Request $request, OrdenProduccion $orden, TiempoOrdenProduccion $tiempo, RegistrarTiempoProduccion $tiempos): RedirectResponse
    {
        Gate::authorize('produccion.ordenes.ejecutar');
        abort_unless($tiempo->orden_produccion_id === $orden->id, 404);

        /** @var User $usuario */
        $usuario = $request->user();
        $datos = $request->validate(['motivo' => ['required', 'string', 'min:3', 'max:500']]);
        $tiempos->anular($tiempo, $datos['motivo'], $usuario);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Tiempo anulado.']);

        return back();
    }
}
