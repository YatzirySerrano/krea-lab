<?php

namespace App\Actions\Seguridad;

use App\Models\User;
use App\Services\Auditoria\RegistradorAuditoria;
use App\Support\Listas;
use App\Support\Permisos\CatalogoPermisos;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Operaciones administrativas sobre usuarios. Protege el acceso del último superadministrador.
 */
class GestionarUsuarios
{
    public function __construct(private readonly RegistradorAuditoria $auditoria) {}

    /**
     * Crea un usuario con contraseña aleatoria y le envía un enlace para establecer la suya.
     *
     * @param  array{name: string, email: string, roles: list<string>}  $datos
     */
    public function crear(array $datos, User $actor): User
    {
        $this->validarAsignacionDeRoles($actor, [], $datos['roles']);

        $usuario = DB::transaction(function () use ($datos): User {
            $usuario = User::query()->create([
                'name' => $datos['name'],
                'email' => Str::lower($datos['email']),
                'password' => Str::password(40),
            ]);
            $usuario->syncRoles($datos['roles']);

            $this->auditoria->registrar(
                accion: 'asignar_rol',
                modulo: 'seguridad',
                entidad: $usuario,
                valoresNuevos: ['roles' => $datos['roles']],
                descripcion: "Roles asignados a {$usuario->email}",
            );

            return $usuario;
        });

        Password::broker()->sendResetLink(['email' => $usuario->email]);

        return $usuario;
    }

    /**
     * @param  array{name: string, email: string, roles?: list<string>}  $datos
     */
    public function actualizar(User $usuario, array $datos, User $actor): User
    {
        return DB::transaction(function () use ($usuario, $datos, $actor): User {
            $correo = Str::lower($datos['email']);

            if ($correo !== $usuario->email) {
                $usuario->forceFill(['email_verified_at' => null]);
            }

            $usuario->fill(['name' => $datos['name'], 'email' => $correo])->save();

            if (array_key_exists('roles', $datos)) {
                $this->sincronizarRoles($usuario, $datos['roles'], $actor);
            }

            return $usuario;
        });
    }

    /**
     * @param  list<string>  $roles
     */
    public function sincronizarRoles(User $usuario, array $roles, User $actor): void
    {
        $anteriores = Listas::cadenas($usuario->getRoleNames(), ordenar: true);
        $nuevos = Listas::cadenas(array_unique($roles), ordenar: true);

        if ($anteriores === $nuevos) {
            return;
        }

        $this->validarAsignacionDeRoles($actor, $anteriores, $nuevos);

        if (in_array(CatalogoPermisos::ROL_SUPERADMINISTRADOR, $anteriores, true)
            && ! in_array(CatalogoPermisos::ROL_SUPERADMINISTRADOR, $nuevos, true)
            && $this->esUltimoSuperadministradorActivo($usuario)) {
            throw ValidationException::withMessages([
                'roles' => 'No es posible retirar el rol al último superadministrador activo.',
            ]);
        }

        $usuario->syncRoles($nuevos);

        $this->auditoria->registrar(
            accion: 'asignar_rol',
            modulo: 'seguridad',
            entidad: $usuario,
            valoresAnteriores: ['roles' => $anteriores],
            valoresNuevos: ['roles' => $nuevos],
            descripcion: "Roles actualizados de {$usuario->email}",
        );
    }

    public function cambiarEstado(User $usuario, bool $activo, User $actor, ?string $motivo = null): void
    {
        if ($usuario->activo === $activo) {
            return;
        }

        if (! $activo && $usuario->is($actor)) {
            throw ValidationException::withMessages(['activo' => 'No puedes desactivar tu propia cuenta.']);
        }

        if (! $activo && $usuario->esSuperadministrador() && ! $actor->esSuperadministrador()) {
            throw ValidationException::withMessages(['activo' => 'Solo un superadministrador puede desactivar a otro superadministrador.']);
        }

        if (! $activo && $this->esUltimoSuperadministradorActivo($usuario)) {
            throw ValidationException::withMessages(['activo' => 'No es posible desactivar al último superadministrador activo.']);
        }

        DB::transaction(function () use ($usuario, $activo, $motivo): void {
            $usuario->forceFill(['activo' => $activo])->saveQuietly();

            if (! $activo && config('session.driver') === 'database') {
                DB::table(config('session.table', 'sessions'))->where('user_id', $usuario->getKey())->delete();
            }

            $this->auditoria->registrar(
                accion: $activo ? 'activar' : 'desactivar',
                modulo: 'seguridad',
                entidad: $usuario,
                valoresAnteriores: ['activo' => ! $activo],
                valoresNuevos: ['activo' => $activo],
                descripcion: ($activo ? 'Usuario activado: ' : 'Usuario desactivado: ').$usuario->email,
                motivo: $motivo,
            );
        });
    }

    public function esUltimoSuperadministradorActivo(User $usuario): bool
    {
        if (! $usuario->esSuperadministrador() || ! $usuario->activo) {
            return false;
        }

        return User::role(CatalogoPermisos::ROL_SUPERADMINISTRADOR)
            ->where('activo', true)
            ->whereKeyNot($usuario->getKey())
            ->doesntExist();
    }

    /**
     * Solo un superadministrador puede otorgar o retirar el rol de superadministrador.
     *
     * @param  list<string>  $anteriores
     * @param  list<string>  $nuevos
     */
    private function validarAsignacionDeRoles(User $actor, array $anteriores, array $nuevos): void
    {
        $tocaSuperadmin = in_array(CatalogoPermisos::ROL_SUPERADMINISTRADOR, $anteriores, true)
            !== in_array(CatalogoPermisos::ROL_SUPERADMINISTRADOR, $nuevos, true);

        if ($tocaSuperadmin && ! $actor->esSuperadministrador()) {
            throw ValidationException::withMessages([
                'roles' => 'Solo un superadministrador puede otorgar o retirar el rol de superadministrador.',
            ]);
        }
    }
}
