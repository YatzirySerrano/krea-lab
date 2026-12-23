<?php

namespace App\Policies;

use App\Enums\EstadoVentaMostrador;
use App\Models\User;
use App\Models\VentaSesionCaja;

/**
 * Tickets de mostrador: los ve el cajero de la sesión o quien consulta cortes. Cancelar es sensible y solo procede
 * en una sesión abierta (la regla del día la valida la Action).
 */
class VentaSesionCajaPolicy
{
    public function view(User $actor, VentaSesionCaja $venta): bool
    {
        $venta->loadMissing('sesion');

        return $actor->can('punto_venta.cortes.consultar')
            || ($venta->sesion->usuario_id === $actor->id && $actor->can('punto_venta.vender'));
    }

    public function cancelar(User $actor, VentaSesionCaja $venta): bool
    {
        $venta->loadMissing('sesion');

        return $venta->estado === EstadoVentaMostrador::Registrada
            && $venta->sesion->estaAbierta()
            && $actor->can('punto_venta.ventas.cancelar')
            && $this->view($actor, $venta);
    }
}
