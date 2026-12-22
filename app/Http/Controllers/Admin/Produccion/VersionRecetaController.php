<?php

namespace App\Http\Controllers\Admin\Produccion;

use App\Actions\Produccion\GestionarVersionesReceta;
use App\Enums\EstadoMaquina;
use App\Enums\TipoComponenteReceta;
use App\Http\Controllers\Controller;
use App\Models\ArticuloInventario;
use App\Models\ComponenteReceta;
use App\Models\Maquina;
use App\Models\OperacionReceta;
use App\Models\Receta;
use App\Models\TipoMaquina;
use App\Models\UnidadMedida;
use App\Models\User;
use App\Models\VersionReceta;
use App\Support\Formato;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Versiones de receta: crear (vacía o copia), editor de componentes y operaciones, activar, retirar y eliminar borradores.
 */
class VersionRecetaController extends Controller
{
    public function store(Request $request, Receta $receta, GestionarVersionesReceta $accion): RedirectResponse
    {
        Gate::authorize('produccion.recetas.editar');

        $datos = $request->validate([
            'base_version_id' => ['nullable', 'integer', Rule::exists('versiones_receta', 'id')->where('receta_id', $receta->id)],
        ]);

        /** @var User $usuario */
        $usuario = $request->user();
        $base = isset($datos['base_version_id']) ? VersionReceta::query()->whereKey($datos['base_version_id'])->firstOrFail() : null;
        $version = $accion->crearVersion($receta, $base, $usuario);

        Inertia::flash('toast', ['type' => 'success', 'message' => "Versión {$version->numero} creada en borrador."]);

        return to_route('admin.produccion.versiones.show', $version);
    }

    public function show(Request $request, VersionReceta $version): Response
    {
        Gate::authorize('produccion.recetas.consultar');

        /** @var User $usuario */
        $usuario = $request->user();
        $version->load([
            'receta.producto:id,nombre',
            'receta.variante:id,nombre,sku',
            'componentes.articulo.material',
            'componentes.articulo.variante.producto',
            'componentes.articulo.unidadMedida',
            'componentes.unidad',
            'operaciones.tipoMaquina',
            'operaciones.maquina',
        ]);
        $editable = $version->esEditable() && $usuario->can('produccion.recetas.editar');

        return Inertia::render('admin/produccion/versiones/Editor', [
            'version' => [
                'id' => $version->id,
                'numero' => $version->numero,
                'estado' => $version->estado->value,
                'estado_etiqueta' => $version->estado->etiqueta(),
                'vigente_desde' => Formato::fechaHora($version->vigente_desde),
                'retirada_en' => Formato::fechaHora($version->retirada_en),
                'usada' => $version->primer_uso_en !== null,
                'editable' => $version->esEditable(),
                'notas' => $version->notas,
                'receta' => [
                    'id' => $version->receta->id,
                    'nombre' => $version->receta->nombre,
                    'producto' => $version->receta->producto->nombre,
                    'variante' => $version->receta->variante !== null ? ($version->receta->variante->nombre ?? $version->receta->variante->sku) : null,
                ],
            ],
            'componentes' => $version->componentes->map(fn (ComponenteReceta $c): array => [
                'id' => $c->id,
                'tipo' => $c->tipo->value,
                'tipo_etiqueta' => $c->tipo->etiqueta(),
                'articulo_inventario_id' => $c->articulo_inventario_id,
                'articulo' => $c->articulo->nombreVisible(),
                'sku' => $c->articulo->skuVisible(),
                'cantidad' => $c->cantidad,
                'unidad_medida_id' => $c->unidad_medida_id,
                'unidad' => $c->unidad->clave,
                'merma_porcentaje' => $c->merma_porcentaje,
                'notas' => $c->notas,
            ])->values(),
            'operaciones' => $version->operaciones->map(fn (OperacionReceta $o): array => [
                'id' => $o->id,
                'secuencia' => $o->secuencia,
                'nombre' => $o->nombre,
                'tipo_maquina_id' => $o->tipo_maquina_id,
                'tipo_maquina' => $o->tipoMaquina?->nombre,
                'maquina_id' => $o->maquina_id,
                'maquina' => $o->maquina !== null ? "{$o->maquina->codigo} · {$o->maquina->nombre}" : null,
                'minutos_maquina' => $o->minutos_maquina,
                'unidades_por_lote' => $o->unidades_por_lote,
                'minutos_preparacion' => $o->minutos_preparacion,
                'minutos_mano_obra' => $o->minutos_mano_obra,
                'notas' => $o->notas,
            ])->values(),
            'opciones' => $editable ? $this->opciones() : null,
            'permisos' => [
                'editar' => $editable,
                'crearVersion' => $usuario->can('produccion.recetas.editar'),
                'activar' => $usuario->can('produccion.recetas.activar'),
                'verCosteo' => $usuario->can('produccion.costos.consultar'),
            ],
        ]);
    }

