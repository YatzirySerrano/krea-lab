<?php

namespace App\Http\Controllers\Admin\Configuracion;

use App\Enums\MagnitudUnidad;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Configuracion\GuardarUnidadMedidaRequest;
use App\Models\UnidadMedida;
use Illuminate\Http\RedirectResponse;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Catálogo de unidades de medida. Las unidades en uso no se eliminan: se desactivan.
 */
class UnidadMedidaController extends Controller
{
    public function index(): Response
    {
        $unidades = UnidadMedida::query()
            ->withCount('articulos')
            ->orderBy('magnitud')
            ->orderBy('factor_base')
            ->orderBy('nombre')
            ->get()
            ->map(fn (UnidadMedida $unidad): array => [
                'id' => $unidad->id,
                'nombre' => $unidad->nombre,
                'clave' => $unidad->clave,
                'magnitud' => $unidad->magnitud->value,
                'magnitud_etiqueta' => $unidad->magnitud->etiqueta(),
                'factor_base' => $unidad->factor_base,
                'decimales' => $unidad->decimales,
                'activo' => $unidad->activo,
                'en_uso' => $unidad->articulos_count > 0,
            ]);

        return Inertia::render('admin/configuracion/unidades/Index', [
            'unidades' => $unidades,
            'magnitudes' => MagnitudUnidad::opciones(),
        ]);
    }

    public function store(GuardarUnidadMedidaRequest $request): RedirectResponse
    {
        $unidad = UnidadMedida::query()->create($request->datos());

        Inertia::flash('toast', ['type' => 'success', 'message' => "Unidad «{$unidad->nombre}» creada."]);

        return to_route('admin.configuracion.unidades.index');
    }

    public function update(GuardarUnidadMedidaRequest $request, UnidadMedida $unidad): RedirectResponse
    {
        $unidad->update($request->datos());

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Unidad actualizada.']);

        return to_route('admin.configuracion.unidades.index');
    }

    public function destroy(UnidadMedida $unidad): RedirectResponse
    {
        if ($unidad->articulos()->exists()) {
            throw ValidationException::withMessages([
                'registro' => "La unidad «{$unidad->nombre}» se usa en inventario y no puede eliminarse. Desactívala en su lugar.",
            ]);
        }

        $unidad->delete();

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Unidad eliminada.']);

        return to_route('admin.configuracion.unidades.index');
    }
}
