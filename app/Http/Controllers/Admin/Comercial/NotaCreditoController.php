<?php

namespace App\Http\Controllers\Admin\Comercial;

use App\Http\Controllers\Controller;
use App\Models\LineaNotaCredito;
use App\Models\NotaCredito;
use App\Models\Reembolso;
use App\Services\Configuracion\ServicioConfiguracion;
use App\Support\Decimal;
use App\Support\Formato;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Notas de crédito internas (no fiscales). Su comprobante lleva la leyenda de no-CFDI.
 */
class NotaCreditoController extends Controller
{
    public function index(Request $request): Response
    {
        Gate::authorize('comercial.notas_credito.consultar');
        $filtros = $request->validate(['buscar' => ['nullable', 'string', 'max:80']]);

        $notas = NotaCredito::query()
            ->with(['venta:id,folio', 'cliente:id,nombre'])
            ->when($filtros['buscar'] ?? null, fn (Builder $q, string $buscar) => $q->where('folio', 'like', '%'.mb_strtoupper($buscar).'%'))
            ->orderByDesc('id')
            ->paginate(25)
            ->withQueryString()
            ->through(fn (NotaCredito $n): array => [
                'id' => $n->id,
                'folio' => $n->folio,
                'fecha' => Formato::fechaHora($n->fecha),
                'venta' => $n->venta->folio ?? '—',
                'venta_id' => $n->venta_id,
                'cliente' => $n->cliente->nombre ?? 'Público en general',
                'motivo' => $n->motivo->etiqueta(),
                'total_centavos' => $n->total_centavos,
            ]);

        return Inertia::render('admin/comercial/notas-credito/Index', ['notas' => $notas, 'filtros' => ['buscar' => $filtros['buscar'] ?? '']]);
    }

    public function show(NotaCredito $nota, ServicioConfiguracion $configuracion): Response
    {
        Gate::authorize('comercial.notas_credito.consultar');
        $nota->load(['venta:id,folio,pedido_id', 'cliente', 'lineas.lineaVenta', 'reembolsos.pagoSalida:id,folio']);

        return Inertia::render('admin/comercial/notas-credito/Comprobante', [
            'nota' => [
                'id' => $nota->id,
                'folio' => $nota->folio,
                'fecha' => Formato::fechaHora($nota->fecha),
                'motivo' => $nota->motivo->etiqueta(),
                'descripcion' => $nota->descripcion,
                'venta' => ['id' => $nota->venta_id, 'folio' => $nota->venta->folio ?? '—'],
                'cliente' => $nota->cliente?->only(['nombre', 'rfc', 'razon_social']),
                'subtotal_centavos' => $nota->subtotal_centavos,
                'impuesto_centavos' => $nota->impuesto_centavos,
                'total_centavos' => $nota->total_centavos,
            ],
            'lineas' => $nota->lineas->map(fn (LineaNotaCredito $l): array => [
                'id' => $l->id,
                'descripcion' => $l->lineaVenta->descripcion ?? '—',
                'cantidad' => Decimal::normalizar($l->cantidad),
                'subtotal_centavos' => $l->subtotal_centavos,
                'impuesto_centavos' => $l->impuesto_centavos,
                'total_centavos' => $l->total_centavos,
                'reingresa_inventario' => $l->reingresa_inventario,
                'revendible' => $l->revendible,
            ]),
            'reembolsos' => $nota->reembolsos->map(fn (Reembolso $r): array => ['id' => $r->id, 'pago' => $r->pagoSalida->folio ?? '—', 'monto_centavos' => $r->monto_centavos]),
            'emisor' => array_intersect_key($configuracion->grupo('empresa'), array_flip(['nombre_comercial', 'razon_social', 'rfc', 'domicilio_fiscal', 'telefono', 'correo_contacto'])),
            'leyenda' => VentaController::LEYENDA_NO_CFDI,
        ]);
    }
}
