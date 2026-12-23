<?php

namespace App\Policies;

use App\Actions\Personal\VinculoUsuarioEmpleado;
use App\Enums\EstadoSolicitudAusencia;
use App\Models\SolicitudAusencia;
use App\Models\User;

/**
 * Flujo de ausencias: solicitada → aprobada | rechazada | cancelada.
 * Nadie aprueba ni rechaza una solicitud propia (empleado ligado a su cuenta).
 */
class SolicitudAusenciaPolicy
{
    public function viewAny(User $actor): bool
    {
        return $actor->can('personal.ausencias.consultar');
    }

    public function create(User $actor): bool
    {
        return $actor->can('personal.ausencias.solicitar');
    }

    public function aprobar(User $actor, SolicitudAusencia $solicitud): bool
    {
        return $this->puedeResolver($actor, $solicitud);
    }

    public function rechazar(User $actor, SolicitudAusencia $solicitud): bool
    {
        return $this->puedeResolver($actor, $solicitud);
    }

    /**
     * Una solicitud pendiente la cancela quien puede solicitar; una ya aprobada, solo quien puede aprobar.
     */
    public function cancelar(User $actor, SolicitudAusencia $solicitud): bool
    {
        return match ($solicitud->estado) {
            EstadoSolicitudAusencia::Solicitada => $actor->can('personal.ausencias.solicitar'),
            EstadoSolicitudAusencia::Aprobada => $actor->can('personal.ausencias.aprobar'),
            default => false,
        };
    }

    private function puedeResolver(User $actor, SolicitudAusencia $solicitud): bool
    {
        return $actor->can('personal.ausencias.aprobar')
            && $solicitud->estado === EstadoSolicitudAusencia::Solicitada
            && ! app(VinculoUsuarioEmpleado::class)->fueVinculado($solicitud->empleado, $actor);
    }
}
