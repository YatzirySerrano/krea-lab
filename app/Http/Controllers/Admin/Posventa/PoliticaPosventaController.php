<?php

namespace App\Http\Controllers\Admin\Posventa;

use App\Actions\Posventa\GestionarPoliticasPosventa;
use App\Enums\EstadoProducto;
use App\Enums\ReglaPersonalizados;
use App\Http\Controllers\Controller;
use App\Http\Requests\Posventa\GuardarPoliticaPosventaRequest;
use App\Models\PoliticaGarantiaProducto;
use App\Models\PoliticaPosventa;
use App\Models\Producto;
use App\Models\User;
use App\Support\Formato;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Configuración de posventa: ventana de devolución, regla de personalizados, vigencias de garantía (general y por
 * producto) y vigencia predeterminada de cotizaciones. Nada tiene valor predeterminado: vacío = pendiente.
 */
class PoliticaPosventaController extends Controller
{
    public function edit(Request $request): Response
    {
        Gate::authorize('posventa.politicas.configurar');
        $politica = PoliticaPosventa::vigente();

        return Inertia::render('admin/posventa/Politicas', [
            'politica' => [
                'dias_ventana_devolucion' => $politica->dias_ventana_devolucion,
                'regla_personalizados' => $politica->regla_personalizados?->value,
                'dias_garantia' => $politica->dias_garantia,
                'dias_vigencia_cotizacion' => $politica->dias_vigencia_cotizacion,
                'politica_devoluciones' => $politica->politica_devoluciones,
                'politica_garantias' => $politica->politica_garantias,
                'condiciones_cotizacion' => $politica->condiciones_cotizacion,
                'actualizada' => Formato::fechaHora($politica->updated_at),
            ],
            'reglas' => ReglaPersonalizados::opciones(),
            'productos' => PoliticaGarantiaProducto::query()->with('producto:id,nombre')->orderBy('id')->get()->map(fn (PoliticaGarantiaProducto $p): array => [
                'id' => $p->id,
                'producto' => $p->producto->nombre ?? "Producto #{$p->producto_id}",
                'dias_vigencia' => $p->dias_vigencia,
                'cobertura' => $p->cobertura,
            ])->values(),
        ]);
    }

    public function update(GuardarPoliticaPosventaRequest $request, GestionarPoliticasPosventa $politicas): RedirectResponse
    {
        /** @var User $usuario */
        $usuario = $request->user();
        $politicas->guardar($request->datos(), $usuario);
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Política de posventa guardada.']);

        return to_route('admin.posventa.politicas.edit');
    }

    public function guardarProducto(Request $request, GestionarPoliticasPosventa $politicas): RedirectResponse
    {
        Gate::authorize('posventa.politicas.configurar');
        $datos = $request->validate([
            'producto_id' => ['required', 'integer', Rule::exists('productos', 'id')],
            'dias_vigencia' => ['required', 'integer', 'min:1', 'max:3650'],
            'cobertura' => ['nullable', 'string', 'max:500'],
        ]);
        /** @var User $usuario */
        $usuario = $request->user();
        $politicas->guardarProducto(Producto::query()->findOrFail((int) $datos['producto_id']), (int) $datos['dias_vigencia'], $datos['cobertura'] ?? null, $usuario);
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Vigencia del producto guardada.']);

        return to_route('admin.posventa.politicas.edit');
    }

    public function retirarProducto(PoliticaGarantiaProducto $politica, GestionarPoliticasPosventa $politicas): RedirectResponse
    {
        Gate::authorize('posventa.politicas.configurar');
        $politicas->retirarProducto($politica);
        Inertia::flash('toast', ['type' => 'success', 'message' => 'El producto vuelve a la política general.']);

        return to_route('admin.posventa.politicas.edit');
    }

    public function buscarProductos(Request $request): JsonResponse
    {
        Gate::authorize('posventa.politicas.configurar');
        $buscar = trim((string) ($request->validate(['buscar' => ['nullable', 'string', 'max:100']])['buscar'] ?? ''));

        $productos = Producto::query()
            ->where('estado', '!=', EstadoProducto::Archivado)
            ->when($buscar !== '', fn (Builder $q) => $q->where('nombre', 'like', "%{$buscar}%"))
            ->orderBy('nombre')
            ->limit(20)
            ->get(['id', 'nombre', 'tipo'])
            ->map(fn (Producto $p): array => ['id' => $p->id, 'nombre' => $p->nombre, 'detalle' => $p->tipo->etiqueta()]);

        return response()->json(['resultados' => $productos]);
    }
}
