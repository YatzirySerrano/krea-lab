<?php

namespace App\Http\Controllers\Admin\Inventario;

use App\Actions\Inventario\GestionarAlmacenes;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Inventario\GuardarAlmacenRequest;
use App\Models\Almacen;
use App\Models\Existencia;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Almacenes físicos. Alta y edición en la misma pantalla; baja lógica cuando el almacén ya tiene historia.
 */
class AlmacenController extends Controller
{
    public function __construct(private readonly GestionarAlmacenes $almacenes) {}

    public function index(Request $request): Response
    {
        Gate::authorize('inventario.almacenes.gestionar');

        $almacenes = Almacen::query()
            ->withCount(['ubicaciones'])
            ->addSelect(['articulos_con_existencia' => Existencia::query()
                ->selectRaw('count(distinct articulo_inventario_id)')
                ->whereColumn('existencias.almacen_id', 'almacenes.id')
                ->where('cantidad', '!=', 0)])
            ->orderByDesc('es_predeterminado')
            ->orderByDesc('activo')
            ->orderBy('nombre')
            ->get()
            ->map(fn (Almacen $almacen): array => [
                'id' => $almacen->id,
                'nombre' => $almacen->nombre,
                'clave' => $almacen->clave,
                'direccion' => $almacen->direccion,
                'es_predeterminado' => $almacen->es_predeterminado,
                'activo' => $almacen->activo,
                'articulos_con_existencia' => (int) $almacen->getAttribute('articulos_con_existencia'),
                'ubicaciones' => (int) $almacen->getAttribute('ubicaciones_count'),
            ]);

        return Inertia::render('admin/inventario/almacenes/Index', [
            'almacenes' => $almacenes,
        ]);
    }

    public function store(GuardarAlmacenRequest $request): RedirectResponse
    {
        /** @var array{nombre: string, clave: string, direccion?: string|null, es_predeterminado?: bool, activo?: bool} $datos */
        $datos = $request->validated();
        $almacen = $this->almacenes->guardar(null, $datos);

        Inertia::flash('toast', ['type' => 'success', 'message' => "Almacén «{$almacen->nombre}» creado."]);

        return to_route('admin.inventario.almacenes.index');
    }

    public function update(GuardarAlmacenRequest $request, Almacen $almacen): RedirectResponse
    {
        /** @var array{nombre: string, clave: string, direccion?: string|null, es_predeterminado?: bool, activo?: bool} $datos */
        $datos = $request->validated();
        $this->almacenes->guardar($almacen, $datos);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Almacén actualizado.']);

        return to_route('admin.inventario.almacenes.index');
    }

    public function destroy(Almacen $almacen): RedirectResponse
    {
        Gate::authorize('inventario.almacenes.gestionar');

        $eliminado = $this->almacenes->eliminar($almacen);

        Inertia::flash('toast', ['type' => 'success', 'message' => $eliminado
            ? 'Almacén eliminado.'
            : 'El almacén tiene existencias, movimientos o compras: se desactivó en lugar de eliminarse.']);

        return to_route('admin.inventario.almacenes.index');
    }
}
