<?php

namespace App\Policies;

use App\Actions\Seguridad\PrevenirEscalacionPrivilegios;
use App\Models\User;

class UsuarioPolicy
{
    public function viewAny(User $actor): bool
    {
        return $actor->can('seguridad.usuarios.consultar');
    }

    public function view(User $actor, User $usuario): bool
    {
        return $actor->can('seguridad.usuarios.consultar');
    }

    public function create(User $actor): bool
    {
        return $actor->can('seguridad.usuarios.crear');
    }

    /**
     * Editar datos (incluido el correo) exige además que el objetivo no tenga permisos que el actor no posee.
     */
    public function update(User $actor, User $usuario): bool
    {
        return $actor->can('seguridad.usuarios.editar')
            && $this->puedeGestionar($actor, $usuario)
            && app(PrevenirEscalacionPrivilegios::class)->puedeAdministrar($actor, $usuario);
    }

    public function asignarRoles(User $actor, User $usuario): bool
    {
        return $actor->can('seguridad.usuarios.asignar_roles') && $this->puedeGestionar($actor, $usuario);
    }

    public function cambiarEstado(User $actor, User $usuario): bool
    {
        return $actor->can('seguridad.usuarios.activar')
            && ! $actor->is($usuario)
            && $this->puedeGestionar($actor, $usuario);
    }

    public function cerrarSesiones(User $actor, User $usuario): bool
    {
        return $actor->can('seguridad.usuarios.cerrar_sesiones') && $this->puedeGestionar($actor, $usuario);
    }

    /**
     * Solo un superadministrador gestiona cuentas de superadministrador.
     */
    private function puedeGestionar(User $actor, User $usuario): bool
    {
        return ! $usuario->esSuperadministrador() || $actor->esSuperadministrador();
    }
}
