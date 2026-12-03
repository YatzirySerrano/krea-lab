<?php

namespace App\Http\Controllers\Admin\Configuracion;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Configuracion\GuardarImpuestoRequest;
use App\Models\Impuesto;
use App\Support\Decimal;
use Illuminate\Http\RedirectResponse;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Catálogo de impuestos. No hay tasas precargadas: las define la persona dueña del negocio con su contador.
 * Las órdenes de compra copian la tasa al capturarse, por lo que solo los productos impiden eliminar un impuesto.
 */
class ImpuestoController extends Controller
{
    public function index(): Response
    {
        $impuestos = Impuesto::query()
            ->withCount(['productos', 'lineasOrdenCompra'])
            ->orderByDesc('activo')
            ->orderBy('nombre')
            ->get()
            ->map(fn (Impuesto $impuesto): array => [
                'id' => $impuesto->id,
                'nombre' => $impuesto->nombre,
                'clave' => $impuesto->clave,
                'tipo' => $impuesto->tipo,
                'tasa' => $impuesto->tasa,
                'porcentaje' => self::tasaAPorcentaje($impuesto->tasa),
                'activo' => $impuesto->activo,
                'en_uso' => $impuesto->productos_count > 0 || $impuesto->lineas_orden_compra_count > 0,
            ]);

        return Inertia::render('admin/configuracion/impuestos/Index', [
            'impuestos' => $impuestos,
        ]);
    }

    public function store(GuardarImpuestoRequest $request): RedirectResponse
    {
        $impuesto = Impuesto::query()->create($request->datos());

        Inertia::flash('toast', ['type' => 'success', 'message' => "Impuesto «{$impuesto->nombre}» creado."]);

        return to_route('admin.configuracion.impuestos.index');
    }

    public function update(GuardarImpuestoRequest $request, Impuesto $impuesto): RedirectResponse
    {
        $impuesto->update($request->datos());

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Impuesto actualizado.']);

        return to_route('admin.configuracion.impuestos.index');
    }

    public function destroy(Impuesto $impuesto): RedirectResponse
    {
        if ($impuesto->productos()->exists() || $impuesto->lineasOrdenCompra()->exists()) {
            throw ValidationException::withMessages([
                'registro' => "El impuesto «{$impuesto->nombre}» está en uso en productos u órdenes de compra y no puede eliminarse. Desactívalo en su lugar.",
            ]);
        }

        $impuesto->delete();

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Impuesto eliminado.']);

        return to_route('admin.configuracion.impuestos.index');
    }

    /**
     * «0.160000» → «16»; «0.085000» → «8.5». Sin floats.
     */
    private static function tasaAPorcentaje(string $tasa): string
    {
        $porcentaje = Decimal::multiplicar($tasa, '100', 4);

        return str_contains($porcentaje, '.') ? rtrim(rtrim($porcentaje, '0'), '.') : $porcentaje;
    }
}
