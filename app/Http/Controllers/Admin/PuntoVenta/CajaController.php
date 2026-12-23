<?php

namespace App\Http\Controllers\Admin\PuntoVenta;

use App\Actions\PuntoVenta\GestionarCajas;
use App\Enums\TipoCuentaFinanciera;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\PuntoVenta\GuardarCajaRequest;
use App\Models\Almacen;
use App\Models\Caja;
use App\Models\CuentaFinanciera;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Cajas del punto de venta: cuenta de efectivo propia, almacén y cuentas para tarjeta y transferencia.
 */
class CajaController extends Controller
{
    public function index(Request $request): Response
    {
        Gate::authorize('viewAny', Caja::class);
        /** @var User $usuario */
        $usuario = $request->user();
        $opciones = fn ($consulta): mixed => $consulta->orderBy('nombre')->get(['id', 'nombre'])->map(fn ($m): array => ['valor' => (string) $m->id, 'etiqueta' => $m->nombre]);

        return Inertia::render('admin/punto-venta/cajas/Index', [
            'cajas' => Caja::query()
                ->with(['almacen:id,nombre', 'cuentaEfectivo:id,nombre', 'cuentaTarjeta:id,nombre', 'cuentaTransferencia:id,nombre', 'sesionAbierta.usuario:id,name'])
                ->orderBy('nombre')
                ->get()
                ->map(fn (Caja $c): array => [
                    'id' => $c->id,
                    'nombre' => $c->nombre,
                    'clave' => $c->clave,
                    'almacen_id' => $c->almacen_id,
                    'almacen' => $c->almacen->nombre,
                    'cuenta_efectivo_id' => $c->cuenta_efectivo_id,
                    'cuenta_efectivo' => $c->cuentaEfectivo->nombre,
                    'cuenta_tarjeta_id' => $c->cuenta_tarjeta_id,
                    'cuenta_tarjeta' => $c->cuentaTarjeta?->nombre,
                    'cuenta_transferencia_id' => $c->cuenta_transferencia_id,
                    'cuenta_transferencia' => $c->cuentaTransferencia?->nombre,
                    'activa' => $c->activa,
                    'sesion_abierta' => $c->sesionAbierta === null ? null : ['id' => $c->sesionAbierta->id, 'folio' => $c->sesionAbierta->folio, 'cajero' => $c->sesionAbierta->usuario->name],
                ]),
            'almacenes' => $opciones(Almacen::query()->where('activo', true)),
            'cuentasEfectivo' => $opciones(CuentaFinanciera::query()->where('activa', true)->where('tipo', TipoCuentaFinanciera::Caja)),
            'cuentasBancarias' => $opciones(CuentaFinanciera::query()->where('activa', true)->whereIn('tipo', [TipoCuentaFinanciera::Banco, TipoCuentaFinanciera::Pasarela])),
            'puedeAdministrar' => $usuario->can('create', Caja::class),
        ]);
    }

    public function store(GuardarCajaRequest $request, GestionarCajas $cajas): RedirectResponse
    {
        /** @var User $usuario */
        $usuario = $request->user();
        $caja = $cajas->guardar($request->datos(), $usuario);
        Inertia::flash('toast', ['type' => 'success', 'message' => "Caja {$caja->nombre} creada."]);

        return to_route('admin.punto-venta.cajas.index');
    }

    public function update(GuardarCajaRequest $request, Caja $caja, GestionarCajas $cajas): RedirectResponse
    {
        /** @var User $usuario */
        $usuario = $request->user();
        $cajas->guardar($request->datos(), $usuario, $caja);
        Inertia::flash('toast', ['type' => 'success', 'message' => "Caja {$caja->nombre} actualizada."]);

        return to_route('admin.punto-venta.cajas.index');
    }
}
