<?php

namespace App\Http\Controllers\Admin\Comercial;

use App\Actions\Comercial\CrearNotaCredito;
use App\Enums\MotivoNotaCredito;
use App\Enums\TipoMovimientoInventario;
use App\Http\Controllers\Admin\Finanzas\Concerns\PresentaRegistros;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Comercial\CrearNotaCreditoRequest;
use App\Models\DocumentoSaldo;
use App\Models\LineaVenta;
use App\Models\MovimientoInventario;
use App\Models\NotaCredito;
use App\Models\User;
use App\Models\Venta;
use App\Services\Configuracion\ServicioConfiguracion;
use App\Services\Finanzas\IndicadoresFinancieros;
use App\Services\Finanzas\RangoComercial;
use App\Support\Decimal;
use App\Support\Formato;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Ventas reconocidas (solo lectura: una venta nunca se edita) y su comprobante interno no fiscal. El costo real
 * (salida de inventario) y el margen solo viajan con `comercial.costos.consultar` / `comercial.margenes.consultar`.
 */
class VentaController extends Controller
{
    use PresentaRegistros;

    public const string LEYENDA_NO_CFDI = 'Este documento no es un comprobante fiscal digital (CFDI).';

    public function index(Request $request): Response
    {
        Gate::authorize('viewAny', Venta::class);
        $filtros = $request->validate([
            'buscar' => ['nullable', 'string', 'max:80'],
            'desde' => ['nullable', 'date_format:Y-m-d'],
            'hasta' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:desde'],
        ]);
        $rango = isset($filtros['desde']) || isset($filtros['hasta'])
            ? RangoComercial::dias($filtros['desde'] ?? '2000-01-01', $filtros['hasta'] ?? $this->hoyComercial())
            : null;

        $ventas = Venta::query()
            ->with(['cliente:id,nombre', 'pedido:id,folio'])
            ->withCount('notasCredito')
            ->when($filtros['buscar'] ?? null, fn (Builder $q, string $buscar) => $q->where(fn (Builder $q) => $q
                ->where('folio', 'like', '%'.mb_strtoupper($buscar).'%')
                ->orWhereHas('cliente', fn (Builder $q) => $q->where('nombre', 'like', "%{$buscar}%"))))
            ->when($rango, fn (Builder $q, RangoComercial $r) => $q->where('reconocida_en', '>=', $r->desde)->where('reconocida_en', '<', $r->hasta))
            ->orderByDesc('reconocida_en')
            ->orderByDesc('id')
            ->paginate(25)
            ->withQueryString()
            ->through(fn (Venta $v): array => [
                'id' => $v->id,
                'folio' => $v->folio,
                'fecha' => Formato::fechaHora($v->reconocida_en),
                'cliente' => $v->cliente->nombre ?? 'Público en general',
                'pedido' => $v->pedido?->folio,
                'canal' => $v->canal->etiqueta(),
                'subtotal_centavos' => $v->subtotal_centavos,
                'total_centavos' => $v->total_centavos,
                'notas_credito' => (int) $v->getAttribute('notas_credito_count'),
            ]);

        return Inertia::render('admin/comercial/ventas/Index', [
            'ventas' => $ventas,
            'filtros' => ['buscar' => $filtros['buscar'] ?? '', 'desde' => $filtros['desde'] ?? '', 'hasta' => $filtros['hasta'] ?? ''],
        ]);
    }

    public function show(Request $request, Venta $venta): Response
    {
        Gate::authorize('view', $venta);
        /** @var User $usuario */
        $usuario = $request->user();

        return Inertia::render('admin/comercial/ventas/Detalle', [
            ...$this->datosComprobante($venta, $usuario),
            'documento' => ($documento = DocumentoSaldo::query()->where('origen_type', $venta->getMorphClass())->where('origen_id', $venta->id)->first()) ? $this->documentoFila($documento) : null,
            'notas' => $venta->notasCredito()->orderBy('id')->get()->map(fn (NotaCredito $n): array => [
                'id' => $n->id,
                'folio' => $n->folio,
                'fecha' => Formato::fechaHora($n->fecha),
                'motivo' => $n->motivo->etiqueta(),
                'total_centavos' => $n->total_centavos,
            ]),
            'motivos' => MotivoNotaCredito::opciones(),
            'permisos' => ['nota_credito' => $usuario->can('crearNotaCredito', $venta)],
        ]);
    }

