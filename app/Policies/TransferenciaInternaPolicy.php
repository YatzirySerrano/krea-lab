<?php

namespace App\Policies;

use App\Enums\EstadoTransferencia;
use App\Models\TransferenciaInterna;
use App\Models\User;

class TransferenciaInternaPolicy
{
    public function viewAny(User $actor): bool
    {
        return $actor->can('finanzas.cuentas.consultar');
    }

    public function create(User $actor): bool
    {
        return $actor->can('finanzas.transferencias.registrar');
    }

    public function cancelar(User $actor, TransferenciaInterna $transferencia): bool
    {
        return $transferencia->estado === EstadoTransferencia::Procesada
            && $transferencia->revierte_a_id === null
            && $actor->can('finanzas.transferencias.cancelar');
    }
}
