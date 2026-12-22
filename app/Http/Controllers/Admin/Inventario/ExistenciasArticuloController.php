<?php

namespace App\Http\Controllers\Admin\Inventario;

use App\Actions\Inventario\ConsultarArticulos;
use App\Http\Controllers\Controller;
use App\Models\ArticuloInventario;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * Existencias de un artículo por almacén, ubicación y lote (JSON) para elegir el origen de salidas,
 * ajustes y transferencias. No incluye costos.
 */
class ExistenciasArticuloController extends Controller
{
    public function __invoke(Request $request, ArticuloInventario $articulo, ConsultarArticulos $consulta): JsonResponse
    {
        abort_unless(Gate::any([
            'inventario.existencias.consultar',
            'inventario.movimientos.ajustar',
            'inventario.movimientos.transferir',
            'inventario.conteos.gestionar',
        ]), 403);

        $datos = $request->validate(['almacen' => ['nullable', 'integer']]);

        return response()->json([
            'controla_lotes' => $articulo->controla_lotes,
            'existencias' => $consulta->existenciasDetalladas($articulo, isset($datos['almacen']) ? (int) $datos['almacen'] : null),
        ]);
    }
}
