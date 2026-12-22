<?php

namespace App\Http\Controllers\Admin\Inventario;

use App\Actions\Inventario\ConsultarArticulos;
use App\Actions\Inventario\GestionarLotes;
use App\Enums\TipoMovimientoInventario;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Inventario\RegistrarAjusteRequest;
use App\Models\Almacen;
use App\Models\ArticuloInventario;
use App\Models\MovimientoInventario;
use App\Services\Inventario\ServicioInventario;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Ajustes manuales de inventario (inventario inicial, ajustes, merma, producto dañado) mediante
 * `ServicioInventario`. Cada envío lleva una clave UUID: un doble envío devuelve el mismo movimiento.
 */
class AjusteInventarioController extends Controller
{
    public function create(Request $request, ConsultarArticulos $consulta): Response
    {
        Gate::authorize('inventario.movimientos.ajustar');

        return Inertia::render('admin/inventario/movimientos/Ajuste', [
            'tipos' => array_map(fn (TipoMovimientoInventario $tipo): array => [
                'valor' => $tipo->value,
                'etiqueta' => $tipo->etiqueta(),
                'es_entrada' => $tipo->esEntrada(),
                'requiere_costo' => $tipo->recalculaCostoPromedio(),
            ], TipoMovimientoInventario::ajustesManuales()),
            'almacenes' => $consulta->almacenesActivos(),
            'ubicaciones' => $consulta->ubicacionesPorAlmacen(),
            'articulo' => $request->integer('articulo') > 0 ? $consulta->encontrar($request->integer('articulo'), $request->user()) : null,
        ]);
    }

    public function store(RegistrarAjusteRequest $request, ServicioInventario $inventario, GestionarLotes $lotes): RedirectResponse
    {
        $articulo = ArticuloInventario::query()->findOrFail($request->integer('articulo_inventario_id'));
        $almacen = Almacen::query()->findOrFail($request->integer('almacen_id'));
        $tipo = $request->tipo();

        // El lote nuevo y el movimiento se confirman juntos: si el movimiento falla no queda un lote huérfano.
        $movimiento = DB::transaction(fn (): MovimientoInventario => $inventario->registrar(
            articulo: $articulo,
            almacen: $almacen,
            tipo: $tipo,
            cantidad: $request->string('cantidad')->toString(),
            costoUnitario: $request->costoUnitarioCentavos(),
            motivo: $request->string('motivo')->trim()->toString(),
            claveIdempotencia: 'ajuste:'.$request->string('clave_idempotencia')->toString(),
            usuario: $request->user(),
            ubicacion: $request->ubicacion(),
            lote: $lotes->resolver($articulo, $request->codigoLote(), $tipo->esEntrada(), $request->fechasLote()),
        ));

        Inertia::flash('toast', ['type' => 'success', 'message' => $movimiento->wasRecentlyCreated
            ? "{$movimiento->tipo->etiqueta()} registrado. Saldo en {$almacen->nombre}: {$movimiento->saldo_resultante}."
            : 'Este ajuste ya se había registrado; no se duplicó.']);

        return to_route('admin.inventario.movimientos.index', ['articulo' => $articulo->id]);
    }
}
