<?php

namespace App\Policies;

use App\Actions\Comercial\GestionarPedidos;
use App\Enums\EstadoEntregaPedido;
use App\Enums\EstadoFabricacionPedido;
use App\Enums\EstadoPedido;
use App\Models\Pedido;
use App\Models\User;

/**
 * Autorización de pedidos: permiso del catálogo + estado del pedido. Ocultar botones en Vue no sustituye esto.
 */
class PedidoPolicy
{
    public function viewAny(User $actor): bool
    {
        return $actor->can('comercial.pedidos.consultar');
    }

    public function view(User $actor, Pedido $pedido): bool
    {
        return $actor->can('comercial.pedidos.consultar');
    }

    public function create(User $actor): bool
    {
        return $actor->can('comercial.pedidos.crear');
    }

    public function update(User $actor, Pedido $pedido): bool
    {
        return $pedido->estado === EstadoPedido::Borrador && ! GestionarPedidos::esDeCheckout($pedido) && $actor->can('comercial.pedidos.editar');
    }

    public function confirmar(User $actor, Pedido $pedido): bool
    {
        return $pedido->estado === EstadoPedido::Borrador && $actor->can('comercial.pedidos.confirmar');
    }

    public function cancelar(User $actor, Pedido $pedido): bool
    {
        return $pedido->estado->puedeTransicionarA(EstadoPedido::Cancelado)
            && $pedido->estado_entrega === EstadoEntregaPedido::Pendiente
            && $actor->can('comercial.pedidos.cancelar');
    }

    public function entregar(User $actor, Pedido $pedido): bool
    {
        return $pedido->estado === EstadoPedido::Confirmado && $actor->can('comercial.pedidos.entregar');
    }

    public function cambiarFabricacion(User $actor, Pedido $pedido): bool
    {
        return $pedido->estado === EstadoPedido::Confirmado
            && ! $pedido->estado_fabricacion->esFinal()
            && $pedido->estado_fabricacion !== EstadoFabricacionPedido::NoRequiere
            && $actor->can('comercial.pedidos.editar');
    }

    public function registrarCobro(User $actor, Pedido $pedido): bool
    {
        return $pedido->estado !== EstadoPedido::Borrador && $actor->can('finanzas.pagos.registrar');
    }
}
