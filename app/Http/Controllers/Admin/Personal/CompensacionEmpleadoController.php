<?php

namespace App\Http\Controllers\Admin\Personal;

use App\Actions\Personal\RegistrarCompensacion;
use App\Enums\PeriodicidadPago;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Personal\RegistrarCompensacionRequest;
use App\Models\Empleado;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;

/**
 * Historial de sueldo base. Solo altas: los registros anteriores no se editan.
 */
class CompensacionEmpleadoController extends Controller
{
    public function store(RegistrarCompensacionRequest $request, Empleado $empleado, RegistrarCompensacion $registrar): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        $registrar->ejecutar(
            $empleado,
            $request->sueldoBaseCentavos(),
            $request->enum('periodicidad', PeriodicidadPago::class) ?? PeriodicidadPago::Mensual,
            $request->string('vigente_desde')->toString(),
            $request->filled('motivo') ? $request->string('motivo')->trim()->toString() : null,
            $actor,
        );

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Sueldo registrado.']);

        return back();
    }
}
