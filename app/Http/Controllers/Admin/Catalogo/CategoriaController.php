<?php

namespace App\Http\Controllers\Admin\Catalogo;

use App\Actions\Catalogo\ArbolCategorias;
use App\Actions\Catalogo\GestionarCategorias;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Catalogo\GuardarCategoriaRequest;
use App\Models\CategoriaProducto;
use App\Support\Formato;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Árbol de categorías y subcategorías de productos.
 */
class CategoriaController extends Controller
{
    public function __construct(
        private readonly GestionarCategorias $categorias,
        private readonly ArbolCategorias $arbol,
    ) {}

    public function index(): Response
    {
        Gate::authorize('catalogo.categorias.gestionar');

        return Inertia::render('admin/catalogo/categorias/Index', [
            'categorias' => array_map(fn (array $nodo): array => [
                'id' => $nodo['categoria']->id,
                'nombre' => $nodo['categoria']->nombre,
                'slug' => $nodo['categoria']->slug,
                'ruta' => $nodo['ruta'],
                'profundidad' => $nodo['profundidad'],
                'categoria_padre_id' => $nodo['categoria']->categoria_padre_id,
                'descripcion' => $nodo['categoria']->descripcion,
                'orden' => $nodo['categoria']->orden,
                'visible' => $nodo['categoria']->visible,
                'seo_titulo' => $nodo['categoria']->seo_titulo,
                'seo_descripcion' => $nodo['categoria']->seo_descripcion,
                'imagen_url' => $nodo['categoria']->imagen_ruta !== null ? Storage::disk('public')->url($nodo['categoria']->imagen_ruta) : null,
                'subcategorias' => (int) $nodo['categoria']->getAttribute('hijas_count'),
                'productos' => (int) $nodo['categoria']->getAttribute('productos_count'),
            ], $this->arbol->recorrer()),
            'eliminadas' => CategoriaProducto::onlyTrashed()
                ->with(['padre' => fn ($q) => $q->withTrashed()->select(['id', 'nombre', 'deleted_at'])])
                ->orderByDesc('deleted_at')
                ->limit(100)
                ->get()
                ->map(fn (CategoriaProducto $categoria): array => [
                    'id' => $categoria->id,
                    'nombre' => $categoria->nombre,
                    'slug' => $categoria->slug,
                    'padre' => $categoria->padre?->nombre,
                    'padre_eliminado' => $categoria->padre?->trashed() ?? false,
                    'eliminada' => Formato::fechaHora($categoria->deleted_at),
                ])->all(),
        ]);
    }

    public function store(GuardarCategoriaRequest $request): RedirectResponse
    {
        $categoria = $this->categorias->guardar(null, $request->datos(), $request->imagen());

        Inertia::flash('toast', ['type' => 'success', 'message' => "Categoría «{$categoria->nombre}» creada."]);

        return to_route('admin.catalogo.categorias.index');
    }

    public function update(GuardarCategoriaRequest $request, CategoriaProducto $categoria): RedirectResponse
    {
        $this->categorias->guardar($categoria, $request->datos(), $request->imagen(), $request->boolean('quitar_imagen'));

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Categoría actualizada.']);

        return to_route('admin.catalogo.categorias.index');
    }

    public function restaurar(int $categoria): RedirectResponse
    {
        Gate::authorize('catalogo.categorias.gestionar');

        $restaurada = $this->categorias->restaurar(CategoriaProducto::onlyTrashed()->findOrFail($categoria));

        Inertia::flash('toast', ['type' => 'success', 'message' => "Categoría «{$restaurada->nombre}» restaurada."]);

        return to_route('admin.catalogo.categorias.index');
    }

    public function destroy(CategoriaProducto $categoria): RedirectResponse
    {
        Gate::authorize('catalogo.categorias.gestionar');

        $this->categorias->eliminar($categoria);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Categoría eliminada.']);

        return to_route('admin.catalogo.categorias.index');
    }
}
