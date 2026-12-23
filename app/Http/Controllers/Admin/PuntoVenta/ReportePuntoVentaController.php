<?php

namespace App\Http\Controllers\Admin\PuntoVenta;

use App\Http\Controllers\Controller;
use App\Models\Caja;
use App\Models\User;
use App\Services\Finanzas\RangoComercial;
use App\Services\PuntoVenta\ReporteVentasMostrador;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Reporte de ventas de mostrador por sesión, cajero y forma de pago en un rango de días comerciales.
 */
class ReportePuntoVentaController extends Controller
{
    public function __invoke(Request $request, ReporteVentasMostrador $reporte): Response
    {
        Gate::authorize('punto_venta.cortes.consultar');
        $hoy = RangoComercial::diaComercial(CarbonImmutable::now());
        $filtros = $request->validate([
            'desde' => ['nullable', 'date_format:Y-m-d'],
            'hasta' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:desde'],
            'caja_id' => ['nullable', 'integer'],
            'usuario_id' => ['nullable', 'integer'],
        ]);
        $desde = $filtros['desde'] ?? $hoy;
        $hasta = $filtros['hasta'] ?? $hoy;

        return Inertia::render('admin/punto-venta/Reporte', [
            'reporte' => $reporte->resumen(
                RangoComercial::dias($desde, $hasta),
                isset($filtros['caja_id']) ? (int) $filtros['caja_id'] : null,
                isset($filtros['usuario_id']) ? (int) $filtros['usuario_id'] : null,
            ),
            'filtros' => ['desde' => $desde, 'hasta' => $hasta, 'caja_id' => (string) ($filtros['caja_id'] ?? ''), 'usuario_id' => (string) ($filtros['usuario_id'] ?? '')],
            'cajas' => Caja::query()->orderBy('nombre')->get(['id', 'nombre'])->map(fn (Caja $c): array => ['valor' => (string) $c->id, 'etiqueta' => $c->nombre]),
            'cajeros' => User::query()->whereIn('id', fn ($q) => $q->select('usuario_id')->from('sesiones_caja'))->orderBy('name')->get(['id', 'name'])
                ->map(fn (User $u): array => ['valor' => (string) $u->id, 'etiqueta' => $u->name]),
        ]);
    }
}
