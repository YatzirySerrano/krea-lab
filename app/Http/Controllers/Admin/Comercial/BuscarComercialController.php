<?php

namespace App\Http\Controllers\Admin\Comercial;

use App\Enums\EstadoProducto;
use App\Http\Controllers\Controller;
use App\Models\Cliente;
use App\Models\VarianteProducto;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * Búsquedas JSON para el formulario de pedidos (clientes y variantes vendibles). Nunca expone costos.
 */
class BuscarComercialController extends Controller
{
    public function clientes(Request $request): JsonResponse
    {
        abort_unless(Gate::any(['comercial.pedidos.crear', 'comercial.pedidos.editar', 'comercial.clientes.consultar']), 403);
        $buscar = trim((string) ($request->validate(['buscar' => ['nullable', 'string', 'max:100']])['buscar'] ?? ''));

        $clientes = Cliente::query()
            ->where('activo', true)
            ->when($buscar !== '', fn (Builder $q) => $q->where(fn (Builder $q) => $q
                ->where('nombre', 'like', "%{$buscar}%")
                ->orWhere('correo', 'like', "%{$buscar}%")
                ->orWhere('telefono', 'like', "%{$buscar}%")))
            ->orderBy('nombre')
            ->limit(20)
            ->get()
            ->map(fn (Cliente $c): array => ['id' => $c->id, 'nombre' => $c->nombre, 'detalle' => $c->correo ?? $c->telefono]);

        return response()->json(['resultados' => $clientes]);
    }

    public function variantes(Request $request): JsonResponse
    {
        abort_unless(Gate::any(['comercial.pedidos.crear', 'comercial.pedidos.editar']), 403);
        $buscar = trim((string) ($request->validate(['buscar' => ['nullable', 'string', 'max:100']])['buscar'] ?? ''));

        $variantes = VarianteProducto::query()
            ->with('producto:id,nombre,precio_incluye_impuestos')
            ->where('activo', true)
            ->whereHas('producto', fn (Builder $q) => $q->where('estado', '!=', EstadoProducto::Archivado))
            ->when($buscar !== '', fn (Builder $q) => $q->where(fn (Builder $q) => $q
                ->where('sku', 'like', "%{$buscar}%")
                ->orWhere('nombre', 'like', "%{$buscar}%")
                ->orWhereHas('producto', fn (Builder $q) => $q->where('nombre', 'like', "%{$buscar}%"))))
            ->orderBy('sku')
            ->limit(20)
            ->get()
            ->map(fn (VarianteProducto $v): array => [
                'id' => $v->id,
                'nombre' => trim(($v->producto->nombre ?? '').($v->nombre ? " · {$v->nombre}" : '')),
                'detalle' => $v->sku,
                'precio_centavos' => $v->precio_centavos,
                'precio_incluye_impuestos' => (bool) ($v->producto->precio_incluye_impuestos ?? false),
            ]);

        return response()->json(['resultados' => $variantes]);
    }
}
