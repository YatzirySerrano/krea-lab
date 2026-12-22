<?php

namespace App\Policies;

use App\Models\Cliente;
use App\Models\User;

class ClientePolicy
{
    public function viewAny(User $actor): bool
    {
        return $actor->can('comercial.clientes.consultar');
    }

    public function view(User $actor, Cliente $cliente): bool
    {
        return $actor->can('comercial.clientes.consultar');
    }

    public function create(User $actor): bool
    {
        return $actor->can('comercial.clientes.crear');
    }

    public function update(User $actor, Cliente $cliente): bool
    {
        return $actor->can('comercial.clientes.editar');
    }
}
