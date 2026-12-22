<?php

namespace App\Http\Controllers\Admin\Maquinaria;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Maquinaria\GuardarTipoMaquinaRequest;
use App\Models\TipoMaquina;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Catálogo de tipos de máquina (sin datos precargados). Se desactivan, no se eliminan.
 */
class TipoMaquinaController extends Controller
{
    public function index(Request $request): Response
    {
        Gate::authorize('maquinaria.maquinas.consultar');

        return Inertia::render('admin/maquinaria/tipos/Index', [
            'tipos' => TipoMaquina::query()->withCount('maquinas')->orderByDesc('activo')->orderBy('nombre')->get()
                ->map(fn (TipoMaquina $tipo): array => [
                    'id' => $tipo->id,
                    'clave' => $tipo->clave,
                    'nombre' => $tipo->nombre,
                    'descripcion' => $tipo->descripcion,
                    'activo' => $tipo->activo,
                    'maquinas' => (int) $tipo->getAttribute('maquinas_count'),
                ]),
            'puedeAdministrar' => $request->user()?->can('maquinaria.maquinas.administrar') ?? false,
        ]);
    }

    public function store(GuardarTipoMaquinaRequest $request): RedirectResponse
    {
        $tipo = TipoMaquina::query()->create($request->validated());

        Inertia::flash('toast', ['type' => 'success', 'message' => "Tipo «{$tipo->nombre}» creado."]);

        return to_route('admin.maquinaria.tipos.index');
    }

    public function update(GuardarTipoMaquinaRequest $request, TipoMaquina $tipo): RedirectResponse
    {
        $tipo->update($request->validated());

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Tipo de máquina actualizado.']);

        return to_route('admin.maquinaria.tipos.index');
    }
}
