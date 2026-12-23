<?php

namespace App\Policies;

use App\Enums\EstadoDevolucion;
use App\Models\Cliente;
use App\Models\Devolucion;
use App\Models\User;

/**
 * Autorización de devoluciones: permiso del catálogo + estado. `verComoCliente` y `cancelarComoCliente` son las
 * habilidades del portal (solo devoluciones del cliente ligado al usuario).
 */
class DevolucionPolicy
{
    public function viewAny(User $actor): bool
    {
        return $actor->can('posventa.devoluciones.consultar');
    }

    public function view(User $actor, Devolucion $devolucion): bool
    {
        return $actor->can('posventa.devoluciones.consultar');
    }

    public function create(User $actor): bool
    {
        return $actor->can('posventa.devoluciones.crear');
    }

    public function adjuntarEvidencia(User $actor, Devolucion $devolucion): bool
    {
        return ! $devolucion->estado->esFinal() && $actor->can('posventa.devoluciones.crear');
    }

    public function autorizar(User $actor, Devolucion $devolucion): bool
    {
        return $devolucion->estado === EstadoDevolucion::Solicitada && $actor->can('posventa.devoluciones.autorizar');
    }

    public function recibir(User $actor, Devolucion $devolucion): bool
    {
        return $devolucion->estado === EstadoDevolucion::Aprobada && $actor->can('posventa.devoluciones.recibir');
    }

    public function resolver(User $actor, Devolucion $devolucion): bool
    {
        return $devolucion->estado === EstadoDevolucion::Recibida && $actor->can('posventa.devoluciones.resolver');
    }

    public function cancelar(User $actor, Devolucion $devolucion): bool
    {
        return $devolucion->estado->puedeTransicionarA(EstadoDevolucion::Cancelada) && $actor->can('posventa.devoluciones.cancelar');
    }

    public function verComoCliente(User $actor, Devolucion $devolucion): bool
    {
        return Cliente::query()->whereKey($devolucion->cliente_id)->where('usuario_id', $actor->id)->exists();
    }

    public function cancelarComoCliente(User $actor, Devolucion $devolucion): bool
    {
        return $devolucion->estado === EstadoDevolucion::Solicitada && $this->verComoCliente($actor, $devolucion);
    }
}
