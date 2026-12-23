<?php

namespace App\Http\Controllers\Admin\PuntoVenta;

use App\Actions\Catalogo\Importe;
use App\Actions\PuntoVenta\GestionarPromociones;
use App\Enums\AlcancePromocion;
use App\Enums\EstadoUsoPromocion;
use App\Enums\TipoDescuentoPromocion;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\PuntoVenta\GuardarCuponRequest;
use App\Http\Requests\Admin\PuntoVenta\GuardarPromocionRequest;
use App\Models\AplicacionPromocion;
use App\Models\CategoriaProducto;
use App\Models\Coleccion;
use App\Models\Cupon;
use App\Models\Producto;
use App\Models\Promocion;
use App\Models\User;
use App\Support\Formato;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Promociones y cupones. Vigencia guardada en UTC y presentada en la zona comercial.
 */
class PromocionController extends Controller
{
    public function index(Request $request): Response
    {
        Gate::authorize('viewAny', Promocion::class);
        $filtros = $request->validate(['buscar' => ['nullable', 'string', 'max:80'], 'estado' => ['nullable', 'in:activa,inactiva']]);

        $promociones = Promocion::query()
            ->withCount('cupones')
            ->when($filtros['buscar'] ?? null, fn (Builder $q, string $b) => $q->where('nombre', 'like', "%{$b}%"))
            ->when(($filtros['estado'] ?? null) !== null, fn (Builder $q) => $q->where('activa', $filtros['estado'] === 'activa'))
            ->orderByDesc('activa')
            ->orderByDesc('inicia_en')
            ->paginate(25)
            ->withQueryString();
        $usos = AplicacionPromocion::query()
            ->whereIn('promocion_id', $promociones->getCollection()->modelKeys())
            ->where('estado', EstadoUsoPromocion::Aplicado)
            ->groupBy('promocion_id')
            ->selectRaw('promocion_id, COUNT(DISTINCT venta_id) + COUNT(DISTINCT pedido_id) AS usos')
            ->pluck('usos', 'promocion_id');
        $promociones = $promociones
            ->through(fn (Promocion $p): array => [
                'id' => $p->id,
                'nombre' => $p->nombre,
                'descuento' => $p->tipo_descuento === TipoDescuentoPromocion::Porcentaje ? rtrim(rtrim((string) $p->porcentaje, '0'), '.').' %' : '$'.Importe::aPesos($p->monto_centavos),
                'alcance' => $p->alcance->etiqueta(),
                'vigencia' => Formato::fechaHora($p->inicia_en).' – '.($p->termina_en !== null ? Formato::fechaHora($p->termina_en) : 'sin fin'),
                'canales' => implode(' · ', array_map(fn ($c): string => $c->etiqueta(), $p->canales())),
                'requiere_cupon' => $p->requiere_cupon,
                'cupones' => (int) $p->getAttribute('cupones_count'),
                'usos' => (int) ($usos[$p->id] ?? 0),
                'limite' => $p->limite_usos_total,
                'activa' => $p->activa,
            ]);

        return Inertia::render('admin/punto-venta/promociones/Index', [
            'promociones' => $promociones,
            'filtros' => ['buscar' => $filtros['buscar'] ?? '', 'estado' => $filtros['estado'] ?? ''],
        ]);
    }

    public function create(): Response
    {
        Gate::authorize('create', Promocion::class);

        return Inertia::render('admin/punto-venta/promociones/Formulario', [
            'promocion' => null,
            'cupones' => [],
            ...$this->catalogos(),
        ]);
    }

    public function store(GuardarPromocionRequest $request, GestionarPromociones $promociones): RedirectResponse
    {
        /** @var User $usuario */
        $usuario = $request->user();
        $promocion = $promociones->guardar($request->datos(), $request->objetivos(), $usuario);
        Inertia::flash('toast', ['type' => 'success', 'message' => "Promoción {$promocion->nombre} creada."]);

        return to_route('admin.punto-venta.promociones.edit', $promocion);
    }

