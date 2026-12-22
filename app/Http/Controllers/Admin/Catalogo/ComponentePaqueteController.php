<?php

namespace App\Http\Controllers\Admin\Catalogo;

use App\Actions\Catalogo\GestionarComponentesPaquete;
use App\Enums\EstadoProducto;
use App\Enums\TipoProducto;
use App\Http\Controllers\Controller;
use App\Models\Producto;
use App\Models\VarianteProducto;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;

/**
 * Componentes de productos tipo paquete y búsqueda de variantes elegibles como componente.
 */
class ComponentePaqueteController extends Controller
{
    public function __construct(private readonly GestionarComponentesPaquete $paquetes) {}

    public function update(Request $request, Producto $producto): RedirectResponse
    {
        Gate::authorize('catalogo.productos.editar');

        $datos = $request->validate([
            'componentes' => ['present', 'array', 'max:50'],
            'componentes.*.variante_producto_id' => ['required', 'integer', 'distinct'],
            'componentes.*.cantidad' => ['required', 'numeric', 'decimal:0,4', 'gt:0', 'max:9999999999'],
        ], [
            'componentes.*.variante_producto_id.distinct' => 'La variante está repetida en el paquete.',
        ], ['componentes.*.cantidad' => 'cantidad']);

        /** @var list<array{variante_producto_id: int|string, cantidad: string|int|float}> $componentes */
        $componentes = $datos['componentes'];

        $this->paquetes->sincronizar($producto, array_map(fn (array $c): array => [
            'variante_producto_id' => (int) $c['variante_producto_id'],
            'cantidad' => (string) $c['cantidad'],
        ], $componentes));

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Componentes del paquete actualizados.']);

        return back();
    }

    /**
     * Variantes activas de productos no archivados que no son paquetes (JSON).
     */
    public function buscarVariantes(Request $request): JsonResponse
    {
        Gate::authorize('catalogo.productos.editar');

        $datos = $request->validate([
            'buscar' => ['nullable', 'string', 'max:100'],
            'excluir_producto' => ['nullable', 'integer'],
        ]);
        $texto = trim((string) ($datos['buscar'] ?? ''));

        $variantes = VarianteProducto::query()
            ->with('producto:id,nombre')
            ->where('activo', true)
            ->whereHas('producto', fn (Builder $q) => $q
                ->where('tipo', '!=', TipoProducto::Paquete->value)
                ->where('estado', '!=', EstadoProducto::Archivado->value))
            ->when($datos['excluir_producto'] ?? null, fn (Builder $q, int|string $id) => $q->where('producto_id', '!=', $id))
            ->when($texto !== '', fn (Builder $q) => $q->where(fn (Builder $q) => $q
                ->where('sku', 'like', "%{$texto}%")
                ->orWhere('nombre', 'like', "%{$texto}%")
                ->orWhereHas('producto', fn (Builder $p) => $p->where('nombre', 'like', "%{$texto}%"))))
            ->orderBy('producto_id')
            ->orderBy('orden')
            ->limit(20)
            ->get();

        return response()->json([
            'variantes' => $variantes->map(fn (VarianteProducto $v): array => [
                'id' => $v->id,
                'sku' => $v->sku,
                'nombre' => ($v->producto->nombre ?? 'Producto').($v->nombre !== null && $v->nombre !== '' ? " — {$v->nombre}" : ''),
                'controla_inventario' => $v->articulo_inventario_id !== null,
            ])->values(),
        ]);
    }
}
