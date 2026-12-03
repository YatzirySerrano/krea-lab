<?php

namespace App\Policies;

use App\Models\RegistroAuditoria;
use App\Models\User;

/**
 * La bitácora es de solo lectura: no existen permisos de edición ni eliminación.
 */
class RegistroAuditoriaPolicy
{
    public function viewAny(User $actor): bool
    {
        return $actor->can('seguridad.auditoria.consultar');
    }

    public function view(User $actor, RegistroAuditoria $registro): bool
    {
        return $actor->can('seguridad.auditoria.consultar');
    }

    public function update(User $actor, RegistroAuditoria $registro): bool
    {
        return false;
    }

    public function delete(User $actor, RegistroAuditoria $registro): bool
    {
        return false;
    }
}
