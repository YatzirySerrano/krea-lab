<?php

namespace App\Policies;

use App\Models\User;
use App\Models\Venta;

class VentaPolicy
{
    public function viewAny(User $actor): bool
    {
        return $actor->can('comercial.ventas.consultar');
    }

    public function view(User $actor, Venta $venta): bool
    {
        return $actor->can('comercial.ventas.consultar');
    }

    public function crearNotaCredito(User $actor, Venta $venta): bool
    {
        return $actor->can('comercial.notas_credito.crear');
    }
}
