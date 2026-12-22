<?php

namespace App\Http\Controllers\Admin\Maquinaria;

use App\Actions\Maquinaria\EvaluarAlertasMantenimiento;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Maquinaria\GuardarPlanMantenimientoRequest;
use App\Models\Maquina;
use App\Models\PlanMantenimiento;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;

/**
 * Planes preventivos. Un plan nuevo toma como base el horómetro actual y la fecha de hoy.
 */
class PlanMantenimientoController extends Controller
{
    public function store(GuardarPlanMantenimientoRequest $request, Maquina $maquina, EvaluarAlertasMantenimiento $alertas): RedirectResponse
    {
        $maquina->planes()->create([
            ...$request->validated(),
            'aviso_anticipado_porcentaje' => $request->validated('aviso_anticipado_porcentaje') ?? '0',
            'horometro_base_horas' => $maquina->horometro_horas,
            'fecha_base' => now()->toDateString(),
            'creado_por' => $request->user()?->id,
        ]);
        $alertas->paraMaquina($maquina);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Plan de mantenimiento creado.']);

        return back();
    }

    public function update(GuardarPlanMantenimientoRequest $request, Maquina $maquina, PlanMantenimiento $plan, EvaluarAlertasMantenimiento $alertas): RedirectResponse
    {
        abort_unless($plan->maquina_id === $maquina->id, 404);

        $plan->update([
            ...$request->validated(),
            'aviso_anticipado_porcentaje' => $request->validated('aviso_anticipado_porcentaje') ?? '0',
        ]);
        $alertas->paraMaquina($maquina);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Plan de mantenimiento actualizado.']);

        return back();
    }
}