    public function comprobante(Request $request, Venta $venta): Response
    {
        Gate::authorize('view', $venta);
        /** @var User $usuario */
        $usuario = $request->user();

        return Inertia::render('admin/comercial/ventas/Comprobante', $this->datosComprobante($venta, $usuario, comprobante: true));
    }

    public function notaCredito(CrearNotaCreditoRequest $request, Venta $venta, CrearNotaCredito $notas): RedirectResponse
    {
        /** @var User $usuario */
        $usuario = $request->user();
        $nota = $notas->ejecutar($venta, $request->motivo(), $request->lineas(), $usuario, $request->string('clave_idempotencia')->toString(), $request->string('descripcion')->toString());
        Inertia::flash('toast', ['type' => 'success', 'message' => "Nota de crédito {$nota->folio} registrada."]);

        return to_route('admin.comercial.notas-credito.show', $nota);
    }

    /**
     * @return array<string, mixed>
     */
    private function datosComprobante(Venta $venta, User $usuario, bool $comprobante = false): array
    {
        $venta->load(['cliente', 'pedido:id,folio', 'lineas']);
        $verCostos = ! $comprobante && $usuario->can('comercial.costos.consultar');
        $verMargen = ! $comprobante && $usuario->can('comercial.margenes.consultar');
        $costos = $verCostos || $verMargen ? $this->costosReales($venta) : [];

        return [
            'venta' => [
                'id' => $venta->id,
                'folio' => $venta->folio,
                'fecha' => Formato::fechaHora($venta->reconocida_en),
                'cliente' => $venta->cliente?->only(['id', 'nombre', 'rfc', 'razon_social', 'correo']),
                'pedido' => $venta->pedido?->only(['id', 'folio']),
                'canal' => $venta->canal->etiqueta(),
                'importe_bruto_centavos' => $venta->importe_bruto_centavos,
                'descuento_centavos' => $venta->descuento_centavos,
                'subtotal_centavos' => $venta->subtotal_centavos,
                'impuesto_centavos' => $venta->impuesto_centavos,
                'total_centavos' => $venta->total_centavos,
            ],
            'lineas' => $venta->lineas->map(function (LineaVenta $l) use ($verCostos, $verMargen, $costos): array {
                $costo = $costos[$l->id] ?? null;

                return [
                    'id' => $l->id,
                    'descripcion' => $l->descripcion,
                    'sku' => $l->sku,
                    'cantidad' => Decimal::normalizar($l->cantidad),
                    'precio_unitario_centavos' => $l->precio_unitario_centavos,
                    'tasa_impuesto' => Decimal::normalizar($l->tasa_impuesto, Decimal::ESCALA_COSTO),
                    'descuento_centavos' => $l->descuento_centavos,
                    'subtotal_centavos' => $l->subtotal_centavos,
                    'impuesto_centavos' => $l->impuesto_centavos,
                    'total_centavos' => $l->total_centavos,
                    ...($verCostos ? ['costo_centavos' => $costo] : []),
                    ...($verMargen ? ['margen' => $costo === null ? null : IndicadoresFinancieros::porcentaje(IndicadoresFinancieros::margen($l->subtotal_centavos, $costo))] : []),
                ];
            }),
            'emisor' => array_intersect_key(app(ServicioConfiguracion::class)->grupo('empresa'), array_flip(['nombre_comercial', 'razon_social', 'rfc', 'domicilio_fiscal', 'telefono', 'correo_contacto'])),
            'leyenda' => self::LEYENDA_NO_CFDI,
            'verCostos' => $verCostos,
            'verMargen' => $verMargen,
        ];
    }

    /**
     * Costo real de cada línea: −costo de su salida de inventario `venta:{id}:linea:{linea}` (o la suma de las de
     * sus componentes `…:componente:{id}` cuando la línea es un paquete).
     *
     * @return array<int, int>
     */
    private function costosReales(Venta $venta): array
    {
        $costos = [];
        $movimientos = MovimientoInventario::query()
            ->where('tipo', TipoMovimientoInventario::SalidaVenta)
            ->where('clave_idempotencia', 'like', "venta:{$venta->id}:linea:%")
            ->get(['clave_idempotencia', 'costo_total_centavos']);

        foreach ($movimientos as $movimiento) {
            if (preg_match('/^venta:\d+:linea:(\d+)(?::componente:\d+)?$/', (string) $movimiento->clave_idempotencia, $coincidencia) === 1) {
                $costos[(int) $coincidencia[1]] = ($costos[(int) $coincidencia[1]] ?? 0) - $movimiento->costo_total_centavos;
            }
        }

        return $costos;
    }
}
