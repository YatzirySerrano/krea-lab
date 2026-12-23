<?php

namespace App\Policies;

use App\Models\Caja;
use App\Models\User;

class CajaPolicy
{
    public function viewAny(User $actor): bool
    {
        return $actor->can('punto_venta.cajas.administrar') || $actor->can('punto_venta.cortes.consultar') || $actor->can('punto_venta.sesiones.operar');
    }

    public function create(User $actor): bool
    {
        return $actor->can('punto_venta.cajas.administrar');
    }

    public function update(User $actor, Caja $caja): bool
    {
        return $actor->can('punto_venta.cajas.administrar');
    }
}
