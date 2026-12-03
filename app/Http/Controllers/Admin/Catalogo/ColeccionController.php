<?php

namespace App\Http\Controllers\Admin\Catalogo;

use App\Actions\Catalogo\GestionarColecciones;
use App\Enums\EstadoProducto;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Catalogo\GuardarColeccionRequest;
use App\Models\Coleccion;
use App\Models\Producto;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Colecciones comerciales y sus productos ordenados.
 */
class ColeccionController extends Controller
{
    public function __construct(private readonly GestionarColecciones $colecciones) {}

    public function index(Request $request): Response
    {
        Gate::authorize('catalogo.colecciones.gestionar');

        $filtros = $request->validate(['buscar' => ['nullable', 'string', 'max:100']]);

        $colecciones = Coleccion::query()
            ->withCount('productos')
            ->when($filtros['buscar'] ?? null, fn ($consulta, string $buscar) => $consulta->where('nombre', 'like', "%{$buscar}%"))
            ->orderBy('orden')
            ->orderBy('nombre')
            ->paginate(25)
            ->withQueryString()
            ->through(fn (Coleccion $coleccion): array => [
                'id' => $coleccion->id,
                'nombre' => $coleccion->nombre,
                'slug' => $coleccion->slug,
                'visible' => $coleccion->visible,
                'destacada' => $coleccion->destacada,
                'orden' => $coleccion->orden,
                'productos' => (int) $coleccion->getAttribute('productos_count'),
            ]);

        return Inertia::render('admin/catalogo/colecciones/Index', [
            'colecciones' => $colecciones,
            'filtros' => ['buscar' => $filtros['buscar'] ?? ''],
        ]);
    }

    public function create(): Response
    {
        Gate::authorize('catalogo.colecciones.gestionar');

        return Inertia::render('admin/catalogo/colecciones/Formulario', [
            'coleccion' => null,
            'productosDisponibles' => [],
        ]);
    }

    public function store(GuardarColeccionRequest $request): RedirectResponse
    {
        $coleccion = $this->colecciones->guardar(null, $request->datos(), $request->imagen());

        Inertia::flash('toast', ['type' => 'success', 'message' => "Colección «{$coleccion->nombre}» creada."]);

        return to_route('admin.catalogo.colecciones.edit', $coleccion);
    }

    public function edit(Coleccion $coleccion): Response
    {
        Gate::authorize('catalogo.colecciones.gestionar');

        $productos = $coleccion->productos()->orderBy('producto_coleccion.orden')->get(['productos.id', 'productos.nombre', 'productos.estado']);

        return Inertia::render('admin/catalogo/colecciones/Formulario', [
            'coleccion' => [
                'id' => $coleccion->id,
                'nombre' => $coleccion->nombre,
                'slug' => $coleccion->slug,
                'descripcion' => $coleccion->descripcion,
                'orden' => $coleccion->orden,
                'visible' => $coleccion->visible,
                'destacada' => $coleccion->destacada,
                'seo_titulo' => $coleccion->seo_titulo,
                'seo_descripcion' => $coleccion->seo_descripcion,
                'imagen_url' => $coleccion->imagen_ruta !== null ? Storage::disk('public')->url($coleccion->imagen_ruta) : null,
                'productos' => $productos->map(fn (Producto $producto): array => [
                    'id' => $producto->id,
                    'nombre' => $producto->nombre,
                    'estado' => $producto->estado->etiqueta(),
                ])->values(),
            ],
            'productosDisponibles' => Producto::query()
                ->where('estado', '!=', EstadoProducto::Archivado)
                ->orderBy('nombre')
                ->get(['id', 'nombre', 'estado'])
                ->map(fn (Producto $producto): array => ['id' => $producto->id, 'nombre' => $producto->nombre, 'estado' => $producto->estado->etiqueta()])
                ->values(),
        ]);
    }

    public function update(GuardarColeccionRequest $request, Coleccion $coleccion): RedirectResponse
    {
        $this->colecciones->guardar($coleccion, $request->datos(), $request->imagen(), $request->boolean('quitar_imagen'));

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Colección actualizada.']);

        return to_route('admin.catalogo.colecciones.edit', $coleccion);
    }

    public function productos(Request $request, Coleccion $coleccion): RedirectResponse
    {
        Gate::authorize('catalogo.colecciones.gestionar');

        $datos = $request->validate([
            'productos' => ['present', 'array', 'max:500'],
            'productos.*' => ['integer', 'distinct', Rule::exists('productos', 'id')->whereNull('deleted_at')],
        ]);

        $this->colecciones->sincronizarProductos($coleccion, array_values(array_map('intval', $datos['productos'])));

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Productos de la colección actualizados.']);

        return back();
    }

    public function destroy(Coleccion $coleccion): RedirectResponse
    {
        Gate::authorize('catalogo.colecciones.gestionar');

        $this->colecciones->eliminar($coleccion);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Colección eliminada.']);

        return to_route('admin.catalogo.colecciones.index');
    }
}
