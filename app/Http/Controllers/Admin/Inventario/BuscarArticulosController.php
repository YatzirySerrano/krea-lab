<?php

namespace App\Http\Controllers\Admin\Inventario;

use App\Actions\Inventario\ConsultarArticulos;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * Selector de artículos (JSON) para ajustes, transferencias y órdenes de compra.
 */
class BuscarArticulosController extends Controller
{
    public function __invoke(Request $request, ConsultarArticulos $consulta): JsonResponse
    {
        abort_unless(Gate::any([
            'inventario.existencias.consultar',
            'inventario.movimientos.ajustar',
            'inventario.movimientos.transferir',
            'compras.ordenes.gestionar',
        ]), 403);

        $datos = $request->validate([
            'buscar' => ['nullable', 'string', 'max:100'],
            'almacen' => ['nullable', 'integer'],
            'proveedor' => ['nullable', 'integer'],
        ]);

        return response()->json([
            'articulos' => $consulta->buscar(
                (string) ($datos['buscar'] ?? ''),
                $request->user(),
                isset($datos['almacen']) ? (int) $datos['almacen'] : null,
                isset($datos['proveedor']) ? (int) $datos['proveedor'] : null,
            ),
        ]);
    }
}
