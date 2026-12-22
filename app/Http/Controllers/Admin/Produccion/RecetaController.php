<?php

namespace App\Http\Controllers\Admin\Produccion;

use App\Actions\Produccion\GestionarVersionesReceta;
use App\Enums\EstadoProducto;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Produccion\GuardarRecetaRequest;
use App\Models\Producto;
use App\Models\Receta;
use App\Models\User;
use App\Models\VarianteProducto;
use App\Models\VersionReceta;
use App\Support\Formato;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Recetas por producto o variante y su historial de versiones. Nunca expone costos (ver CosteoController).
 */
class RecetaController extends Controller
{
    public function index(Request $request): Response
    {
        Gate::authorize('produccion.recetas.consultar');

        $filtros = $request->validate([
            'buscar' => ['nullable', 'string', 'max:100'],
            'estado' => ['nullable', 'in:activas,inactivas,sin_version_activa'],
        ]);

        $recetas = Receta::query()
            ->with(['producto:id,nombre', 'variante:id,nombre,sku', 'versionActiva:id,receta_id,numero,vigente_desde'])
            ->withCount('versiones')
            ->when($filtros['buscar'] ?? null, fn (Builder $q, string $buscar) => $q->where(fn (Builder $q) => $q
                ->where('nombre', 'like', "%{$buscar}%")
                ->orWhereHas('producto', fn (Builder $p) => $p->withTrashed()->where('nombre', 'like', "%{$buscar}%"))))
            ->when(($filtros['estado'] ?? null) === 'activas', fn (Builder $q) => $q->where('activo', true))
            ->when(($filtros['estado'] ?? null) === 'inactivas', fn (Builder $q) => $q->where('activo', false))
            ->when(($filtros['estado'] ?? null) === 'sin_version_activa', fn (Builder $q) => $q->whereDoesntHave('versionActiva'))
            ->orderBy('nombre')
            ->paginate(25)
            ->withQueryString()
            ->through(fn (Receta $receta): array => [
                'id' => $receta->id,
                'nombre' => $receta->nombre,
                'producto' => $receta->producto->nombre,
                'variante' => $receta->variante !== null ? ($receta->variante->nombre ?? $receta->variante->sku) : null,
                'version_activa' => $receta->versionActiva?->numero,
                'vigente_desde' => Formato::fechaHora($receta->versionActiva?->vigente_desde),
                'versiones' => (int) $receta->getAttribute('versiones_count'),
                'activo' => $receta->activo,
            ]);

        /** @var User $usuario */
        $usuario = $request->user();

        return Inertia::render('admin/produccion/recetas/Index', [
            'recetas' => $recetas,
            'filtros' => ['buscar' => $filtros['buscar'] ?? '', 'estado' => $filtros['estado'] ?? ''],
            'permisos' => [
                'editar' => $usuario->can('produccion.recetas.editar'),
                'verCosteo' => $usuario->can('produccion.costos.consultar'),
            ],
        ]);
    }

    public function create(Request $request): Response
    {
        Gate::authorize('produccion.recetas.editar');

        $productoInicial = $request->integer('producto') ?: null;

        return Inertia::render('admin/produccion/recetas/Crear', [
            'productos' => Producto::query()
                ->where('estado', '!=', EstadoProducto::Archivado->value)
                ->with(['variantes' => fn ($q) => $q->orderBy('orden')->orderBy('id')])
                ->orderBy('nombre')
                ->limit(500)
                ->get()
                ->map(fn (Producto $producto): array => [
                    'id' => $producto->id,
                    'nombre' => $producto->nombre,
                    'variantes' => $producto->variantes->map(fn (VarianteProducto $v): array => [
                        'id' => $v->id,
                        'nombre' => $v->nombre ?? 'Predeterminada',
                        'sku' => $v->sku,
                    ])->values(),
                ]),
            'productoInicial' => $productoInicial,
        ]);
    }

    public function store(GuardarRecetaRequest $request, GestionarVersionesReceta $versiones): RedirectResponse
    {
        /** @var User $usuario */
        $usuario = $request->user();

        $version = DB::transaction(function () use ($request, $usuario, $versiones): VersionReceta {
            $receta = Receta::query()->create([...$request->validated(), 'creado_por' => $usuario->id]);

            return $versiones->crearVersion($receta, null, $usuario);
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Receta creada. Agrega componentes y operaciones a la versión 1.']);

        return to_route('admin.produccion.versiones.show', $version);
    }

    public function show(Request $request, Receta $receta): Response
    {
        Gate::authorize('produccion.recetas.consultar');

        /** @var User $usuario */
        $usuario = $request->user();
        $receta->load(['producto:id,nombre', 'variante:id,nombre,sku']);

        return Inertia::render('admin/produccion/recetas/Detalle', [
            'receta' => [
                'id' => $receta->id,
                'nombre' => $receta->nombre,
                'producto_id' => $receta->producto_id,
                'producto' => $receta->producto->nombre,
                'variante' => $receta->variante !== null ? ($receta->variante->nombre ?? $receta->variante->sku) : null,
                'activo' => $receta->activo,
            ],
            'versiones' => $receta->versiones()->withCount(['componentes', 'operaciones'])->orderByDesc('numero')->get()
                ->map(fn (VersionReceta $v): array => [
                    'id' => $v->id,
                    'numero' => $v->numero,
                    'estado' => $v->estado->value,
                    'estado_etiqueta' => $v->estado->etiqueta(),
                    'vigente_desde' => Formato::fechaHora($v->vigente_desde),
                    'retirada_en' => Formato::fechaHora($v->retirada_en),
                    'usada' => $v->primer_uso_en !== null,
                    'editable' => $v->esEditable(),
                    'componentes' => (int) $v->getAttribute('componentes_count'),
                    'operaciones' => (int) $v->getAttribute('operaciones_count'),
                    'notas' => $v->notas,
                ]),
            'permisos' => [
                'editar' => $usuario->can('produccion.recetas.editar'),
                'activar' => $usuario->can('produccion.recetas.activar'),
                'verCosteo' => $usuario->can('produccion.costos.consultar'),
            ],
        ]);
    }

    public function update(Request $request, Receta $receta): RedirectResponse
    {
        Gate::authorize('produccion.recetas.editar');

        $datos = $request->validate([
            'nombre' => ['required', 'string', 'max:160'],
            'activo' => ['boolean'],
        ]);

        $receta->update($datos);
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Receta actualizada.']);

        return to_route('admin.produccion.recetas.show', $receta);
    }
}
