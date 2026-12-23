<?php

namespace App\Actions\Seguridad;

use App\Models\User;
use App\Notifications\CorreoCuentaCambiado;
use App\Services\Auditoria\RegistradorAuditoria;
use App\Support\Listas;
use App\Support\Permisos\CatalogoPermisos;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Operaciones administrativas sobre usuarios. Cada operación (datos, roles, estado, sesiones) es independiente
 * y tiene su propio permiso. Protege el acceso del último superadministrador e impide la escalación de privilegios.
 */
class GestionarUsuarios
{
    public function __construct(
        private readonly RegistradorAuditoria $auditoria,
        private readonly PrevenirEscalacionPrivilegios $escalacion,
    ) {}

    /**
     * Crea un usuario con contraseña aleatoria y le envía un enlace para establecer la suya.
     *
     * @param  array{name: string, email: string, roles?: list<string>}  $datos
     */
    public function crear(array $datos, User $actor): User
    {
        $roles = Listas::cadenas(array_unique($datos['roles'] ?? []), ordenar: true);

        $usuario = DB::transaction(function () use ($datos, $roles, $actor): User {
            $usuario = User::query()->create([
                'name' => $datos['name'],
                'email' => Str::lower($datos['email']),
                'password' => Str::password(40),
            ]);

            if ($roles !== []) {
                $this->escalacion->asegurarPuedeOtorgarRoles($actor, $usuario, $roles);
                $usuario->syncRoles($roles);

                $this->auditoria->registrar(
                    accion: 'asignar_rol',
                    modulo: 'seguridad',
                    entidad: $usuario,
                    valoresNuevos: ['roles' => $roles],
                    descripcion: "Roles asignados a {$usuario->email}",
                );
            }

            return $usuario;
        });

        Password::broker()->sendResetLink(['email' => $usuario->email]);

        return $usuario;
    }

    /**
     * Actualiza nombre y correo. No toca roles ni estado.
     *
     * Nadie edita a quien tiene permisos que el editor no posee (ni a un superadministrador sin serlo), para que un
     * cambio de correo no sirva para tomar una cuenta con más privilegios vía «olvidé mi contraseña». Un correo nuevo
     * queda sin verificar: se envía la verificación al nuevo y un aviso al anterior.
     *
     * @param  array{name: string, email: string}  $datos
     *
     * @throws ValidationException
     */
    public function actualizarDatos(User $usuario, array $datos, ?User $actor = null): User
    {
        if ($actor !== null) {
            $this->escalacion->asegurarPuedeAdministrar($actor, $usuario, 'email');
        }

        $correo = Str::lower($datos['email']);
        $anterior = $usuario->email;
        $cambioCorreo = $correo !== $anterior;

        if ($cambioCorreo) {
            $usuario->forceFill(['email_verified_at' => null]);
        }

        $usuario->fill(['name' => $datos['name'], 'email' => $correo])->save();

        if ($cambioCorreo) {
            $this->auditoria->registrar(
                accion: 'cambiar_correo',
                modulo: 'seguridad',
                entidad: $usuario,
                descripcion: "Cambio de correo de la cuenta #{$usuario->id}; se exige verificar el nuevo",
                usuario: $actor,
            );

            Notification::route('mail', $anterior)->notify(new CorreoCuentaCambiado(self::enmascarar($correo)));
            $usuario->sendEmailVerificationNotification();
        }

        return $usuario;
    }

