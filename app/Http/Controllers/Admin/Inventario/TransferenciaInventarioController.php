<?php

namespace App\Http\Controllers\Admin\Inventario;

use App\Actions\Inventario\ConsultarArticulos;
use App\Actions\Inventario\TransferirExistencias;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Inventario\RegistrarTransferenciaRequest;
use App\Models\Almacen;
use App\Models\ArticuloInventario;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Transferencias entre almacenes (salida y entrada enlazadas por grupo, idempotentes por clave de formulario).
 */
class TransferenciaInventarioController extends Controller
{
    public function create(Request $request, ConsultarArticulos $consulta): Response
    {
        Gate::authorize('inventario.movimientos.transferir');

        return Inertia::render('admin/inventario/movimientos/Transferencia', [
            'almacenes' => $consulta->almacenesActivos(),
            'articulo' => $request->integer('articulo') > 0 ? $consulta->encontrar($request->integer('articulo'), $request->user()) : null,
        ]);
    }

    public function store(RegistrarTransferenciaRequest $request, TransferirExistencias $transferir): RedirectResponse
    {
        $articulo = ArticuloInventario::query()->findOrFail($request->integer('articulo_inventario_id'));
        $origen = Almacen::query()->findOrFail($request->integer('almacen_origen_id'));
        $destino = Almacen::query()->findOrFail($request->integer('almacen_destino_id'));
        $motivo = $request->string('motivo')->trim()->toString();

        $movimientos = $transferir->ejecutar(
            articulo: $articulo,
            origen: $origen,
            destino: $destino,
            cantidad: $request->string('cantidad')->toString(),
            claveIdempotencia: $request->string('clave_idempotencia')->toString(),
            usuario: $request->user(),
            motivo: $motivo === '' ? null : $motivo,
        );

        Inertia::flash('toast', ['type' => 'success', 'message' => $movimientos['salida']->wasRecentlyCreated
            ? "Transferencia registrada de {$origen->nombre} a {$destino->nombre}."
            : 'Esta transferencia ya se había registrado; no se duplicó.']);

        return to_route('admin.inventario.movimientos.index', ['articulo' => $articulo->id]);
    }
}
