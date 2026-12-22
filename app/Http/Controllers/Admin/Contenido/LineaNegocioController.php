<?php

namespace App\Http\Controllers\Admin\Contenido;

use App\Actions\Catalogo\GenerarIdentificadores;
use App\Enums\TipoPagina;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Contenido\GuardarLineaNegocioRequest;
use App\Models\CategoriaProducto;
use App\Models\Coleccion;
use App\Models\LineaNegocio;
use App\Models\PaginaContenido;
use App\Services\Contenido\SerializadorMedios;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Líneas de negocio. Una línea solo llega al público si está publicada, visible y disponible.
 */
class LineaNegocioController extends Controller
{
    public function __construct(private readonly GenerarIdentificadores $identificadores) {}

    public function index(SerializadorMedios $medios): Response
    {
        Gate::authorize('contenido.lineas.gestionar');

        return Inertia::render('admin/contenido/lineas/Index', [
            'lineas' => LineaNegocio::query()->with(['medio', 'pagina:id,titulo', 'categoria:id,nombre', 'coleccion:id,nombre'])->orderBy('orden')->orderBy('id')->get()
                ->map(fn (LineaNegocio $linea): array => [
                    'id' => $linea->id,
                    'titulo' => $linea->titulo,
                    'slug' => $linea->slug,
                    'resumen' => $linea->resumen,
                    'descripcion' => $linea->descripcion,
                    'archivo_medio_id' => $linea->archivo_medio_id,
                    'pagina_contenido_id' => $linea->pagina_contenido_id,
                    'categoria_producto_id' => $linea->categoria_producto_id,
                    'coleccion_id' => $linea->coleccion_id,
                    'orden' => $linea->orden,
                    'visible' => $linea->visible,
                    'disponible' => $linea->disponible,
                    'publicada' => $linea->publicada,
                    'miniatura' => $linea->medio !== null ? $medios->desdeArchivo($linea->medio)['url'] : null,
                    'destino' => $linea->pagina->titulo ?? $linea->categoria->nombre ?? $linea->coleccion->nombre ?? null,
                ])->values(),
            'opciones' => [
                'paginas' => PaginaContenido::query()->where('tipo', TipoPagina::Servicio)->orderBy('titulo')->get(['id', 'titulo'])->map(fn (PaginaContenido $p): array => ['id' => $p->id, 'nombre' => $p->titulo])->values(),
                'categorias' => CategoriaProducto::query()->orderBy('nombre')->get(['id', 'nombre'])->map(fn (CategoriaProducto $c): array => ['id' => $c->id, 'nombre' => $c->nombre])->values(),
                'colecciones' => Coleccion::query()->orderBy('nombre')->get(['id', 'nombre'])->map(fn (Coleccion $c): array => ['id' => $c->id, 'nombre' => $c->nombre])->values(),
                'medios' => PaginaController::opcionesMedios($medios),
            ],
        ]);
    }

    public function store(GuardarLineaNegocioRequest $request): RedirectResponse
    {
        $datos = $request->datos();
        $datos['slug'] ??= $this->identificadores->slug('lineas_negocio', $datos['titulo']);

        LineaNegocio::query()->create($datos);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Línea de negocio creada.']);

        return back();
    }

    public function update(GuardarLineaNegocioRequest $request, LineaNegocio $linea): RedirectResponse
    {
        $datos = $request->datos();
        $datos['slug'] ??= $linea->slug;

        $linea->update($datos);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Línea de negocio guardada.']);

        return back();
    }

    public function destroy(LineaNegocio $linea): RedirectResponse
    {
        Gate::authorize('contenido.lineas.gestionar');

        $linea->delete();

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Línea de negocio eliminada.']);

        return back();
    }
}
