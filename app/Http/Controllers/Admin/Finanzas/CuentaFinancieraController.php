<?php

namespace App\Http\Controllers\Admin\Finanzas;

use App\Actions\Catalogo\Importe;
use App\Actions\Finanzas\GestionarCatalogosFinancieros;
use App\Enums\TipoCuentaFinanciera;
use App\Enums\TipoMovimientoFinanciero;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Finanzas\GuardarCuentaRequest;
use App\Models\CuentaFinanciera;
use App\Models\MovimientoFinanciero;
use App\Models\User;
use App\Services\Finanzas\IndicadoresFinancieros;
use App\Support\Formato;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Cuentas de dinero (caja, bancos, pasarela). El saldo = inicial + Σ movimientos (`IndicadoresFinancieros`).
 */
class CuentaFinancieraController extends Controller
{
    public function __construct(
        private readonly GestionarCatalogosFinancieros $catalogos,
        private readonly IndicadoresFinancieros $indicadores,
    ) {}

    public function index(Request $request): Response
    {
        Gate::authorize('finanzas.cuentas.consultar');

        return Inertia::render('admin/finanzas/cuentas/Index', [
            'cuentas' => CuentaFinanciera::query()->orderByDesc('activa')->orderBy('nombre')->get()->map(fn (CuentaFinanciera $c): array => [
                'id' => $c->id,
                'nombre' => $c->nombre,
                'tipo' => $c->tipo->etiqueta(),
                'banco' => $c->banco,
                'ultimos_digitos' => $c->ultimos_digitos,
                'activa' => $c->activa,
                'saldo_centavos' => $this->indicadores->saldoCuenta($c),
            ]),
            'puedeAdministrar' => $request->user()?->can('finanzas.cuentas.administrar') ?? false,
        ]);
    }

    public function create(): Response
    {
        Gate::authorize('finanzas.cuentas.administrar');

        return Inertia::render('admin/finanzas/cuentas/Formulario', ['cuenta' => null, 'tipos' => TipoCuentaFinanciera::opciones(), 'conMovimientos' => false]);
    }

    public function store(GuardarCuentaRequest $request): RedirectResponse
    {
        /** @var User $usuario */
        $usuario = $request->user();
        $cuenta = $this->catalogos->crearCuenta($request->datos(), $usuario);
        Inertia::flash('toast', ['type' => 'success', 'message' => "Cuenta {$cuenta->nombre} creada."]);

        return to_route('admin.finanzas.cuentas.show', $cuenta);
    }

    public function show(Request $request, CuentaFinanciera $cuenta): Response
    {
        Gate::authorize('finanzas.cuentas.consultar');

        $movimientos = $cuenta->movimientos()
            ->with('categoria:id,nombre')
            ->orderByDesc('fecha_movimiento')
            ->orderByDesc('id')
            ->paginate(50)
            ->through(fn (MovimientoFinanciero $m): array => [
                'id' => $m->id,
                'fecha' => Formato::fechaHora($m->fecha_movimiento),
                'tipo' => $m->tipo->value,
                'tipo_etiqueta' => $m->tipo->etiqueta(),
                'categoria' => $m->categoria->nombre ?? '—',
                'origen' => $m->origen_type,
                'monto_centavos' => $m->tipo === TipoMovimientoFinanciero::Entrada ? $m->monto_centavos : -$m->monto_centavos,
                'es_reversa' => $m->revierte_a_id !== null,
            ]);

        return Inertia::render('admin/finanzas/cuentas/Detalle', [
            'cuenta' => [
                'id' => $cuenta->id,
                'nombre' => $cuenta->nombre,
                'tipo' => $cuenta->tipo->etiqueta(),
                'banco' => $cuenta->banco,
                'ultimos_digitos' => $cuenta->ultimos_digitos,
                'activa' => $cuenta->activa,
                'saldo_inicial_centavos' => $cuenta->saldo_inicial_centavos,
                'fecha_saldo_inicial' => $cuenta->fecha_saldo_inicial->toDateString(),
                'saldo_centavos' => $this->indicadores->saldoCuenta($cuenta),
            ],
            'movimientos' => $movimientos,
            'puedeAdministrar' => $request->user()?->can('finanzas.cuentas.administrar') ?? false,
        ]);
    }

    public function edit(CuentaFinanciera $cuenta): Response
    {
        Gate::authorize('finanzas.cuentas.administrar');

        return Inertia::render('admin/finanzas/cuentas/Formulario', [
            'cuenta' => [
                ...$cuenta->only(['id', 'nombre', 'banco', 'ultimos_digitos', 'activa']),
                'tipo' => $cuenta->tipo->value,
                'saldo_inicial' => Importe::aPesos($cuenta->saldo_inicial_centavos),
                'fecha_saldo_inicial' => $cuenta->fecha_saldo_inicial->toDateString(),
            ],
            'tipos' => TipoCuentaFinanciera::opciones(),
            'conMovimientos' => $cuenta->movimientos()->exists(),
        ]);
    }

    public function update(GuardarCuentaRequest $request, CuentaFinanciera $cuenta): RedirectResponse
    {
        $this->catalogos->actualizarCuenta($cuenta, $request->datos());
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Cuenta actualizada.']);

        return to_route('admin.finanzas.cuentas.show', $cuenta);
    }
}
