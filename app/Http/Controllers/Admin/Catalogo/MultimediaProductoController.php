<?php

namespace App\Http\Controllers\Admin\Catalogo;

use App\Actions\Catalogo\GestionarMultimedia;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Catalogo\ReglasCatalogo;
use App\Http\Requests\Admin\Catalogo\SubirMultimediaRequest;
use App\Models\MultimediaProducto;
use App\Models\Producto;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;

/**
 * Imágenes y videos de un producto.
 */
class MultimediaProductoController extends Controller
{
    public function __construct(private readonly GestionarMultimedia $multimedia) {}

    public function store(SubirMultimediaRequest $request, Producto $producto): RedirectResponse
    {
        $archivo = $request->archivo();

        if ($archivo !== null) {
            $this->multimedia->agregarArchivo($producto, $request->tipo(), $archivo, $request->textoAlternativo());
        } else {
            $this->multimedia->agregarVideoExterno($producto, $request->string('url_externa')->trim()->toString(), $request->textoAlternativo());
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Multimedia agregada.']);

        return back();
    }

    public function update(Request $request, Producto $producto, MultimediaProducto $multimedia): RedirectResponse
    {
        Gate::authorize('catalogo.productos.editar');
        abort_unless($multimedia->producto_id === $producto->id, 404);

        $request->validate([
            'texto_alternativo' => ReglasCatalogo::textoPlano(200),
            'orden' => ['required', 'integer', 'min:0', 'max:65535'],
            'es_principal' => ['boolean'],
        ], ReglasCatalogo::mensajes());

        $this->multimedia->actualizar(
            $multimedia,
            $request->filled('texto_alternativo') ? $request->string('texto_alternativo')->trim()->toString() : null,
            $request->integer('orden'),
            $request->boolean('es_principal'),
        );

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Multimedia actualizada.']);

        return back();
    }

    public function reordenar(Request $request, Producto $producto): RedirectResponse
    {
        Gate::authorize('catalogo.productos.editar');

        $validados = $request->validate([
            'ids' => ['required', 'array', 'min:1', 'max:200'],
            'ids.*' => ['integer', 'distinct'],
        ]);

        /** @var list<int> $ids */
        $ids = array_map(intval(...), array_values($validados['ids']));
        $this->multimedia->reordenar($producto, $ids);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Orden actualizado.']);

        return back();
    }

    public function destroy(Producto $producto, MultimediaProducto $multimedia): RedirectResponse
    {
        Gate::authorize('catalogo.productos.editar');
        abort_unless($multimedia->producto_id === $producto->id, 404);

        $this->multimedia->eliminar($multimedia);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Multimedia eliminada.']);

        return back();
    }
}
