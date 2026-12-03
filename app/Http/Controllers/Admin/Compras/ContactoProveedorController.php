<?php

namespace App\Http\Controllers\Admin\Compras;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Compras\GuardarContactoProveedorRequest;
use App\Models\ContactoProveedor;
use App\Models\Proveedor;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;

/**
 * Contactos de un proveedor (edición en línea desde el detalle). Solo un contacto principal por proveedor.
 */
class ContactoProveedorController extends Controller
{
    public function store(GuardarContactoProveedorRequest $request, Proveedor $proveedor): RedirectResponse
    {
        DB::transaction(function () use ($request, $proveedor): void {
            $contacto = $proveedor->contactos()->create($request->validated());
            $this->asegurarUnicoPrincipal($proveedor, $contacto);
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Contacto agregado.']);

        return to_route('admin.compras.proveedores.show', $proveedor);
    }

    public function update(GuardarContactoProveedorRequest $request, Proveedor $proveedor, ContactoProveedor $contacto): RedirectResponse
    {
        DB::transaction(function () use ($request, $proveedor, $contacto): void {
            $contacto->update($request->validated());
            $this->asegurarUnicoPrincipal($proveedor, $contacto);
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Contacto actualizado.']);

        return to_route('admin.compras.proveedores.show', $proveedor);
    }

    public function destroy(Proveedor $proveedor, ContactoProveedor $contacto): RedirectResponse
    {
        Gate::authorize('compras.proveedores.gestionar');

        $contacto->delete();

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Contacto eliminado.']);

        return to_route('admin.compras.proveedores.show', $proveedor);
    }

    private function asegurarUnicoPrincipal(Proveedor $proveedor, ContactoProveedor $contacto): void
    {
        if (! $contacto->es_principal) {
            return;
        }

        $proveedor->contactos()->whereKeyNot($contacto->id)->where('es_principal', true)->get()
            ->each(fn (ContactoProveedor $otro) => $otro->update(['es_principal' => false]));
    }
}
