<?php

namespace App\Http\Controllers\Admin\Configuracion;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Configuracion\GuardarCategoriaMaterialRequest;
use App\Models\CategoriaMaterial;
use Illuminate\Http\RedirectResponse;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Catálogo de categorías de materiales. Las categorías con materiales no se eliminan: se desactivan.
 */
class CategoriaMaterialController extends Controller
{
    public function index(): Response
    {
        $categorias = CategoriaMaterial::query()
            ->withCount('materiales')
            ->orderByDesc('activo')
            ->orderBy('nombre')
            ->get()
            ->map(fn (CategoriaMaterial $categoria): array => [
                'id' => $categoria->id,
                'nombre' => $categoria->nombre,
                'descripcion' => $categoria->descripcion,
                'activo' => $categoria->activo,
                'materiales' => $categoria->materiales_count,
            ]);

        return Inertia::render('admin/configuracion/categorias-materiales/Index', [
            'categorias' => $categorias,
        ]);
    }

    public function store(GuardarCategoriaMaterialRequest $request): RedirectResponse
    {
        $categoria = CategoriaMaterial::query()->create($request->datos());

        Inertia::flash('toast', ['type' => 'success', 'message' => "Categoría «{$categoria->nombre}» creada."]);

        return to_route('admin.configuracion.categorias.index');
    }

    public function update(GuardarCategoriaMaterialRequest $request, CategoriaMaterial $categoria): RedirectResponse
    {
        $categoria->update($request->datos());

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Categoría actualizada.']);

        return to_route('admin.configuracion.categorias.index');
    }

    public function destroy(CategoriaMaterial $categoria): RedirectResponse
    {
        if ($categoria->materiales()->exists()) {
            throw ValidationException::withMessages([
                'registro' => "La categoría «{$categoria->nombre}» tiene materiales y no puede eliminarse. Desactívala en su lugar.",
            ]);
        }

        $categoria->delete();

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Categoría eliminada.']);

        return to_route('admin.configuracion.categorias.index');
    }
}
