<?php

namespace App\Http\Controllers\Admin\Compras;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Compras\GuardarProveedorRequest;
use App\Models\ArticuloInventario;
use App\Models\ContactoProveedor;
use App\Models\LineaRecepcionCompra;
use App\Models\OrdenCompra;
use App\Models\Proveedor;
use App\Support\Permisos\VisibilidadPreciosCompra;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Proveedores con contactos, artículos que surten e historial de costos reales de compra.
 */
class ProveedorController extends Controller
{
    public function index(Request $request): Response
    {
        Gate::authorize('compras.proveedores.consultar');

        $filtros = $request->validate([
            'buscar' => ['nullable', 'string', 'max:100'],
            'estado' => ['nullable', 'in:activos,inactivos'],
        ]);

        $proveedores = Proveedor::query()
            ->withCount(['articulos', 'ordenesCompra'])
            ->with(['contactos' => fn ($q) => $q->where('es_principal', true)])
            ->when($filtros['buscar'] ?? null, fn (Builder $q, string $buscar) => $q->where(
                fn (Builder $q) => $q->where('nombre_comercial', 'like', "%{$buscar}%")
                    ->orWhere('razon_social', 'like', "%{$buscar}%")
                    ->orWhere('rfc', 'like', '%'.mb_strtoupper($buscar).'%'),
            ))
            ->when($filtros['estado'] ?? null, fn (Builder $q, string $estado) => $q->where('activo', $estado === 'activos'))
            ->orderBy('nombre_comercial')
            ->paginate(25)
            ->withQueryString()
            ->through(fn (Proveedor $proveedor): array => [
                'id' => $proveedor->id,
                'nombre_comercial' => $proveedor->nombre_comercial,
                'razon_social' => $proveedor->razon_social,
                'rfc' => $proveedor->rfc,
                'correo' => $proveedor->correo,
                'telefono' => $proveedor->telefono,
                'contacto_principal' => $proveedor->contactos->first()?->nombre,
                'articulos' => (int) $proveedor->getAttribute('articulos_count'),
                'ordenes' => (int) $proveedor->getAttribute('ordenes_compra_count'),
                'activo' => $proveedor->activo,
            ]);

        return Inertia::render('admin/compras/proveedores/Index', [
            'proveedores' => $proveedores,
            'filtros' => [
                'buscar' => $filtros['buscar'] ?? '',
                'estado' => $filtros['estado'] ?? '',
            ],
            'puedeGestionar' => $request->user()?->can('compras.proveedores.gestionar') ?? false,
        ]);
    }

    public function create(): Response
    {
        Gate::authorize('compras.proveedores.gestionar');

        return Inertia::render('admin/compras/proveedores/Formulario', ['proveedor' => null]);
    }

    public function store(GuardarProveedorRequest $request): RedirectResponse
    {
        $proveedor = Proveedor::query()->create($request->validated());

        Inertia::flash('toast', ['type' => 'success', 'message' => "Proveedor «{$proveedor->nombre_comercial}» creado."]);

        return to_route('admin.compras.proveedores.show', $proveedor);
    }

