<?php

namespace App\Policies;

use App\Enums\EstadoPeriodoFinanciero;
use App\Models\PeriodoFinanciero;
use App\Models\User;

class PeriodoFinancieroPolicy
{
    public function viewAny(User $actor): bool
    {
        return $actor->can('finanzas.reportes.consultar');
    }

    public function view(User $actor, PeriodoFinanciero $periodo): bool
    {
        return $actor->can('finanzas.reportes.consultar');
    }

    public function cerrar(User $actor, PeriodoFinanciero $periodo): bool
    {
        return $periodo->estado !== EstadoPeriodoFinanciero::Cerrado
            && ! $periodo->termina_en->isFuture()
            && $actor->can('finanzas.periodos.cerrar');
    }

    public function reabrir(User $actor, PeriodoFinanciero $periodo): bool
    {
        return $periodo->estado === EstadoPeriodoFinanciero::Cerrado && $actor->can('finanzas.periodos.reabrir');
    }
}
