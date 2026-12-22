<?php

namespace App\Actions\Comercial;

use App\Enums\DireccionPago;
use App\Enums\EstadoPagoPedido;
use App\Enums\EstadoPedido;
use App\Enums\EstadoReembolso;
use App\Enums\TipoPago;
use App\Models\NotaCredito;
use App\Models\Pago;
use App\Models\Pedido;
use App\Models\Reembolso;
use App\Models\User;
use App\Models\Venta;

/**
 * Deriva la dimensión de pago del pedido de sus cobros netos (cobros − reversas − reembolsos) y la valida con la
 * máquina de estados de `EstadoPagoPedido`. Registra un evento cuando cambia.
 */
class ActualizarEstadoPagoPedido
{
    public function __construct(private readonly RegistrarEventoPedido $eventos) {}

    public function ejecutar(Pedido $pedido, ?User $usuario = null): Pedido
    {
        $cobros = Pago::query()->where('pedido_id', $pedido->id)->where('tipo', TipoPago::CobroCliente)->get(['id', 'direccion', 'monto_centavos', 'saldo_no_aplicado_centavos']);
        $cobrado = $cobros->sum(fn (Pago $pago): int => $pago->direccion === DireccionPago::Entrada ? $pago->monto_centavos : -$pago->monto_centavos);
        $saldoAFavor = (int) $cobros->sum('saldo_no_aplicado_centavos');
        $reembolsado = (int) Reembolso::query()
            ->whereIn('pago_origen_id', $cobros->pluck('id'))
            ->where('estado', EstadoReembolso::Procesado)
            ->sum('monto_centavos');
        $neto = $cobrado - $reembolsado;
        // Las notas de crédito reducen lo que el cliente debe del pedido.
        $notas = (int) NotaCredito::query()->whereIn('venta_id', Venta::query()->where('pedido_id', $pedido->id)->select('id'))->sum('total_centavos');
        $porPagar = $pedido->total_centavos - $notas;

        $nuevo = match (true) {
            $pedido->estado === EstadoPedido::Cancelado && $saldoAFavor > 0 => EstadoPagoPedido::SaldoAFavor,
            $pedido->estado === EstadoPedido::Cancelado && $reembolsado > 0 => EstadoPagoPedido::Reembolsado,
            $pedido->estado === EstadoPedido::Cancelado => $pedido->estado_pago,
            $porPagar <= 0 && $reembolsado > 0 && $neto <= 0 => EstadoPagoPedido::Reembolsado,
            $porPagar > 0 && $neto >= $porPagar => EstadoPagoPedido::Pagado,
            $neto > 0 => EstadoPagoPedido::Anticipo,
            default => EstadoPagoPedido::Pendiente,
        };

        $anterior = $pedido->estado_pago;

        if ($nuevo !== $anterior) {
            $anterior->asegurarTransicionA($nuevo, 'estado_pago');
            $pedido->forceFill(['estado_pago' => $nuevo])->save();
            $this->eventos->ejecutar(
                $pedido, 'estado_pago', "Pago: {$nuevo->etiqueta()}", $usuario, 'pago', $anterior->value, $nuevo->value,
                ['cobrado_neto_centavos' => $neto],
            );
        }

        return $pedido;
    }
}
