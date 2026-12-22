<?php

namespace App\Http\Controllers\Admin\Contenido;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Contenido\GuardarEscenaProcesoRequest;
use App\Models\EscenaProceso;
use App\Services\Contenido\SerializadorMedios;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Escenas de la sección «proceso».
 */
class EscenaProcesoController extends Controller
{
    public function index(SerializadorMedios $medios): Response
    {
        Gate::authorize('contenido.lineas.gestionar');

        return Inertia::render('admin/contenido/escenas/Index', [
            'escenas' => EscenaProceso::query()->with('medio')->orderBy('orden')->orderBy('id')->get()
                ->map(fn (EscenaProceso $escena): array => [
                    'id' => $escena->id,
                    'palabra' => $escena->palabra,
                    'frase' => $escena->frase,
                    'archivo_medio_id' => $escena->archivo_medio_id,
                    'orden' => $escena->orden,
                    'visible' => $escena->visible,
                    'miniatura' => $escena->medio !== null ? $medios->desdeArchivo($escena->medio)['url'] : null,
                ])->values(),
            'medios' => PaginaController::opcionesMedios($medios),
        ]);
    }

    public function store(GuardarEscenaProcesoRequest $request): RedirectResponse
    {
        EscenaProceso::query()->create($request->datos());

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Escena creada.']);

        return back();
    }

    public function update(GuardarEscenaProcesoRequest $request, EscenaProceso $escena): RedirectResponse
    {
        $escena->update($request->datos());

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Escena guardada.']);

        return back();
    }

    public function destroy(EscenaProceso $escena): RedirectResponse
    {
        Gate::authorize('contenido.lineas.gestionar');

        $escena->delete();

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Escena eliminada.']);

        return back();
    }
}
