<?php

namespace App\Http\Controllers\Admin\Finanzas;

use App\Enums\NaturalezaDocumento;
use App\Http\Controllers\Admin\Finanzas\Concerns\PresentaRegistros;
use App\Http\Controllers\Controller;
use App\Models\CategoriaFinanciera;
use App\Models\CuentaFinanciera;
use App\Services\Finanzas\IndicadoresFinancieros;
use App\Services\Finanzas\RangoComercial;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Tablero y reportes gerenciales. Todos los valores salen de `IndicadoresFinancieros` (una sola fuente); los
 * controladores solo eligen el rango. No es contabilidad fiscal.
 */
class ReporteFinancieroController extends Controller
{
    use PresentaRegistros;

    public const string LEYENDA_GERENCIAL = 'Información gerencial interna. No es contabilidad fiscal ni sustituye los registros de tu contador.';

    public function __construct(private readonly IndicadoresFinancieros $indicadores) {}

    public function tablero(Request $request): Response
    {
        Gate::authorize('finanzas.reportes.consultar');
        $rango = $this->rango($request);

        return Inertia::render('admin/finanzas/Tablero', [
            'rango' => $rango->diasComerciales(),
            'resumen' => $this->conMargen($request, $this->indicadores->resumen($rango)),
            'cuentas' => CuentaFinanciera::query()->where('activa', true)->orderBy('nombre')->get()->map(fn (CuentaFinanciera $c): array => [
                'id' => $c->id,
                'nombre' => $c->nombre,
                'tipo' => $c->tipo->etiqueta(),
                'saldo_centavos' => $this->indicadores->saldoCuenta($c),
            ]),
            'antiguedad' => [
                'por_cobrar' => array_diff_key($this->indicadores->antiguedadSaldos(NaturalezaDocumento::PorCobrar), ['documentos' => true]),
                'por_pagar' => array_diff_key($this->indicadores->antiguedadSaldos(NaturalezaDocumento::PorPagar), ['documentos' => true]),
            ],
            'leyenda' => self::LEYENDA_GERENCIAL,
        ]);
    }

    public function resultados(Request $request): Response
    {
        Gate::authorize('finanzas.reportes.consultar');
        $rango = $this->rango($request);

        return Inertia::render('admin/finanzas/reportes/Resultados', [
            'rango' => $rango->diasComerciales(),
            'resultados' => $this->conMargen($request, $this->indicadores->estadoResultados($rango)),
            'categorias' => CategoriaFinanciera::query()->pluck('nombre', 'clave'),
            'leyenda' => self::LEYENDA_GERENCIAL,
        ]);
    }

    public function flujo(Request $request): Response
    {
        Gate::authorize('finanzas.reportes.consultar');
        $rango = $this->rango($request);
        $cuentaId = $request->integer('cuenta');
        $cuenta = $cuentaId > 0 ? CuentaFinanciera::query()->find($cuentaId) : null;

        return Inertia::render('admin/finanzas/reportes/Flujo', [
            'rango' => $rango->diasComerciales(),
            'cuenta' => $cuenta === null ? '' : (string) $cuenta->id,
            'cuentas' => $this->opcionesCuentas(),
            'flujo' => $this->indicadores->flujoEfectivo($rango, $cuenta),
            'cobros' => $this->indicadores->cobros($rango),
            'conciliacion' => $cuenta === null ? [
                'utilidad_operativa' => $this->indicadores->utilidadOperativa($rango),
                'flujo_operacion_calculado' => $this->indicadores->flujoOperacionConciliado($rango),
            ] : null,
            'leyenda' => self::LEYENDA_GERENCIAL,
        ]);
    }

    /**
     * El margen solo viaja con `comercial.margenes.consultar`, ya como porcentaje de presentación.
     *
     * @param  array<string, mixed>  $indicadores
     * @return array<string, mixed>
     */
    private function conMargen(Request $request, array $indicadores): array
    {
        $margen = $indicadores['margen_bruto'] ?? null;
        unset($indicadores['margen_bruto']);

        if ($request->user()?->can('comercial.margenes.consultar')) {
            $indicadores['margen_bruto_porcentaje'] = IndicadoresFinancieros::porcentaje(is_string($margen) ? $margen : null);
        }

        return $indicadores;
    }

    /**
     * Rango por días comerciales; por omisión, el mes comercial en curso hasta hoy.
     */
    private function rango(Request $request): RangoComercial
    {
        $datos = $request->validate([
            'desde' => ['nullable', 'date_format:Y-m-d'],
            'hasta' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:desde'],
        ]);
        $hoy = $this->hoyComercial();

        return RangoComercial::dias(
            $datos['desde'] ?? CarbonImmutable::parse($hoy)->startOfMonth()->toDateString(),
            $datos['hasta'] ?? $hoy,
        );
    }
}
