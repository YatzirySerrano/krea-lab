<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Reportes\FiltrosReporte;
use App\Services\Reportes\TableroInicio;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Inicio del ERP: indicadores reales según los permisos del usuario. Las cifras se calculan en `TableroInicio`
 * (que consume `IndicadoresFinancieros` e `IndicadoresOperativos`) y llegan como props diferidas.
 */
class PanelController extends Controller
{
    public function __invoke(Request $request, TableroInicio $tablero): Response
    {
        $usuario = $request->user();
        abort_unless($usuario instanceof User, 403);

        $datos = $request->validate([
            'desde' => ['nullable', 'date_format:Y-m-d'],
            'hasta' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:desde'],
        ]);
        $rango = FiltrosReporte::rango($datos['desde'] ?? null, $datos['hasta'] ?? null);

        return Inertia::render('admin/Panel', [
            'rango' => $rango->diasComerciales(),
            'anterior' => TableroInicio::periodoAnterior($rango)->diasComerciales(),
            'secciones' => $tablero->secciones($usuario),
            'ventas' => Inertia::defer(fn (): ?array => $tablero->ventas($rango, $usuario), 'financiero'),
            'finanzas' => Inertia::defer(fn (): ?array => $tablero->finanzas($rango, $usuario), 'financiero'),
            'inventario' => Inertia::defer(fn (): ?array => $tablero->inventario($usuario), 'operativo'),
            'operacion' => Inertia::defer(fn (): ?array => $tablero->operacion($usuario, $rango), 'operativo'),
        ]);
    }
}