    public function edit(Promocion $promocion): Response
    {
        Gate::authorize('update', $promocion);
        $promocion->load('reglas');
        $local = fn (?CarbonInterface $f): ?string => $f?->copy()->setTimezone(Formato::zonaHoraria())->format('Y-m-d\TH:i');

        return Inertia::render('admin/punto-venta/promociones/Formulario', [
            'promocion' => [
                'id' => $promocion->id,
                'nombre' => $promocion->nombre,
                'descripcion' => $promocion->descripcion ?? '',
                'tipo_descuento' => $promocion->tipo_descuento->value,
                'porcentaje' => $promocion->porcentaje !== null ? rtrim(rtrim($promocion->porcentaje, '0'), '.') : '',
                'monto' => Importe::aPesos($promocion->monto_centavos) ?? '',
                'alcance' => $promocion->alcance->value,
                'objetivos' => $promocion->reglas->pluck('objetivo_id')->map(fn ($id): int => (int) $id)->values(),
                'minimo_compra' => $promocion->minimo_compra_centavos > 0 ? Importe::aPesos($promocion->minimo_compra_centavos) : '',
                'inicia_en' => $local($promocion->inicia_en),
                'termina_en' => $local($promocion->termina_en) ?? '',
                'limite_usos_total' => $promocion->limite_usos_total,
                'limite_usos_por_cliente' => $promocion->limite_usos_por_cliente,
                'acumulable' => $promocion->acumulable,
                'prioridad' => $promocion->prioridad,
                'canal_tienda_en_linea' => $promocion->canal_tienda_en_linea,
                'canal_punto_venta' => $promocion->canal_punto_venta,
                'requiere_cupon' => $promocion->requiere_cupon,
                'activa' => $promocion->activa,
            ],
            'cupones' => $promocion->cupones()->withCount(['usos' => fn (Builder $q) => $q->where('estado', EstadoUsoPromocion::Aplicado)])->orderBy('codigo')->get()
                ->map(fn (Cupon $c): array => [
                    'id' => $c->id,
                    'codigo' => $c->codigo,
                    'limite_usos' => $c->limite_usos,
                    'limite_usos_por_cliente' => $c->limite_usos_por_cliente,
                    'usos' => (int) $c->getAttribute('usos_count'),
                    'activo' => $c->activo,
                ]),
            ...$this->catalogos(),
        ]);
    }

    public function update(GuardarPromocionRequest $request, Promocion $promocion, GestionarPromociones $promociones): RedirectResponse
    {
        /** @var User $usuario */
        $usuario = $request->user();
        $promociones->guardar($request->datos(), $request->objetivos(), $usuario, $promocion);
        Inertia::flash('toast', ['type' => 'success', 'message' => "Promoción {$promocion->nombre} actualizada."]);

        return to_route('admin.punto-venta.promociones.edit', $promocion);
    }

    public function guardarCupon(GuardarCuponRequest $request, Promocion $promocion, GestionarPromociones $promociones): RedirectResponse
    {
        /** @var User $usuario */
        $usuario = $request->user();
        $cupon = $promociones->crearCupon(
            $promocion, $request->string('codigo')->toString(),
            $request->filled('limite_usos') ? $request->integer('limite_usos') : null,
            $request->filled('limite_usos_por_cliente') ? $request->integer('limite_usos_por_cliente') : null,
            $usuario,
        );
        Inertia::flash('toast', ['type' => 'success', 'message' => "Cupón {$cupon->codigo} creado."]);

        return to_route('admin.punto-venta.promociones.edit', $promocion);
    }

    public function estadoCupon(Request $request, Cupon $cupon, GestionarPromociones $promociones): RedirectResponse
    {
        Gate::authorize('update', $cupon->promocion);
        $activo = (bool) $request->validate(['activo' => ['required', 'boolean']])['activo'];
        $promociones->cambiarEstadoCupon($cupon, $activo);
        Inertia::flash('toast', ['type' => 'success', 'message' => "Cupón {$cupon->codigo} ".($activo ? 'activado' : 'desactivado').'.']);

        return to_route('admin.punto-venta.promociones.edit', $cupon->promocion_id);
    }

    /**
     * @return array<string, mixed>
     */
    private function catalogos(): array
    {
        $opciones = fn ($consulta): mixed => $consulta->orderBy('nombre')->limit(500)->get(['id', 'nombre'])->map(fn ($m): array => ['valor' => (string) $m->id, 'etiqueta' => $m->nombre]);

        return [
            'tipos' => TipoDescuentoPromocion::opciones(),
            'alcances' => AlcancePromocion::opciones(),
            'objetivosPorAlcance' => [
                AlcancePromocion::Productos->value => $opciones(Producto::query()),
                AlcancePromocion::Categorias->value => $opciones(CategoriaProducto::query()),
                AlcancePromocion::Colecciones->value => $opciones(Coleccion::query()),
            ],
            'zona' => Formato::zonaHoraria(),
        ];
    }
}
