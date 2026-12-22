<?php

namespace App\Http\Controllers\Admin\Contenido;

use App\Actions\Contenido\GestionarSecciones;
use App\Enums\TipoSeccion;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Contenido\GuardarSeccionRequest;
use App\Models\PaginaContenido;
use App\Models\SeccionContenido;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;

/**
 * Secciones del borrador de una página. Nada de esto cambia el sitio hasta publicar.
 */
class SeccionController extends Controller
{
    public function __construct(private readonly GestionarSecciones $secciones) {}

    public function store(GuardarSeccionRequest $request, PaginaContenido $pagina): RedirectResponse
    {
        /** @var TipoSeccion $tipo */
        $tipo = $request->tipo();
        $this->secciones->crear($pagina, $tipo, $request->valores());

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Sección agregada al borrador.']);

        return back();
    }

    public function update(GuardarSeccionRequest $request, PaginaContenido $pagina, SeccionContenido $seccion): RedirectResponse
    {
        $this->asegurarPertenencia($pagina, $seccion);
        $this->secciones->actualizar($seccion, $request->valores());

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Sección guardada en el borrador.']);

        return back();
    }

    public function visibilidad(Request $request, PaginaContenido $pagina, SeccionContenido $seccion): RedirectResponse
    {
        Gate::authorize('contenido.paginas.editar');
        $this->asegurarPertenencia($pagina, $seccion);

        $datos = $request->validate(['visible' => ['required', 'boolean']]);
        $this->secciones->cambiarVisibilidad($seccion, (bool) $datos['visible']);

        return back();
    }

    public function reordenar(Request $request, PaginaContenido $pagina): RedirectResponse
    {
        Gate::authorize('contenido.paginas.editar');

        $datos = $request->validate([
            'secciones' => ['required', 'array', 'max:100'],
            'secciones.*' => ['integer', 'distinct'],
        ]);

        $this->secciones->reordenar($pagina, array_values(array_map('intval', $datos['secciones'])));

        return back();
    }

    public function destroy(PaginaContenido $pagina, SeccionContenido $seccion): RedirectResponse
    {
        Gate::authorize('contenido.paginas.editar');
        $this->asegurarPertenencia($pagina, $seccion);

        $this->secciones->eliminar($seccion);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Sección eliminada del borrador.']);

        return back();
    }

    private function asegurarPertenencia(PaginaContenido $pagina, SeccionContenido $seccion): void
    {
        abort_unless($seccion->pagina_contenido_id === $pagina->id, 404);
    }
}