    /**
     * `ana.gomez@example.com` → `an•••@example.com`.
     */
    private static function enmascarar(string $correo): string
    {
        [$local, $dominio] = array_pad(explode('@', $correo, 2), 2, '');

        return mb_substr($local, 0, 2).'•••@'.$dominio;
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

        $agregados = array_values(array_diff($nuevos, $anteriores));
        $retirados = array_values(array_diff($anteriores, $nuevos));

        if (! $actor->esSuperadministrador() && $actor->is($usuario)) {
            throw ValidationException::withMessages(['roles' => 'No puedes modificar tus propios roles.']);
        }

        if (in_array(CatalogoPermisos::ROL_SUPERADMINISTRADOR, $retirados, true)) {
            if (! $actor->esSuperadministrador()) {
                throw ValidationException::withMessages([
                    'roles' => 'Solo un superadministrador puede retirar el rol de superadministrador.',
                ]);
            }

        }

        $this->escalacion->asegurarPuedeOtorgarRoles($actor, $usuario, $agregados);

        DB::transaction(function () use ($usuario, $nuevos, $anteriores, $agregados, $retirados): void {
            // Dentro de la transacción y con bloqueo: dos retiros simultáneos no pueden dejar el sistema sin superadministrador.
            if (in_array(CatalogoPermisos::ROL_SUPERADMINISTRADOR, $retirados, true) && $this->esUltimoSuperadministradorActivo($usuario)) {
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
                contexto: ['roles_otorgados' => $agregados, 'roles_retirados' => $retirados],
            );
        });
    }

    public function cambiarEstado(User $usuario, bool $activo, User $actor, ?string $motivo = null): void
    {
        if ($usuario->activo === $activo) {
            return;
        }

        if (! $activo && $usuario->is($actor)) {
            throw ValidationException::withMessages(['activo' => 'No puedes desactivar tu propia cuenta.']);
        }

        DB::transaction(function () use ($usuario, $activo, $motivo): void {
            if (! $activo && $this->esUltimoSuperadministradorActivo($usuario)) {
                throw ValidationException::withMessages(['activo' => 'No es posible desactivar al último superadministrador activo.']);
            }

            $usuario->forceFill(['activo' => $activo])->saveQuietly();

            $sesionesCerradas = $activo ? 0 : $this->eliminarSesiones($usuario);

            $this->auditoria->registrar(
                accion: $activo ? 'activar' : 'desactivar',
                modulo: 'seguridad',
                entidad: $usuario,
                valoresAnteriores: ['activo' => ! $activo],
                valoresNuevos: ['activo' => $activo],
                descripcion: ($activo ? 'Usuario activado: ' : 'Usuario desactivado: ').$usuario->email,
                motivo: $motivo,
                contexto: $activo ? [] : ['sesiones_cerradas' => $sesionesCerradas],
            );
        });
    }

    /**
     * Cierra todas las sesiones del usuario (incluido "recordarme") sin cambiar su estado.
     */
    public function cerrarSesiones(User $usuario, ?string $motivo = null): int
    {
        return DB::transaction(function () use ($usuario, $motivo): int {
            $cerradas = $this->eliminarSesiones($usuario);

            $this->auditoria->registrar(
                accion: 'cerrar_sesiones',
                modulo: 'seguridad',
                entidad: $usuario,
                descripcion: "Sesiones cerradas de {$usuario->email}",
                motivo: $motivo,
                contexto: ['sesiones_cerradas' => $cerradas],
            );

            return $cerradas;
        });
    }

    public function esUltimoSuperadministradorActivo(User $usuario): bool
    {
        if (! $usuario->esSuperadministrador() || ! $usuario->activo) {
            return false;
        }

        // Bloquea las filas de los superadministradores activos (incluido el propio) hasta el fin de la transacción.
        return User::role(CatalogoPermisos::ROL_SUPERADMINISTRADOR)
            ->where('activo', true)
            ->lockForUpdate()
            ->pluck('id')
            ->reject(fn (int $id): bool => $id === $usuario->getKey())
            ->isEmpty();
    }

    /**
     * Elimina sesiones de base de datos e invalida la cookie "recordarme" rotando el token.
     */
    private function eliminarSesiones(User $usuario): int
    {
        $usuario->forceFill(['remember_token' => Str::random(60)])->saveQuietly();

        if (config('session.driver') !== 'database') {
            return 0;
        }

        return DB::table(config('session.table', 'sessions'))->where('user_id', $usuario->getKey())->delete();
    }
}
