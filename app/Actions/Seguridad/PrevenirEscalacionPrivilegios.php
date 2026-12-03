<?php

namespace App\Actions\Seguridad;

use App\Models\Rol;
use App\Models\User;
use App\Support\Listas;
use App\Support\Permisos\CatalogoPermisos;
use Illuminate\Validation\ValidationException;

/**
 * Impide que un usuario otorgue más privilegios de los que posee.
 *
 * Regla: fuera del superadministrador, nadie puede otorgar (a un rol o a una persona) permisos que no tiene,
 * ni modificar sus propios roles. Retirar privilegios siempre está permitido si se tiene el permiso de la acción.
 */
class PrevenirEscalacionPrivilegios
{
    /**
     * @param  list<string>  $permisosAgregados
     */
    public function asegurarPuedeOtorgarPermisos(User $actor, array $permisosAgregados, string $campo = 'permisos'): void
    {
        if ($actor->esSuperadministrador() || $permisosAgregados === []) {
            return;
        }

        $faltantes = array_values(array_diff($permisosAgregados, $this->permisosEfectivos($actor)));

        if ($faltantes !== []) {
            throw ValidationException::withMessages([
                $campo => 'No puedes otorgar permisos que tú no tienes: '.implode(', ', $faltantes).'.',
            ]);
        }
    }

    /**
     * @param  list<string>  $rolesAgregados
     */
    public function asegurarPuedeOtorgarRoles(User $actor, User $usuario, array $rolesAgregados): void
    {
        if ($actor->esSuperadministrador()) {
            return;
        }

        if ($actor->is($usuario)) {
            throw ValidationException::withMessages(['roles' => 'No puedes modificar tus propios roles.']);
        }

        if (in_array(CatalogoPermisos::ROL_SUPERADMINISTRADOR, $rolesAgregados, true)) {
            throw ValidationException::withMessages([
                'roles' => 'Solo un superadministrador puede otorgar el rol de superadministrador.',
            ]);
        }

        $permisos = Rol::query()
            ->whereIn('name', $rolesAgregados)
            ->with('permissions:id,name')
            ->get()
            ->flatMap(fn (Rol $rol) => $rol->permissions->pluck('name'));

        $this->asegurarPuedeOtorgarPermisos($actor, Listas::cadenas($permisos->unique()), 'roles');
    }

    /**
     * @return list<string>
     */
    public function permisosEfectivos(User $usuario): array
    {
        if ($usuario->esSuperadministrador()) {
            return CatalogoPermisos::nombres();
        }

        return Listas::cadenas($usuario->getAllPermissions()->pluck('name'));
    }
}
