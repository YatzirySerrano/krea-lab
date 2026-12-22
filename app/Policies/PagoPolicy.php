<?php

namespace App\Policies;

use App\Enums\DireccionPago;
use App\Enums\EstadoPago;
use App\Enums\TipoPago;
use App\Models\Pago;
use App\Models\User;

class PagoPolicy
{
    public function viewAny(User $actor): bool
    {
        return $actor->can('finanzas.pagos.consultar');
    }

    public function view(User $actor, Pago $pago): bool
    {
        return $actor->can('finanzas.pagos.consultar');
    }

    public function cancelar(User $actor, Pago $pago): bool
    {
        return $pago->estado === EstadoPago::Registrado && $pago->revierte_a_id === null && $actor->can('finanzas.pagos.cancelar');
    }

    public function reembolsar(User $actor, Pago $pago): bool
    {
        return $pago->estado === EstadoPago::Registrado
            && $pago->tipo === TipoPago::CobroCliente
            && $pago->direccion === DireccionPago::Entrada
            && $actor->can('finanzas.reembolsos.autorizar');
    }
}
