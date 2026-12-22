<?php

namespace App\Http\Controllers\Admin\Inventario;

use App\Actions\Inventario\ConsultarArticulos;
use App\Actions\Inventario\GestionarLotes;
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
 * Transferencias entre almacenes o ubicaciones (salida y entrada enlazadas por grupo, idempotentes por clave de
 * formulario). El lote se conserva.
 */
class TransferenciaInventarioController extends Controller
{
    public function create(Request $request, ConsultarArticulos $consulta): Response
    {
        Gate::authorize('inventario.movimientos.transferir');

        return Inertia::render('admin/inventario/movimientos/Transferencia', [
            'almacenes' => $consulta->almacenesActivos(),
            'ubicaciones' => $consulta->ubicacionesPorAlmacen(),
            'articulo' => $request->integer('articulo') > 0 ? $consulta->encontrar($request->integer('articulo'), $request->user()) : null,
        ]);
    }

    public function store(RegistrarTransferenciaRequest $request, TransferirExistencias $transferir, GestionarLotes $lotes): RedirectResponse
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
            ubicacionOrigen: $request->ubicacion('ubicacion_origen_id'),
            ubicacionDestino: $request->ubicacion('ubicacion_destino_id'),
            lote: $lotes->resolver($articulo, $request->codigoLote(), esEntrada: false),
        );

        Inertia::flash('toast', ['type' => 'success', 'message' => $movimientos['salida']->wasRecentlyCreated
            ? ($origen->is($destino) ? "Reubicación registrada en {$origen->nombre}." : "Transferencia registrada de {$origen->nombre} a {$destino->nombre}.")
            : 'Esta transferencia ya se había registrado; no se duplicó.']);

        return to_route('admin.inventario.movimientos.index', ['articulo' => $articulo->id]);
    }
}
