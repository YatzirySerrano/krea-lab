<?php

namespace App\Http\Controllers\Admin\Finanzas;

use App\Actions\Catalogo\Importe;
use App\Actions\Finanzas\AsegurarPeriodoAbierto;
use App\Actions\Finanzas\GestionarCatalogosFinancieros;
use App\Actions\Finanzas\GestionarPeriodosFinancieros;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Finanzas\MotivoRequest;
use App\Models\CategoriaFinanciera;
use App\Models\EventoPeriodoFinanciero;
use App\Models\PeriodoFinanciero;
use App\Models\User;
use App\Services\Finanzas\IndicadoresFinancieros;
use App\Support\Formato;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Periodos financieros (mes comercial): cierre con instantánea, reapertura con motivo y presupuesto contra real.
 */
class PeriodoFinancieroController extends Controller
{
    public function __construct(private readonly GestionarPeriodosFinancieros $periodos) {}

    public function index(Request $request, AsegurarPeriodoAbierto $asegurar): Response
    {
        Gate::authorize('viewAny', PeriodoFinanciero::class);
        $asegurar->resolver(CarbonImmutable::now());
        /** @var User $usuario */
        $usuario = $request->user();

        return Inertia::render('admin/finanzas/periodos/Index', [
            'periodos' => PeriodoFinanciero::query()->with('cerradoPor:id,name')->orderByDesc('anio')->orderByDesc('mes')->limit(36)->get()
                ->map(fn (PeriodoFinanciero $p): array => [
                    'id' => $p->id,
                    'nombre' => $this->nombre($p),
                    'estado' => $p->estado->value,
                    'estado_etiqueta' => $p->estado->etiqueta(),
                    'cerrado_en' => Formato::fechaHora($p->cerrado_en),
                    'cerrado_por' => $p->cerradoPor?->name,
                    'puede_cerrar' => $usuario->can('cerrar', $p),
                    'puede_reabrir' => $usuario->can('reabrir', $p),
                ]),
        ]);
    }

    public function show(Request $request, PeriodoFinanciero $periodo, IndicadoresFinancieros $indicadores): Response
    {
        Gate::authorize('view', $periodo);
        /** @var User $usuario */
        $usuario = $request->user();

        return Inertia::render('admin/finanzas/periodos/Detalle', [
            'periodo' => [
                'id' => $periodo->id,
                'nombre' => $this->nombre($periodo),
                'estado' => $periodo->estado->value,
                'estado_etiqueta' => $periodo->estado->etiqueta(),
                'resumen' => $periodo->resumen === null || $usuario->can('comercial.margenes.consultar')
                    ? $periodo->resumen
                    : array_diff_key($periodo->resumen, ['margen_bruto' => true]),
            ],
            'eventos' => $periodo->eventos()->with('usuario:id,name')->orderByDesc('id')->get()->map(fn (EventoPeriodoFinanciero $e): array => [
                'id' => $e->id,
                'accion' => $e->accion->etiqueta(),
                'motivo' => $e->motivo,
                'usuario' => $e->usuario?->name,
                'fecha' => Formato::fechaHora($e->ocurrio_en),
            ]),
            'presupuesto' => $indicadores->presupuestoContraReal($periodo),
            'categorias' => CategoriaFinanciera::query()->where('activa', true)->orderBy('nombre')->get()
                ->map(fn (CategoriaFinanciera $c): array => ['valor' => (string) $c->id, 'etiqueta' => $c->nombre]),
            'permisos' => [
                'cerrar' => $usuario->can('cerrar', $periodo),
                'reabrir' => $usuario->can('reabrir', $periodo),
                'presupuestar' => $usuario->can('finanzas.presupuestos.gestionar'),
            ],
        ]);
    }

    public function cerrar(Request $request, PeriodoFinanciero $periodo): RedirectResponse
    {
        Gate::authorize('cerrar', $periodo);
        /** @var User $usuario */
        $usuario = $request->user();
        $this->periodos->cerrar($periodo, $usuario);
        Inertia::flash('toast', ['type' => 'success', 'message' => "Periodo {$this->nombre($periodo)} cerrado."]);

        return to_route('admin.finanzas.periodos.show', $periodo);
    }

    public function reabrir(MotivoRequest $request, PeriodoFinanciero $periodo): RedirectResponse
    {
        /** @var User $usuario */
        $usuario = $request->user();
        $this->periodos->reabrir($periodo, $request->motivo(), $usuario);
        Inertia::flash('toast', ['type' => 'success', 'message' => "Periodo {$this->nombre($periodo)} reabierto."]);

        return to_route('admin.finanzas.periodos.show', $periodo);
    }

    public function presupuesto(Request $request, PeriodoFinanciero $periodo, GestionarCatalogosFinancieros $catalogos): RedirectResponse
    {
        Gate::authorize('finanzas.presupuestos.gestionar');
        $datos = $request->validate([
            'categoria_financiera_id' => ['required', 'integer', Rule::exists('categorias_financieras', 'id')->where('activa', true)],
            'monto' => ['required', 'string', 'regex:'.Importe::PATRON_PESOS],
            'notas' => ['nullable', 'string', 'max:500'],
        ]);
        /** @var User $usuario */
        $usuario = $request->user();
        $catalogos->guardarPresupuesto(
            $periodo, CategoriaFinanciera::query()->whereKey((int) $datos['categoria_financiera_id'])->firstOrFail(),
            Importe::aCentavos($datos['monto']), $datos['notas'] ?? null, $usuario,
        );
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Presupuesto guardado.']);

        return to_route('admin.finanzas.periodos.show', $periodo);
    }

    private function nombre(PeriodoFinanciero $periodo): string
    {
        $meses = ['enero', 'febrero', 'marzo', 'abril', 'mayo', 'junio', 'julio', 'agosto', 'septiembre', 'octubre', 'noviembre', 'diciembre'];

        return ucfirst($meses[$periodo->mes - 1])." {$periodo->anio}";
    }
}
