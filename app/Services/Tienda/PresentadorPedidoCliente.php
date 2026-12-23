<?php

namespace App\Services\Tienda;

use App\Enums\EstadoIntentoPago;
use App\Enums\MetodoIntentoPago;
use App\Models\Envio;
use App\Models\EventoPedido;
use App\Models\IntentoPago;
use App\Models\LineaPedido;
use App\Models\Pedido;
use App\Support\Formato;

/**
 * Presentación de pedidos para el cliente (portal y páginas de pago). Nunca expone costos, márgenes, notas internas,
 * usuarios del ERP ni datos técnicos de la pasarela (solo la referencia que el cliente necesita para pagar).
 */
class PresentadorPedidoCliente
{
    /**
     * @return array<string, mixed>
     */
    public function resumen(Pedido $pedido): array
    {
        return [
            'id' => $pedido->id,
            'folio' => $pedido->folio,
            'fecha' => Formato::fechaHora($pedido->created_at),
            'estado' => ['valor' => $pedido->estado->value, 'etiqueta' => $pedido->estado->etiqueta()],
            'estadoPago' => ['valor' => $pedido->estado_pago->value, 'etiqueta' => $pedido->estado_pago->etiqueta()],
            'estadoFabricacion' => ['valor' => $pedido->estado_fabricacion->value, 'etiqueta' => $pedido->estado_fabricacion->etiqueta()],
            'estadoEntrega' => ['valor' => $pedido->estado_entrega->value, 'etiqueta' => $pedido->estado_entrega->etiqueta()],
            'envio' => $this->envio($pedido->relationLoaded('envio') ? $pedido->envio : $pedido->envio()->first()),
            'totalCentavos' => $pedido->total_centavos,
            'url' => route('cuenta.pedidos.show', $pedido->id),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function detalle(Pedido $pedido): array
    {
        $pedido->loadMissing(['lineas' => fn ($q) => $q->orderBy('orden')->orderBy('id'), 'envio', 'intentosPago', 'eventos']);

        return [
            ...$this->resumen($pedido),
            'lineas' => array_values($pedido->lineas->map(fn (LineaPedido $linea): array => [
                'id' => $linea->id,
                'concepto' => $linea->concepto->value,
                'descripcion' => $linea->descripcion,
                'sku' => $linea->sku,
                'cantidad' => rtrim(rtrim($linea->cantidad, '0'), '.'),
                'precioCentavos' => $linea->precio_lista_centavos,
                'totalCentavos' => $linea->total_centavos,
                'personalizacion' => array_values(array_map(
                    fn (array $valor): array => ['etiqueta' => (string) $valor['etiqueta'], 'valor' => (string) $valor['valor']],
                    is_array($linea->personalizacion['valores'] ?? null) ? $linea->personalizacion['valores'] : [],
                )),
            ])->all()),
            'subtotalCentavos' => $pedido->subtotal_centavos,
            'impuestoCentavos' => $pedido->impuesto_centavos,
            'descuentoCentavos' => $pedido->descuento_centavos,
            'direccion' => $pedido->direccion_entrega,
            'contacto' => $pedido->contacto,
            'notas' => $pedido->notas,
            'pagos' => array_values($pedido->intentosPago->sortByDesc('id')->map(fn (IntentoPago $intento): array => $this->intento($intento, $pedido))->all()),
            'historial' => array_values($pedido->eventos->whereIn('tipo', ['creado', 'estado', 'estado_pago', 'envio', 'entrega', 'cobro'])->sortByDesc('ocurrio_en')->map(fn (EventoPedido $evento): array => [
                'id' => $evento->id,
                'descripcion' => $evento->descripcion,
                'fecha' => Formato::fechaHora($evento->ocurrio_en),
            ])->all()),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function intento(IntentoPago $intento, ?Pedido $pedido = null): array
    {
        $referencia = $intento->estado === EstadoIntentoPago::Pendiente && $intento->metodo !== MetodoIntentoPago::Tarjeta ? $intento->referencia_pago : null;

        return [
            'id' => $intento->id,
            'metodo' => ['valor' => $intento->metodo->value, 'etiqueta' => $intento->metodo->etiqueta()],
            'estado' => ['valor' => $intento->estado->value, 'etiqueta' => $intento->estado->etiqueta()],
            'montoCentavos' => $intento->monto_centavos,
            'fecha' => Formato::fechaHora($intento->created_at),
            'confirmadoEn' => Formato::fechaHora($intento->confirmado_en),
            'venceEn' => $referencia !== null ? Formato::fechaHora($intento->vence_en) : null,
            'referencia' => $referencia,
            'simulado' => $intento->pasarela->value === 'simulador',
            'pedidoFolio' => $pedido?->folio,
            'url' => route('tienda.pagos.resultado', ['pedido' => $intento->pedido_id, 'intento' => $intento->id]),
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    public function envio(?Envio $envio): ?array
    {
        if ($envio === null) {
            return null;
        }

        return [
            'metodo' => $envio->nombre_metodo,
            'tipo' => $envio->tipo->value,
            'costoCentavos' => $envio->costo_centavos,
            'gratis' => $envio->envio_gratis,
            'estado' => ['valor' => $envio->estado->value, 'etiqueta' => $envio->estado->etiqueta()],
            'paqueteria' => $envio->paqueteria,
            'numeroGuia' => $envio->numero_guia,
            'urlRastreo' => $envio->url_rastreo,
            'diasEntregaMinimo' => $envio->dias_entrega_minimo,
            'diasEntregaMaximo' => $envio->dias_entrega_maximo,
            'enviadoEn' => Formato::fechaHora($envio->enviado_en),
            'entregadoEn' => Formato::fechaHora($envio->entregado_en),
        ];
    }
}
