<?php

namespace App\Policies;

use App\Enums\EstadoCotizacion;
use App\Models\Cliente;
use App\Models\Cotizacion;
use App\Models\User;

/**
 * Autorización de cotizaciones: permiso del catálogo + estado; `verComoCliente`/`responderComoCliente` para el portal.
 */
class CotizacionPolicy
{
    public function viewAny(User $actor): bool
    {
        return $actor->can('comercial.cotizaciones.consultar');
    }

    public function view(User $actor, Cotizacion $cotizacion): bool
    {
        return $actor->can('comercial.cotizaciones.consultar');
    }

    public function create(User $actor): bool
    {
        return $actor->can('comercial.cotizaciones.crear');
    }

    public function update(User $actor, Cotizacion $cotizacion): bool
    {
        return $cotizacion->estado === EstadoCotizacion::Borrador && $actor->can('comercial.cotizaciones.crear');
    }

    public function versionar(User $actor, Cotizacion $cotizacion): bool
    {
        return in_array($cotizacion->estado, [EstadoCotizacion::Enviada, EstadoCotizacion::Rechazada, EstadoCotizacion::Reemplazada], true)
            && $actor->can('comercial.cotizaciones.crear');
    }

    public function enviar(User $actor, Cotizacion $cotizacion): bool
    {
        return $cotizacion->estado === EstadoCotizacion::Borrador && $actor->can('comercial.cotizaciones.enviar');
    }

    public function cancelar(User $actor, Cotizacion $cotizacion): bool
    {
        return $cotizacion->estado->puedeTransicionarA(EstadoCotizacion::Cancelada) && $actor->can('comercial.cotizaciones.crear');
    }

    public function convertir(User $actor, Cotizacion $cotizacion): bool
    {
        return $cotizacion->estado === EstadoCotizacion::Aceptada && $actor->can('comercial.cotizaciones.convertir');
    }

    /**
     * El portal solo muestra versiones ya enviadas al cliente (nunca borradores ni notas internas).
     */
    public function verComoCliente(User $actor, Cotizacion $cotizacion): bool
    {
        return $cotizacion->estado !== EstadoCotizacion::Borrador
            && $cotizacion->enviada_en !== null
            && Cliente::query()->whereKey($cotizacion->cliente_id)->where('usuario_id', $actor->id)->exists();
    }

    public function responderComoCliente(User $actor, Cotizacion $cotizacion): bool
    {
        return $cotizacion->estado === EstadoCotizacion::Enviada && ! $cotizacion->estaVencida() && $this->verComoCliente($actor, $cotizacion);
    }
}
