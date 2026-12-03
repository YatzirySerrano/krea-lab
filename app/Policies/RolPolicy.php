<?php

namespace App\Policies;

use App\Models\Rol;
use App\Models\User;

class RolPolicy
{
    public function viewAny(User $actor): bool
    {
        return $actor->can('seguridad.roles.consultar');
    }

    public function view(User $actor, Rol $rol): bool
    {
        return $actor->can('seguridad.roles.consultar');
    }

    public function create(User $actor): bool
    {
        return $actor->can('seguridad.roles.crear');
    }

    public function update(User $actor, Rol $rol): bool
    {
        return ! $rol->es_sistema && $actor->can('seguridad.roles.editar');
    }

    public function delete(User $actor, Rol $rol): bool
    {
        return ! $rol->es_sistema && $actor->can('seguridad.roles.eliminar');
    }
}
