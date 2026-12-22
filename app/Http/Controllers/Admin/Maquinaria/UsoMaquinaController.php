<?php

namespace App\Http\Controllers\Admin\Maquinaria;

use App\Actions\Maquinaria\RegistrarUsoMaquina;
use App\Enums\FuenteUsoMaquina;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Maquinaria\RegistrarUsoMaquinaRequest;
use App\Models\Maquina;
use App\Models\RegistroUsoMaquina;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;

/**
 * Registro manual de uso de máquina y anulación de registros erróneos (nunca se editan ni eliminan).
 */
class UsoMaquinaController extends Controller
{
    public function store(RegistrarUsoMaquinaRequest $request, Maquina $maquina, RegistrarUsoMaquina $accion): RedirectResponse
    {
        $notas = $request->validated('notas');
        $accion->ejecutar($maquina, $request->inicio(), $request->fin(), FuenteUsoMaquina::Manual, null, is_string($notas) ? $notas : null, $request->user());

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Uso registrado; horómetro actualizado.']);

        return back();
    }

    public function anular(Request $request, Maquina $maquina, RegistroUsoMaquina $uso, RegistrarUsoMaquina $accion): RedirectResponse
    {
        Gate::authorize('maquinaria.mantenimientos.registrar');
        abort_unless($uso->maquina_id === $maquina->id, 404);

        $datos = $request->validate(['motivo' => ['required', 'string', 'min:3', 'max:500']]);
        $accion->anular($uso, $datos['motivo'], $request->user());

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Registro de uso anulado; horómetro recalculado.']);

        return back();
    }
}