    public function update(Request $request, VersionReceta $version, GestionarVersionesReceta $accion): RedirectResponse
    {
        Gate::authorize('produccion.recetas.editar');
        $accion->asegurarEditable($version);

        $datos = $request->validate(['notas' => ['nullable', 'string', 'max:2000']]);
        $version->update(['notas' => $datos['notas'] ?? null]);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Notas guardadas.']);

        return back();
    }

    public function activar(Request $request, VersionReceta $version, GestionarVersionesReceta $accion): RedirectResponse
    {
        Gate::authorize('produccion.recetas.activar');

        /** @var User $usuario */
        $usuario = $request->user();
        $accion->activar($version, $usuario);

        Inertia::flash('toast', ['type' => 'success', 'message' => "Versión {$version->numero} activada; la anterior quedó retirada."]);

        return to_route('admin.produccion.recetas.show', $version->receta_id);
    }

    public function retirar(Request $request, VersionReceta $version, GestionarVersionesReceta $accion): RedirectResponse
    {
        Gate::authorize('produccion.recetas.activar');

        /** @var User $usuario */
        $usuario = $request->user();
        $accion->retirar($version, $usuario);

        Inertia::flash('toast', ['type' => 'success', 'message' => "Versión {$version->numero} retirada. La receta queda sin versión activa."]);

        return to_route('admin.produccion.recetas.show', $version->receta_id);
    }

    public function destroy(VersionReceta $version, GestionarVersionesReceta $accion): RedirectResponse
    {
        Gate::authorize('produccion.recetas.editar');

        $receta = $version->receta_id;
        $accion->eliminarBorrador($version);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Borrador eliminado.']);

        return to_route('admin.produccion.recetas.show', $receta);
    }

    /**
     * @return array<string, mixed>
     */
    private function opciones(): array
    {
        return [
            'tiposComponente' => TipoComponenteReceta::opciones(),
            'articulos' => ArticuloInventario::query()
                ->where('activo', true)
                ->vigentes()
                ->with(['material', 'variante.producto', 'unidadMedida'])
                ->limit(1000)
                ->get()
                ->map(fn (ArticuloInventario $a): array => [
                    'id' => $a->id,
                    'nombre' => $a->nombreVisible(),
                    'sku' => $a->skuVisible(),
                    'unidad_medida_id' => $a->unidad_medida_id,
                    'unidad' => $a->unidadMedida->clave,
                    'magnitud' => $a->unidadMedida->magnitud->value,
                ])
                ->sortBy('nombre')
                ->values(),
            'unidades' => UnidadMedida::query()->where('activo', true)->orderBy('magnitud')->orderBy('nombre')->get()
                ->map(fn (UnidadMedida $u): array => ['id' => $u->id, 'clave' => $u->clave, 'nombre' => $u->nombre, 'magnitud' => $u->magnitud->value])
                ->values(),
            'tiposMaquina' => TipoMaquina::query()->where('activo', true)->orderBy('nombre')->get(['id', 'nombre'])
                ->map(fn (TipoMaquina $t): array => ['valor' => (string) $t->id, 'etiqueta' => $t->nombre])->values(),
            'maquinas' => Maquina::query()->where('estado', '!=', EstadoMaquina::Baja->value)->orderBy('codigo')->get(['id', 'codigo', 'nombre', 'tipo_maquina_id'])
                ->map(fn (Maquina $m): array => ['id' => $m->id, 'etiqueta' => "{$m->codigo} · {$m->nombre}", 'tipo_maquina_id' => $m->tipo_maquina_id])->values(),
        ];
    }
}
