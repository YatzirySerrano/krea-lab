<?php

namespace App\Policies;

use App\Models\Promocion;
use App\Models\User;

class PromocionPolicy
{
    public function viewAny(User $actor): bool
    {
        return $actor->can('punto_venta.promociones.gestionar');
    }

    public function create(User $actor): bool
    {
        return $actor->can('punto_venta.promociones.gestionar');
    }

    public function update(User $actor, Promocion $promocion): bool
    {
        return $actor->can('punto_venta.promociones.gestionar');
    }
}
