<?php

namespace App\Http\Controllers\Admin\Compras;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Compras\GuardarArticuloProveedorRequest;
use App\Models\ArticuloInventario;
use App\Models\Proveedor;
use App\Services\Auditoria\RegistradorAuditoria;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;

/**
 * Artículos que surte un proveedor (SKU del proveedor, costo de referencia, días de entrega, preferido).
 * Un artículo tiene a lo sumo un proveedor preferido.
 */
class ArticuloProveedorController extends Controller
{
    public function __construct(private readonly RegistradorAuditoria $auditoria) {}

    public function store(GuardarArticuloProveedorRequest $request, Proveedor $proveedor): RedirectResponse
    {
        $articuloId = $request->integer('articulo_inventario_id');
        $datos = $request->datosPivote();

        DB::transaction(function () use ($proveedor, $articuloId, $datos): void {
            if ($datos['es_preferido']) {
                DB::table('articulo_proveedor')
                    ->where('articulo_inventario_id', $articuloId)
                    ->where('proveedor_id', '!=', $proveedor->id)
                    ->update(['es_preferido' => false, 'updated_at' => now()]);
            }

            $proveedor->articulos()->syncWithoutDetaching([$articuloId => $datos]);

            $this->auditoria->registrar(
                accion: 'editar',
                modulo: 'compras',
                entidad: $proveedor,
                valoresNuevos: ['articulo_inventario_id' => $articuloId, ...$datos],
                descripcion: "Artículo #{$articuloId} surtido por {$proveedor->nombre_comercial}",
            );
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Artículo del proveedor guardado.']);

        return to_route('admin.compras.proveedores.show', $proveedor);
    }

    public function destroy(Proveedor $proveedor, ArticuloInventario $articulo): RedirectResponse
    {
        Gate::authorize('compras.proveedores.gestionar');

        $proveedor->articulos()->detach($articulo->id);

        $this->auditoria->registrar(
            accion: 'editar',
            modulo: 'compras',
            entidad: $proveedor,
            valoresAnteriores: ['articulo_inventario_id' => $articulo->id],
            descripcion: "Artículo #{$articulo->id} ya no lo surte {$proveedor->nombre_comercial}",
        );

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Artículo quitado del proveedor.']);

        return to_route('admin.compras.proveedores.show', $proveedor);
    }
}
