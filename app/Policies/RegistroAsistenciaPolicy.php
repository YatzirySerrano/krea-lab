<?php

namespace App\Policies;

use App\Models\RegistroAsistencia;
use App\Models\User;

class RegistroAsistenciaPolicy
{
    public function viewAny(User $actor): bool
    {
        return $actor->can('personal.asistencia.consultar');
    }

    public function create(User $actor): bool
    {
        return $actor->can('personal.asistencia.registrar');
    }

    public function update(User $actor, RegistroAsistencia $registro): bool
    {
        return $actor->can('personal.asistencia.registrar');
    }
}
