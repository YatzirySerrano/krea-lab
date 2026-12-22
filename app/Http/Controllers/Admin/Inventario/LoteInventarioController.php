<?php

namespace App\Http\Controllers\Admin\Inventario;

use App\Actions\Inventario\GestionarLotes;
use App\Http\Controllers\Controller;
use App\Models\ArticuloInventario;
use App\Models\LoteInventario;
use App\Support\Decimal;
use App\Support\Formato;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Lotes de artículos con control de lotes: consulta con existencia y caducidad, registro anticipado y edición de
 * fechas y notas. Los lotes también se registran al capturar entradas (ajustes, recepciones, conteos).
 */
class LoteInventarioController extends Controller
{
    public function __construct(private readonly GestionarLotes $lotes) {}

    public function index(Request $request): Response
    {
        Gate::authorize('inventario.existencias.consultar');

        $filtros = $request->validate([
            'buscar' => ['nullable', 'string', 'max:100'],
            'caducidad' => ['nullable', Rule::in(['vencidos', 'proximos'])],
            'con_existencia' => ['nullable', 'in:1'],
        ]);

        $hoy = CarbonImmutable::now(Formato::zonaHoraria())->toDateString();
        $limiteProximos = CarbonImmutable::now(Formato::zonaHoraria())->addDays(30)->toDateString();

        $lotes = LoteInventario::query()
            ->with(['articulo.material:id,articulo_inventario_id,nombre,sku', 'articulo.variante:id,articulo_inventario_id,producto_id,nombre,sku', 'articulo.variante.producto:id,nombre', 'articulo.unidadMedida:id,clave'])
            ->withSum('existencias as existencia', 'cantidad')
            ->when($filtros['buscar'] ?? null, fn (Builder $q, string $buscar) => $q->where(fn (Builder $q) => $q
                ->where('codigo', 'like', '%'.mb_strtoupper($buscar).'%')
                ->orWhereHas('articulo', fn (Builder $a) => $a->buscar($buscar))))
            ->when(($filtros['caducidad'] ?? null) === 'vencidos', fn (Builder $q) => $q->whereDate('fecha_caducidad', '<', $hoy))
            ->when(($filtros['caducidad'] ?? null) === 'proximos', fn (Builder $q) => $q->whereDate('fecha_caducidad', '>=', $hoy)->whereDate('fecha_caducidad', '<=', $limiteProximos))
            ->when($filtros['con_existencia'] ?? null, fn (Builder $q) => $q->whereHas('existencias', fn (Builder $e) => $e->where('cantidad', '!=', 0)))
            ->orderByRaw('fecha_caducidad is null')
            ->orderBy('fecha_caducidad')
            ->orderByDesc('id')
            ->paginate(50)
            ->withQueryString()
            ->through(fn (LoteInventario $lote): array => [
                'id' => $lote->id,
                'codigo' => $lote->codigo,
                'articulo_id' => $lote->articulo_inventario_id,
                'material_id' => $lote->articulo?->material?->id,
                'articulo' => $lote->articulo?->nombreVisible() ?? '—',
                'sku' => $lote->articulo?->skuVisible(),
                'unidad' => $lote->articulo?->unidadMedida->clave,
                'fecha_fabricacion' => $lote->fecha_fabricacion?->toDateString(),
                'fecha_caducidad' => $lote->fecha_caducidad?->toDateString(),
                'vencido' => $lote->fecha_caducidad !== null && $lote->fecha_caducidad->toDateString() < $hoy,
                'notas' => $lote->notas,
                'existencia' => Decimal::normalizar((string) ($lote->getAttribute('existencia') ?? '0')),
            ]);

        return Inertia::render('admin/inventario/lotes/Index', [
            'lotes' => $lotes,
            'filtros' => [
                'buscar' => $filtros['buscar'] ?? '',
                'caducidad' => $filtros['caducidad'] ?? '',
                'con_existencia' => $filtros['con_existencia'] ?? '',
            ],
            'puedeGestionar' => $request->user()?->can('inventario.lotes.gestionar') ?? false,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        Gate::authorize('inventario.lotes.gestionar');

        $datos = $request->validate([
            'articulo_inventario_id' => ['required', 'integer', Rule::exists('articulos_inventario', 'id')->where('controla_lotes', true)],
            'codigo' => ['required', 'string', 'max:60', 'regex:/^[A-Za-z0-9._\/-]+$/'],
            ...$this->reglasFechas(),
        ], ['articulo_inventario_id.exists' => 'El artículo no existe o no controla lotes.']);

        $articulo = ArticuloInventario::query()->findOrFail((int) $datos['articulo_inventario_id']);
        $codigo = $this->lotes->normalizarCodigo((string) $datos['codigo']);

        if ($articulo->lotes()->where('codigo', $codigo)->exists()) {
            return back()->withErrors(['codigo' => "El lote {$codigo} ya existe para este artículo."]);
        }

        $lote = $this->lotes->obtenerOCrear($articulo, [
            'codigo' => $codigo,
            'fecha_fabricacion' => $datos['fecha_fabricacion'] ?? null,
            'fecha_caducidad' => $datos['fecha_caducidad'] ?? null,
            'notas' => $datos['notas'] ?? null,
        ]);

        Inertia::flash('toast', ['type' => 'success', 'message' => "Lote {$lote->codigo} registrado."]);

        return back();
    }

    public function update(Request $request, LoteInventario $lote): RedirectResponse
    {
        Gate::authorize('inventario.lotes.gestionar');

        /** @var array{fecha_fabricacion?: string|null, fecha_caducidad?: string|null, notas?: string|null} $datos */
        $datos = $request->validate($this->reglasFechas());

        $this->lotes->actualizar($lote, $datos);

        Inertia::flash('toast', ['type' => 'success', 'message' => "Lote {$lote->codigo} actualizado."]);

        return back();
    }

    /**
     * @return array<string, list<string>>
     */
    private function reglasFechas(): array
    {
        return [
            'fecha_fabricacion' => ['nullable', 'date_format:Y-m-d'],
            'fecha_caducidad' => ['nullable', 'date_format:Y-m-d'],
            'notas' => ['nullable', 'string', 'max:500'],
        ];
    }
}
