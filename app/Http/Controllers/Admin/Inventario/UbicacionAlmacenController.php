<?php

namespace App\Http\Controllers\Admin\Inventario;

use App\Actions\Inventario\GestionarUbicaciones;
use App\Enums\TipoUbicacionAlmacen;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Inventario\GuardarUbicacionRequest;
use App\Models\Almacen;
use App\Models\Existencia;
use App\Models\UbicacionAlmacen;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Ubicaciones internas de un almacén (zona, estante, contenedor…). Alta y edición en la misma pantalla.
 */
class UbicacionAlmacenController extends Controller
{
    public function __construct(private readonly GestionarUbicaciones $ubicaciones) {}

    public function index(Almacen $almacen): Response
    {
        Gate::authorize('inventario.almacenes.gestionar');

        $ubicaciones = $almacen->ubicaciones()
            ->addSelect(['articulos_con_existencia' => Existencia::query()
                ->selectRaw('count(distinct articulo_inventario_id)')
                ->whereColumn('existencias.ubicacion_almacen_id', 'ubicaciones_almacen.id')
                ->where('cantidad', '!=', 0)])
            ->orderByDesc('activo')
            ->orderBy('codigo')
            ->get()
            ->map(fn (UbicacionAlmacen $ubicacion): array => [
                'id' => $ubicacion->id,
                'codigo' => $ubicacion->codigo,
                'nombre' => $ubicacion->nombre,
                'tipo' => $ubicacion->tipo->value,
                'tipo_etiqueta' => $ubicacion->tipo->etiqueta(),
                'activo' => $ubicacion->activo,
                'articulos_con_existencia' => (int) $ubicacion->getAttribute('articulos_con_existencia'),
            ]);

        return Inertia::render('admin/inventario/ubicaciones/Index', [
            'almacen' => ['id' => $almacen->id, 'nombre' => $almacen->nombre, 'clave' => $almacen->clave, 'activo' => $almacen->activo],
            'ubicaciones' => $ubicaciones,
            'tipos' => TipoUbicacionAlmacen::opciones(),
        ]);
    }

    public function store(GuardarUbicacionRequest $request, Almacen $almacen): RedirectResponse
    {
        $ubicacion = $this->ubicaciones->guardar($almacen, null, $request->datos());

        Inertia::flash('toast', ['type' => 'success', 'message' => "Ubicación {$ubicacion->codigo} creada."]);

        return to_route('admin.inventario.almacenes.ubicaciones.index', $almacen);
    }

    public function update(GuardarUbicacionRequest $request, Almacen $almacen, UbicacionAlmacen $ubicacion): RedirectResponse
    {
        abort_unless($ubicacion->almacen_id === $almacen->id, 404);

        $this->ubicaciones->guardar($almacen, $ubicacion, $request->datos());

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Ubicación actualizada.']);

        return to_route('admin.inventario.almacenes.ubicaciones.index', $almacen);
    }

    public function destroy(Almacen $almacen, UbicacionAlmacen $ubicacion): RedirectResponse
    {
        Gate::authorize('inventario.almacenes.gestionar');
        abort_unless($ubicacion->almacen_id === $almacen->id, 404);

        $eliminada = $this->ubicaciones->eliminar($ubicacion);

        Inertia::flash('toast', ['type' => 'success', 'message' => $eliminada
            ? 'Ubicación eliminada.'
            : 'La ubicación tiene movimientos o conteos: se desactivó en lugar de eliminarse.']);

        return to_route('admin.inventario.almacenes.ubicaciones.index', $almacen);
    }
}
