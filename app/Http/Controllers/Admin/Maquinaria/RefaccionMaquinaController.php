<?php

namespace App\Http\Controllers\Admin\Maquinaria;

use App\Enums\TipoRefaccion;
use App\Http\Controllers\Controller;
use App\Models\Maquina;
use App\Models\RefaccionMaquina;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

/**
 * Refacciones y accesorios de una máquina. Se desactivan en lugar de eliminarse.
 */
class RefaccionMaquinaController extends Controller
{
    public function store(Request $request, Maquina $maquina): RedirectResponse
    {
        Gate::authorize('maquinaria.maquinas.administrar');

        $maquina->refacciones()->create($this->validar($request));
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Refacción agregada.']);

        return back();
    }

    public function update(Request $request, Maquina $maquina, RefaccionMaquina $refaccion): RedirectResponse
    {
        Gate::authorize('maquinaria.maquinas.administrar');
        abort_unless($refaccion->maquina_id === $maquina->id, 404);

        $refaccion->update($this->validar($request));
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Refacción actualizada.']);

        return back();
    }

    /**
     * @return array<string, mixed>
     */
    private function validar(Request $request): array
    {
        foreach (['numero_parte', 'articulo_inventario_id', 'notas'] as $campo) {
            if ($request->input($campo) === '') {
                $request->merge([$campo => null]);
            }
        }

        return $request->validate([
            'tipo' => ['required', Rule::enum(TipoRefaccion::class)],
            'nombre' => ['required', 'string', 'max:160'],
            'numero_parte' => ['nullable', 'string', 'max:120'],
            'articulo_inventario_id' => ['nullable', 'integer', Rule::exists('articulos_inventario', 'id')],
            'notas' => ['nullable', 'string', 'max:500'],
            'activo' => ['boolean'],
        ]);
    }
}
