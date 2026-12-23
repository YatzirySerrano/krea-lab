<?php

namespace App\Policies;

use App\Enums\EstadoReclamacionGarantia;
use App\Models\Cliente;
use App\Models\ReclamacionGarantia;
use App\Models\User;

/**
 * Autorización de reclamaciones de garantía: permiso del catálogo + estado; `verComoCliente` para el portal.
 */
class ReclamacionGarantiaPolicy
{
    public function viewAny(User $actor): bool
    {
        return $actor->can('posventa.garantias.consultar');
    }

    public function view(User $actor, ReclamacionGarantia $reclamacion): bool
    {
        return $actor->can('posventa.garantias.consultar');
    }

    public function create(User $actor): bool
    {
        return $actor->can('posventa.garantias.crear');
    }

    public function adjuntarEvidencia(User $actor, ReclamacionGarantia $reclamacion): bool
    {
        return ! $reclamacion->estado->esFinal() && $actor->can('posventa.garantias.crear');
    }

    public function diagnosticar(User $actor, ReclamacionGarantia $reclamacion): bool
    {
        return $reclamacion->estado->puedeTransicionarA(EstadoReclamacionGarantia::EnDiagnostico) && $actor->can('posventa.garantias.diagnosticar');
    }

    public function rechazar(User $actor, ReclamacionGarantia $reclamacion): bool
    {
        return $reclamacion->estado->puedeTransicionarA(EstadoReclamacionGarantia::Rechazada) && $actor->can('posventa.garantias.diagnosticar');
    }

    public function resolver(User $actor, ReclamacionGarantia $reclamacion): bool
    {
        return $reclamacion->estado === EstadoReclamacionGarantia::EnDiagnostico && $actor->can('posventa.garantias.resolver');
    }

    public function cancelar(User $actor, ReclamacionGarantia $reclamacion): bool
    {
        return $reclamacion->estado->puedeTransicionarA(EstadoReclamacionGarantia::Cancelada) && $actor->can('posventa.garantias.crear');
    }

    public function verComoCliente(User $actor, ReclamacionGarantia $reclamacion): bool
    {
        return $reclamacion->cliente_id !== null
            && Cliente::query()->whereKey($reclamacion->cliente_id)->where('usuario_id', $actor->id)->exists();
    }
}
