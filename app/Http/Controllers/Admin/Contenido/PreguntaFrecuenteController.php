<?php

namespace App\Http\Controllers\Admin\Contenido;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Contenido\GuardarPreguntaFrecuenteRequest;
use App\Models\PreguntaFrecuente;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Preguntas frecuentes (texto plano).
 */
class PreguntaFrecuenteController extends Controller
{
    public function index(): Response
    {
        Gate::authorize('contenido.preguntas.gestionar');

        return Inertia::render('admin/contenido/preguntas/Index', [
            'preguntas' => PreguntaFrecuente::query()->orderBy('categoria')->orderBy('orden')->orderBy('id')->get()
                ->map(fn (PreguntaFrecuente $pregunta): array => [
                    'id' => $pregunta->id,
                    'pregunta' => $pregunta->pregunta,
                    'respuesta' => $pregunta->respuesta,
                    'categoria' => $pregunta->categoria,
                    'orden' => $pregunta->orden,
                    'publicada' => $pregunta->publicada,
                ])->values(),
            'categorias' => PreguntaFrecuente::query()->whereNotNull('categoria')->distinct()->orderBy('categoria')->pluck('categoria')->values(),
        ]);
    }

    public function store(GuardarPreguntaFrecuenteRequest $request): RedirectResponse
    {
        PreguntaFrecuente::query()->create($request->datos());

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Pregunta creada.']);

        return back();
    }

    public function update(GuardarPreguntaFrecuenteRequest $request, PreguntaFrecuente $pregunta): RedirectResponse
    {
        $pregunta->update($request->datos());

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Pregunta guardada.']);

        return back();
    }

    public function destroy(PreguntaFrecuente $pregunta): RedirectResponse
    {
        Gate::authorize('contenido.preguntas.gestionar');

        $pregunta->delete();

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Pregunta eliminada.']);

        return back();
    }
}