    public function show(Request $request, Proveedor $proveedor): Response
    {
        Gate::authorize('compras.proveedores.consultar');

        $usuario = $request->user();
        $verPrecios = VisibilidadPreciosCompra::preciosOrden($usuario);
        $verHistorial = VisibilidadPreciosCompra::historialCostos($usuario);
        $articuloHistorial = $request->validate(['articulo' => ['nullable', 'integer']])['articulo'] ?? null;

        $articulos = $proveedor->articulos()
            ->with(['material:id,articulo_inventario_id,nombre,sku', 'variante:id,articulo_inventario_id,producto_id,nombre,sku', 'variante.producto:id,nombre', 'unidadMedida:id,clave'])
            ->get()
            ->map(fn (ArticuloInventario $articulo): array => [
                'id' => $articulo->id,
                'material_id' => $articulo->material?->id,
                'nombre' => $articulo->nombreVisible(),
                'sku' => $articulo->skuVisible(),
                'unidad' => $articulo->unidadMedida->clave,
                'sku_proveedor' => $articulo->getRelationValue('pivot')?->getAttribute('sku_proveedor'),
                'costo_referencia' => $verPrecios ? $articulo->getRelationValue('pivot')?->getAttribute('costo_referencia') : null,
                'dias_entrega' => $articulo->getRelationValue('pivot')?->getAttribute('dias_entrega'),
                'es_preferido' => (bool) $articulo->getRelationValue('pivot')?->getAttribute('es_preferido'),
            ])
            ->sortBy('nombre')
            ->values();

        $historial = ! $verHistorial ? null : LineaRecepcionCompra::query()
            ->historialCostos($proveedor->id, is_numeric($articuloHistorial) ? (int) $articuloHistorial : null)
            ->paginate(25, pageName: 'pagina_historial')
            ->withQueryString()
            ->through(fn (LineaRecepcionCompra $linea): array => [
                'id' => $linea->id,
                'fecha' => $this->fecha($linea->getAttribute('fecha')),
                'orden_id' => (int) $linea->getAttribute('orden_id'),
                'orden_folio' => (string) $linea->getAttribute('orden_folio'),
                'recepcion_id' => (int) $linea->getAttribute('recepcion_id'),
                'recepcion_folio' => (string) $linea->getAttribute('recepcion_folio'),
                'articulo_id' => (int) $linea->getAttribute('articulo_inventario_id'),
                'descripcion' => (string) $linea->getAttribute('descripcion'),
                'cantidad' => $linea->cantidad,
                'costo_unitario' => $linea->costo_unitario,
            ]);

        $verOrdenes = $usuario?->can('compras.ordenes.consultar') ?? false;

        return Inertia::render('admin/compras/proveedores/Detalle', [
            'proveedor' => $this->datosProveedor($proveedor),
            'contactos' => $proveedor->contactos()->orderByDesc('es_principal')->orderBy('nombre')->get()
                ->map(fn (ContactoProveedor $c): array => [
                    'id' => $c->id,
                    'nombre' => $c->nombre,
                    'puesto' => $c->puesto,
                    'correo' => $c->correo,
                    'telefono' => $c->telefono,
                    'es_principal' => $c->es_principal,
                ]),
            'articulos' => $articulos,
            'historial' => $historial,
            'filtroArticulo' => (string) ($articuloHistorial ?? ''),
            'ordenes' => $verOrdenes ? $proveedor->ordenesCompra()->latest('fecha_emision')->latest('id')->limit(10)->get()
                ->map(fn (OrdenCompra $o): array => [
                    'id' => $o->id,
                    'folio' => $o->folio,
                    'estado' => $o->estado->value,
                    'estado_etiqueta' => $o->estado->etiqueta(),
                    'fecha_emision' => $o->fecha_emision->format('d/m/Y'),
                    'total_centavos' => $verPrecios ? $o->total_centavos : null,
                ]) : null,
            'verPrecios' => $verPrecios,
            'permisos' => [
                'gestionar' => $usuario?->can('compras.proveedores.gestionar') ?? false,
                'crearOrden' => $usuario?->can('compras.ordenes.gestionar') ?? false,
            ],
        ]);
    }

    public function edit(Proveedor $proveedor): Response
    {
        Gate::authorize('compras.proveedores.gestionar');

        return Inertia::render('admin/compras/proveedores/Formulario', [
            'proveedor' => $this->datosProveedor($proveedor),
        ]);
    }

    public function update(GuardarProveedorRequest $request, Proveedor $proveedor): RedirectResponse
    {
        $proveedor->update($request->validated());

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Proveedor actualizado.']);

        return to_route('admin.compras.proveedores.show', $proveedor);
    }

    /**
     * Elimina (borrado lógico) un proveedor sin órdenes de compra; si ya tiene órdenes, lo desactiva.
     */
    public function destroy(Proveedor $proveedor): RedirectResponse
    {
        Gate::authorize('compras.proveedores.gestionar');

        $conOrdenes = DB::transaction(function () use ($proveedor): bool {
            if ($proveedor->ordenesCompra()->exists()) {
                $proveedor->update(['activo' => false]);

                return true;
            }

            $proveedor->delete();

            return false;
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => $conOrdenes
            ? 'El proveedor tiene órdenes de compra: se desactivó en lugar de eliminarse.'
            : 'Proveedor eliminado.']);

        return $conOrdenes ? to_route('admin.compras.proveedores.show', $proveedor) : to_route('admin.compras.proveedores.index');
    }

    /**
     * @return array<string, mixed>
     */
    private function datosProveedor(Proveedor $proveedor): array
    {
        return [
            'id' => $proveedor->id,
            'nombre_comercial' => $proveedor->nombre_comercial,
            'razon_social' => $proveedor->razon_social,
            'rfc' => $proveedor->rfc,
            'correo' => $proveedor->correo,
            'telefono' => $proveedor->telefono,
            'sitio_web' => $proveedor->sitio_web,
            'direccion' => $proveedor->direccion,
            'condiciones_comerciales' => $proveedor->condiciones_comerciales,
            'dias_credito' => $proveedor->dias_credito,
            'notas' => $proveedor->notas,
            'activo' => $proveedor->activo,
        ];
    }

    private function fecha(mixed $valor): ?string
    {
        return is_string($valor) && $valor !== '' ? Carbon::parse($valor)->format('d/m/Y') : null;
    }
}
