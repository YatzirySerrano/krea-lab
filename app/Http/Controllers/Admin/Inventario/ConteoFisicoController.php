<?php

namespace App\Http\Controllers\Admin\Inventario;

use App\Actions\Inventario\ConsultarArticulos;
use App\Actions\Inventario\GestionarConteosFisicos;
use App\Enums\EstadoConteoFisico;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Inventario\Concerns\ValidaCantidadesEImportes;
use App\Models\Almacen;
use App\Models\ArticuloInventario;
use App\Models\ConteoFisico;
use App\Models\LineaConteoFisico;
use App\Models\UbicacionAlmacen;
use App\Models\User;
use App\Support\Decimal;
use App\Support\Formato;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Conteos físicos: alta, inicio (congela existencias teóricas), captura en la hoja de conteo, hoja imprimible,
 * cierre (ajustes por diferencia, permiso sensible) y cancelación.
 */
class ConteoFisicoController extends Controller
{
    use ValidaCantidadesEImportes;

    public function __construct(private readonly GestionarConteosFisicos $conteos) {}

    public function index(Request $request, ConsultarArticulos $consulta): Response
    {
        Gate::authorize('inventario.conteos.consultar');

        $filtros = $request->validate([
            'estado' => ['nullable', Rule::enum(EstadoConteoFisico::class)],
            'almacen' => ['nullable', 'integer'],
        ]);

        $conteos = ConteoFisico::query()
            ->with(['almacen:id,nombre', 'ubicacion:id,codigo,nombre', 'creador:id,name'])
            ->withCount(['lineas', 'lineas as lineas_contadas' => fn (Builder $q) => $q->whereNotNull('cantidad_contada')])
            ->when($filtros['estado'] ?? null, fn (Builder $q, string $estado) => $q->where('estado', $estado))
            ->when($filtros['almacen'] ?? null, fn (Builder $q, int|string $id) => $q->where('almacen_id', $id))
            ->orderByDesc('id')
            ->paginate(25)
            ->withQueryString()
            ->through(fn (ConteoFisico $conteo): array => [
                'id' => $conteo->id,
                'folio' => $conteo->folio,
                'almacen' => $conteo->almacen->nombre ?? '—',
                'ubicacion' => $conteo->ubicacion?->etiqueta(),
                'estado' => $conteo->estado->value,
                'estado_etiqueta' => $conteo->estado->etiqueta(),
                'lineas' => (int) $conteo->getAttribute('lineas_count'),
                'lineas_contadas' => (int) $conteo->getAttribute('lineas_contadas'),
                'creador' => $conteo->creador?->name,
                'creado' => Formato::fechaHora($conteo->created_at),
                'cerrado' => Formato::fechaHora($conteo->cerrado_en),
            ]);

        return Inertia::render('admin/inventario/conteos/Index', [
            'conteos' => $conteos,
            'filtros' => ['estado' => $filtros['estado'] ?? '', 'almacen' => (string) ($filtros['almacen'] ?? '')],
            'estados' => EstadoConteoFisico::opciones(),
            'almacenes' => $consulta->almacenesActivos(),
            'ubicaciones' => $consulta->ubicacionesPorAlmacen(),
            'puedeGestionar' => $request->user()?->can('inventario.conteos.gestionar') ?? false,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        Gate::authorize('inventario.conteos.gestionar');

        $datos = $request->validate([
            'almacen_id' => ['required', 'integer', Rule::exists(Almacen::class, 'id')->where('activo', true)],
            'ubicacion_almacen_id' => ['nullable', 'integer', Rule::exists(UbicacionAlmacen::class, 'id')->where('almacen_id', $request->integer('almacen_id'))->where('activo', true)],
            'notas' => ['nullable', 'string', 'max:2000'],
        ], attributes: ['almacen_id' => 'almacén', 'ubicacion_almacen_id' => 'ubicación']);

        /** @var User $usuario */
        $usuario = $request->user();
        $conteo = $this->conteos->crear([
            'almacen_id' => (int) $datos['almacen_id'],
            'ubicacion_almacen_id' => isset($datos['ubicacion_almacen_id']) ? (int) $datos['ubicacion_almacen_id'] : null,
            'notas' => $datos['notas'] ?? null,
        ], $usuario);

        Inertia::flash('toast', ['type' => 'success', 'message' => "Conteo {$conteo->folio} creado en borrador. Inícialo cuando el almacén esté listo para contarse."]);

        return to_route('admin.inventario.conteos.show', $conteo);
    }

    public function show(Request $request, ConteoFisico $conteo): Response
    {
        Gate::authorize('inventario.conteos.consultar');

        /** @var User $usuario */
        $usuario = $request->user();
        $verCostos = $usuario->can('inventario.costos.consultar');
        $enConteo = $conteo->estado === EstadoConteoFisico::EnConteo;

        return Inertia::render('admin/inventario/conteos/Detalle', [
            'conteo' => $this->datosConteo($conteo),
            'lineas' => $this->lineas($conteo, $verCostos),
            'permisos' => [
                'iniciar' => $conteo->estado === EstadoConteoFisico::Borrador && $usuario->can('inventario.conteos.gestionar'),
                'capturar' => $enConteo && $usuario->can('inventario.conteos.gestionar'),
                'cerrar' => $enConteo && $usuario->can('inventario.conteos.cerrar'),
                'cancelar' => in_array($conteo->estado, [EstadoConteoFisico::Borrador, EstadoConteoFisico::EnConteo], true) && $usuario->can('inventario.conteos.gestionar'),
                'verCostos' => $verCostos,
            ],
            'ubicaciones' => UbicacionAlmacen::query()
                ->where('almacen_id', $conteo->almacen_id)
                ->where('activo', true)
                ->when($conteo->ubicacion_almacen_id, fn (Builder $q, int $id) => $q->whereKey($id))
                ->orderBy('codigo')
                ->get()
                ->map(fn (UbicacionAlmacen $u): array => ['valor' => (string) $u->id, 'etiqueta' => $u->etiqueta()])
                ->values(),
        ]);
    }

    /**
     * Hoja de conteo imprimible. Por omisión es «ciega» (sin existencia teórica) para no sesgar el conteo.
     */
    public function hoja(Request $request, ConteoFisico $conteo): Response
    {
        Gate::authorize('inventario.conteos.consultar');

        $mostrarTeorica = $request->boolean('teorica');

        return Inertia::render('admin/inventario/conteos/Hoja', [
            'conteo' => $this->datosConteo($conteo),
            'lineas' => array_map(function (array $linea) use ($mostrarTeorica): array {
                if (! $mostrarTeorica) {
                    $linea['cantidad_teorica'] = null;
                    $linea['diferencia'] = null;
                }

                return $linea;
            }, $this->lineas($conteo, false)),
            'mostrarTeorica' => $mostrarTeorica,
        ]);
    }

    public function iniciar(Request $request, ConteoFisico $conteo): RedirectResponse
    {
        Gate::authorize('inventario.conteos.gestionar');

        /** @var User $usuario */
        $usuario = $request->user();
        $this->conteos->iniciar($conteo, $usuario);

        Inertia::flash('toast', ['type' => 'success', 'message' => "Conteo {$conteo->folio} iniciado: existencias teóricas congeladas."]);

        return to_route('admin.inventario.conteos.show', $conteo);
    }

    public function capturar(Request $request, ConteoFisico $conteo): RedirectResponse
    {
        Gate::authorize('inventario.conteos.gestionar');

        $datos = $request->validate([
            'lineas' => ['required', 'array', 'min:1'],
            'lineas.*.id' => ['required', 'integer', 'distinct'],
            'lineas.*.cantidad_contada' => ['nullable', ...$this->reglasCantidadNoNegativa()],
            'lineas.*.notas' => ['nullable', 'string', 'max:255'],
        ], attributes: ['lineas.*.cantidad_contada' => 'cantidad contada']);

        /** @var User $usuario */
        $usuario = $request->user();
        /** @var list<array{id: int|string, cantidad_contada?: string|int|float|null, notas?: string|null}> $lineas */
        $lineas = $datos['lineas'];

        $this->conteos->capturar($conteo, array_map(fn (array $linea): array => [
            'id' => (int) $linea['id'],
            'cantidad_contada' => isset($linea['cantidad_contada']) ? (string) $linea['cantidad_contada'] : null,
            'notas' => $linea['notas'] ?? null,
        ], $lineas), $usuario);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Cantidades guardadas.']);

        return back();
    }

    public function agregarLinea(Request $request, ConteoFisico $conteo): RedirectResponse
    {
        Gate::authorize('inventario.conteos.gestionar');

        $datos = $request->validate([
            'articulo_inventario_id' => ['required', 'integer', Rule::exists(ArticuloInventario::class, 'id')->where('activo', true)],
            'ubicacion_almacen_id' => ['nullable', 'integer', Rule::exists(UbicacionAlmacen::class, 'id')->where('almacen_id', $conteo->almacen_id)],
            'lote_codigo' => ['nullable', 'string', 'max:60', 'regex:/^[A-Za-z0-9._\/-]+$/'],
        ], attributes: ['articulo_inventario_id' => 'artículo', 'ubicacion_almacen_id' => 'ubicación', 'lote_codigo' => 'lote']);

        /** @var User $usuario */
        $usuario = $request->user();
        $this->conteos->agregarLinea(
            $conteo,
            ArticuloInventario::query()->findOrFail((int) $datos['articulo_inventario_id']),
            isset($datos['ubicacion_almacen_id']) ? (int) $datos['ubicacion_almacen_id'] : null,
            $datos['lote_codigo'] ?? null,
            $usuario,
        );

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Línea agregada a la hoja de conteo.']);

        return back();
    }

    public function cerrar(Request $request, ConteoFisico $conteo): RedirectResponse
    {
        Gate::authorize('inventario.conteos.cerrar');

        /** @var User $usuario */
        $usuario = $request->user();
        $ajustes = $this->conteos->cerrar($conteo, $usuario);

        Inertia::flash('toast', ['type' => 'success', 'message' => $ajustes === 0
            ? "Conteo {$conteo->folio} cerrado sin diferencias."
            : "Conteo {$conteo->folio} cerrado: se registraron {$ajustes} ajustes de inventario."]);

        return to_route('admin.inventario.conteos.show', $conteo);
    }

    public function cancelar(Request $request, ConteoFisico $conteo): RedirectResponse
    {
        Gate::authorize('inventario.conteos.gestionar');

        $datos = $request->validate(['motivo' => ['required', 'string', 'min:3', 'max:500']]);

        $this->conteos->cancelar($conteo, trim((string) $datos['motivo']));

        Inertia::flash('toast', ['type' => 'success', 'message' => "Conteo {$conteo->folio} cancelado."]);

        return to_route('admin.inventario.conteos.show', $conteo);
    }

    /**
     * @return array<string, mixed>
     */
    private function datosConteo(ConteoFisico $conteo): array
    {
        $conteo->loadMissing(['almacen:id,nombre', 'ubicacion:id,codigo,nombre', 'creador:id,name', 'iniciador:id,name', 'cerrador:id,name']);

        return [
            'id' => $conteo->id,
            'folio' => $conteo->folio,
            'almacen' => $conteo->almacen->nombre ?? '—',
            'ubicacion' => $conteo->ubicacion?->etiqueta(),
            'estado' => $conteo->estado->value,
            'estado_etiqueta' => $conteo->estado->etiqueta(),
            'notas' => $conteo->notas,
            'motivo_cancelacion' => $conteo->motivo_cancelacion,
            'creador' => $conteo->creador?->name,
            'creado' => Formato::fechaHora($conteo->created_at),
            'iniciador' => $conteo->iniciador?->name,
            'iniciado' => Formato::fechaHora($conteo->iniciado_en),
            'cerrador' => $conteo->cerrador?->name,
            'cerrado' => Formato::fechaHora($conteo->cerrado_en),
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function lineas(ConteoFisico $conteo, bool $verCostos): array
    {
        $lineas = $conteo->lineas()
            ->with([
                'articulo.material:id,articulo_inventario_id,nombre,sku',
                'articulo.variante:id,articulo_inventario_id,producto_id,nombre,sku',
                'articulo.variante.producto:id,nombre',
                'articulo.unidadMedida:id,clave',
                'ubicacion:id,codigo,nombre',
                'lote:id,codigo,fecha_caducidad',
            ])
            ->orderBy('clave_ubicacion')
            ->orderBy('articulo_inventario_id')
            ->orderBy('clave_lote')
            ->get();

        return array_values($lineas->map(function (LineaConteoFisico $linea) use ($verCostos): array {
            $articulo = $linea->articulo;
            $diferencia = $linea->diferencia;

            return [
                'id' => $linea->id,
                'articulo_id' => $linea->articulo_inventario_id,
                'material_id' => $articulo?->material?->id,
                'articulo' => $articulo?->nombreVisible() ?? '—',
                'sku' => $articulo?->skuVisible(),
                'unidad' => $articulo?->unidadMedida->clave,
                'ubicacion' => $linea->ubicacion?->codigo,
                'lote' => $linea->lote?->codigo,
                'caducidad' => $linea->lote?->fecha_caducidad?->format('d/m/Y'),
                'cantidad_teorica' => $linea->cantidad_teorica,
                'cantidad_contada' => $linea->cantidad_contada,
                'diferencia' => $diferencia,
                'notas' => $linea->notas,
                'movimiento_id' => $linea->movimiento_inventario_id,
                'valor_diferencia_centavos' => $verCostos && $diferencia !== null && $articulo !== null
                    ? Decimal::importeCentavos(Decimal::normalizar($diferencia), Decimal::normalizar($articulo->costo_promedio, Decimal::ESCALA_COSTO))
                    : null,
            ];
        })->all());
    }
}
