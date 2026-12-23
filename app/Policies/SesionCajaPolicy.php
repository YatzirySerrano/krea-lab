<?php

namespace App\Policies;

use App\Models\SesionCaja;
use App\Models\User;

/**
 * Una sesión de caja es del cajero que la abrió: solo él vende y mueve efectivo en ella. Quien consulta cortes ve
 * todas; quien supervisa puede hacer el corte de sesiones ajenas.
 */
class SesionCajaPolicy
{
    public function viewAny(User $actor): bool
    {
        return $actor->can('punto_venta.cortes.consultar') || $actor->can('punto_venta.sesiones.operar');
    }

    public function view(User $actor, SesionCaja $sesion): bool
    {
        return $actor->can('punto_venta.cortes.consultar')
            || ($sesion->usuario_id === $actor->id && ($actor->can('punto_venta.sesiones.operar') || $actor->can('punto_venta.vender')));
    }

    public function create(User $actor): bool
    {
        return $actor->can('punto_venta.sesiones.operar');
    }

    public function vender(User $actor, SesionCaja $sesion): bool
    {
        return $sesion->estaAbierta() && $sesion->usuario_id === $actor->id && $actor->can('punto_venta.vender');
    }

    public function moverEfectivo(User $actor, SesionCaja $sesion): bool
    {
        return $sesion->estaAbierta() && $sesion->usuario_id === $actor->id && $actor->can('punto_venta.efectivo.registrar');
    }

    public function cerrar(User $actor, SesionCaja $sesion): bool
    {
        return $sesion->estaAbierta() && (
            ($sesion->usuario_id === $actor->id && $actor->can('punto_venta.sesiones.operar'))
            || $actor->can('punto_venta.sesiones.supervisar')
        );
    }
}
