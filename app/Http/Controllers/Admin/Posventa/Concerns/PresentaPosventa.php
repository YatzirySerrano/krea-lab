<?php

namespace App\Http\Controllers\Admin\Posventa\Concerns;

use App\Actions\Posventa\GestionarDevoluciones;
use App\Models\Cotizacion;
use App\Models\Devolucion;
use App\Models\EventoPosventa;
use App\Models\EvidenciaPosventa;
use App\Models\Garantia;
use App\Models\LineaCotizacion;
use App\Models\LineaDevolucion;
use App\Models\ReclamacionGarantia;
use App\Services\Finanzas\IndicadoresFinancieros;
use App\Support\Decimal;
use App\Support\Formato;
use Illuminate\Database\Eloquent\Model;

/**
 * Serialización compartida de posventa y cotizaciones para el ERP y el portal. `paraCliente` omite notas internas,
 * eventos no visibles, costos y datos de quien operó. Importes en centavos; fechas en la zona comercial.
 */
trait PresentaPosventa
{
    /**
     * @return array<string, mixed>
     */
    protected function devolucionFila(Devolucion $devolucion): array
    {
        return [
            'id' => $devolucion->id,
            'folio' => $devolucion->folio,
            'fecha' => Formato::fechaHora($devolucion->created_at),
            'cliente' => $devolucion->cliente->nombre ?? '—',
            'venta' => $devolucion->venta->folio ?? '—',
            'estado' => $devolucion->estado->value,
            'estado_etiqueta' => $devolucion->estado->etiqueta(),
            'motivo' => $devolucion->motivo->etiqueta(),
            'origen' => $devolucion->origen->etiqueta(),
            'resolucion' => $devolucion->resolucion?->etiqueta(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function devolucionDetalle(Devolucion $devolucion, bool $paraCliente = false): array
    {
        $devolucion->loadMissing(['venta', 'cliente', 'notaCredito', 'reembolso.pagoSalida', 'lineas.lineaVenta']);
        $fin = GestionarDevoluciones::finVentana($devolucion->venta);

        return [
            ...$this->devolucionFila($devolucion),
            'venta_id' => $devolucion->venta_id,
            'cliente_id' => $devolucion->cliente_id,
            'descripcion' => $devolucion->descripcion,
            'resolucion_solicitada' => $devolucion->resolucion_solicitada?->etiqueta(),
            'motivo_rechazo' => $devolucion->motivo_rechazo,
            'motivo_cancelacion' => $devolucion->motivo_cancelacion,
            'fin_ventana' => Formato::fechaHora($fin),
            'nota_credito' => $devolucion->notaCredito === null ? null : [
                'id' => $devolucion->notaCredito->id,
                'folio' => $devolucion->notaCredito->folio,
                'total_centavos' => $devolucion->notaCredito->total_centavos,
            ],
            'reembolso' => $devolucion->reembolso === null ? null : [
                'id' => $devolucion->reembolso->id,
                'monto_centavos' => $devolucion->reembolso->monto_centavos,
                'pago' => $devolucion->reembolso->pagoSalida->folio ?? null,
            ],
            ...($paraCliente ? [] : ['notas_internas' => $devolucion->notas_internas]),
            'lineas' => $devolucion->lineas->map(fn (LineaDevolucion $l): array => [
                'id' => $l->id,
                'linea_venta_id' => $l->linea_venta_id,
                'descripcion' => $l->lineaVenta->descripcion,
                'sku' => $l->lineaVenta->sku,
                'cantidad' => Decimal::normalizar($l->cantidad),
                'cantidad_vendida' => Decimal::normalizar($l->lineaVenta->cantidad),
                'es_personalizado' => $l->es_personalizado,
                'cantidad_recibida' => $l->cantidad_recibida === null ? null : Decimal::normalizar($l->cantidad_recibida),
                'condicion' => $l->condicion?->value,
                'condicion_etiqueta' => $l->condicion?->etiqueta(),
                'notas_inspeccion' => $paraCliente ? null : $l->notas_inspeccion,
                'total_linea_centavos' => $l->lineaVenta->total_centavos,
            ])->values(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function garantiaFila(Garantia $garantia): array
    {
        return [
            'id' => $garantia->id,
            'descripcion' => $garantia->descripcion,
            'cantidad' => Decimal::normalizar($garantia->cantidad),
            'fuente' => $garantia->fuente->etiqueta(),
            'dias_vigencia' => $garantia->dias_vigencia,
            'cobertura' => $garantia->cobertura,
            'inicia' => Formato::fechaHora($garantia->inicia_en),
            'vence' => Formato::fechaHora($garantia->vence_en),
            'vigente' => $garantia->estaVigente(),
            'venta' => $garantia->venta->folio ?? null,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function reclamacionFila(ReclamacionGarantia $reclamacion): array
    {
        return [
            'id' => $reclamacion->id,
            'folio' => $reclamacion->folio,
            'fecha' => Formato::fechaHora($reclamacion->created_at),
            'cliente' => $reclamacion->cliente->nombre ?? '—',
            'producto' => $reclamacion->garantia->descripcion,
            'estado' => $reclamacion->estado->value,
            'estado_etiqueta' => $reclamacion->estado->etiqueta(),
            'origen' => $reclamacion->origen->etiqueta(),
            'resolucion' => $reclamacion->resolucion?->etiqueta(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function reclamacionDetalle(ReclamacionGarantia $reclamacion, bool $paraCliente = false, bool $verCostos = false): array
    {
        $reclamacion->loadMissing(['garantia.venta', 'cliente', 'notaCredito']);

        return [
            ...$this->reclamacionFila($reclamacion),
            'garantia' => $this->garantiaFila($reclamacion->garantia),
            'cantidad' => Decimal::normalizar($reclamacion->cantidad),
            'descripcion_falla' => $reclamacion->descripcion_falla,
            'diagnostico' => $reclamacion->diagnostico,
            'detalle_resolucion' => $reclamacion->detalle_resolucion,
            'motivo_rechazo' => $reclamacion->motivo_rechazo,
            'motivo_cancelacion' => $reclamacion->motivo_cancelacion,
            'venta_id' => $reclamacion->garantia->venta_id,
            'nota_credito' => $reclamacion->notaCredito === null ? null : [
                'id' => $reclamacion->notaCredito->id,
                'folio' => $reclamacion->notaCredito->folio,
                'total_centavos' => $reclamacion->notaCredito->total_centavos,
            ],
            ...(! $paraCliente && $verCostos ? ['costo_centavos' => $reclamacion->costo_centavos] : []),
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    protected function lineaTiempo(Model $entidad, bool $paraCliente = false): array
    {
        return array_values(EventoPosventa::query()
            ->with('usuario:id,name')
            ->where('entidad_type', $entidad->getMorphClass())
            ->where('entidad_id', $entidad->getKey())
            ->when($paraCliente, fn ($q) => $q->where('visible_cliente', true))
            ->orderBy('id')
            ->get()
            ->map(fn (EventoPosventa $e): array => [
                'id' => $e->id,
                'fecha' => Formato::fechaHora($e->ocurrio_en),
                'tipo' => $e->tipo,
                'descripcion' => $e->descripcion,
                'estado_nuevo' => $e->estado_nuevo,
                ...($paraCliente ? [] : ['usuario' => $e->usuario->name ?? null, 'ip' => $e->ip]),
            ])
            ->all());
    }

    /**
     * @param  callable(EvidenciaPosventa): string  $url
     * @return list<array<string, mixed>>
     */
    protected function evidenciasDe(Devolucion|ReclamacionGarantia $registro, callable $url): array
    {
        return array_values($registro->evidencias()->get()->map(fn (EvidenciaPosventa $e): array => [
            'id' => $e->id,
            'nombre' => $e->nombre_original,
            'tamano_bytes' => $e->tamano_bytes,
            'fecha' => Formato::fechaHora($e->created_at),
            'url' => $url($e),
        ])->all());
    }

    /**
     * @return array<string, mixed>
     */
    protected function cotizacionFila(Cotizacion $cotizacion): array
    {
        return [
            'id' => $cotizacion->id,
            'folio' => $cotizacion->folioVersion(),
            'titulo' => $cotizacion->titulo,
            'cliente' => $cotizacion->cliente->nombre ?? '—',
            'estado' => $cotizacion->estadoPresentado(),
            'estado_etiqueta' => $cotizacion->etiquetaEstado(),
            'vigente_hasta' => $cotizacion->vigente_hasta->format('d/m/Y'),
            'fecha' => Formato::fechaHora($cotizacion->created_at),
            'total_centavos' => $cotizacion->total_centavos,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function cotizacionDetalle(Cotizacion $cotizacion, bool $paraCliente = false, bool $verCostos = false, bool $verMargen = false): array
    {
        $cotizacion->loadMissing(['cliente', 'lineas', 'pedido:id,folio']);
        $verCostos = ! $paraCliente && $verCostos;
        $verMargen = ! $paraCliente && $verMargen;

        return [
            ...$this->cotizacionFila($cotizacion),
            'folio_base' => $cotizacion->folio,
            'version' => $cotizacion->version,
            'descripcion' => $cotizacion->descripcion,
            'condiciones' => $cotizacion->condiciones,
            'cliente_datos' => $cotizacion->cliente->only(['id', 'nombre', 'correo', 'telefono', 'rfc', 'razon_social']),
            'importe_bruto_centavos' => $cotizacion->importe_bruto_centavos,
            'descuento_centavos' => $cotizacion->descuento_centavos,
            'subtotal_centavos' => $cotizacion->subtotal_centavos,
            'impuesto_centavos' => $cotizacion->impuesto_centavos,
            'enviada' => Formato::fechaHora($cotizacion->enviada_en),
            'respondida' => Formato::fechaHora($cotizacion->respondida_en),
            'motivo_rechazo' => $cotizacion->motivo_rechazo,
            ...($paraCliente ? [] : [
                'notas_internas' => $cotizacion->notas_internas,
                'correo_envio' => $cotizacion->correo_envio,
                'respuesta_ip' => $cotizacion->respuesta_ip,
                'motivo_cancelacion' => $cotizacion->motivo_cancelacion,
                'pedido' => $cotizacion->pedido?->only(['id', 'folio']),
            ]),
            ...($verCostos ? ['costo_estandar_centavos' => $cotizacion->costo_estandar_centavos] : []),
            ...($verMargen ? ['margen' => $this->margen($cotizacion->subtotal_centavos, $cotizacion->costo_estandar_centavos)] : []),
            'lineas' => $cotizacion->lineas->map(fn (LineaCotizacion $l): array => [
                'id' => $l->id,
                'descripcion' => $l->descripcion,
                'sku' => $l->sku,
                'concepto' => $l->concepto->etiqueta(),
                'cantidad' => Decimal::normalizar($l->cantidad),
                'precio_unitario_centavos' => $l->precio_unitario_centavos,
                'descuento_centavos' => $l->descuento_centavos,
                'subtotal_centavos' => $l->subtotal_centavos,
                'impuesto_centavos' => $l->impuesto_centavos,
                'total_centavos' => $l->total_centavos,
                'personalizacion' => $this->resumenPersonalizacion($l->personalizacion),
                ...($verCostos ? ['costo_centavos' => $l->costo_estandar_centavos, 'fuente_costo' => $l->fuente_costo] : []),
                ...($verMargen ? ['margen' => $this->margen($l->subtotal_centavos, $l->costo_estandar_centavos)] : []),
            ])->values(),
        ];
    }

    private function margen(int $subtotal, ?int $costo): ?string
    {
        return $costo === null ? null : IndicadoresFinancieros::porcentaje(IndicadoresFinancieros::margen($subtotal, $costo));
    }

    /**
     * @param  array<string, mixed>|null  $personalizacion
     * @return list<string>
     */
    private function resumenPersonalizacion(?array $personalizacion): array
    {
        $valores = $personalizacion['valores'] ?? [];

        if (! is_array($valores)) {
            return [];
        }

        $resumen = [];

        foreach ($valores as $valor) {
            if (is_array($valor) && isset($valor['etiqueta']) && is_scalar($valor['etiqueta'])) {
                $texto = $valor['valor'] ?? '';
                $resumen[] = $valor['etiqueta'].': '.(is_scalar($texto) ? (string) $texto : '');
            }
        }

        return $resumen;
    }
}
