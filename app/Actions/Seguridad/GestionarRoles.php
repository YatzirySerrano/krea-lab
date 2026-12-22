<?php

namespace App\Actions\Seguridad;

use App\Models\Rol;
use App\Models\User;
use App\Services\Auditoria\RegistradorAuditoria;
use App\Support\Listas;
use App\Support\Permisos\CatalogoPermisos;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\PermissionRegistrar;

/**
 * Alta, edición, duplicado y eliminación de roles. Los roles de sistema no se modifican.
 */
class GestionarRoles
{
    public function __construct(
        private readonly RegistradorAuditoria $auditoria,
        private readonly PrevenirEscalacionPrivilegios $escalacion,
    ) {}

    /**
     * @param  array{etiqueta: string, descripcion?: string|null, permisos: list<string>}  $datos
     */
    public function crear(array $datos, User $actor): Rol
    {
        $this->escalacion->asegurarPuedeOtorgarPermisos($actor, $this->filtrarCatalogo($datos['permisos']));

        return DB::transaction(function () use ($datos): Rol {
            $rol = Rol::query()->create([
                'name' => $this->nombreUnico($datos['etiqueta']),
                'guard_name' => 'web',
                'etiqueta' => $datos['etiqueta'],
                'descripcion' => $datos['descripcion'] ?? null,
                'es_sistema' => false,
            ]);
            $rol->syncPermissions($this->filtrarCatalogo($datos['permisos']));

            $this->auditoria->registrar(
                accion: 'crear',
                modulo: 'seguridad',
                entidad: $rol,
                valoresNuevos: [
                    'etiqueta' => $rol->etiqueta,
                    'descripcion' => $rol->descripcion,
                    'permisos' => $this->nombresPermisos($rol),
                ],
                descripcion: "Rol creado: {$rol->etiqueta}",
            );

            return $rol;
        });
    }

    /**
     * @param  array{etiqueta: string, descripcion?: string|null, permisos: list<string>}  $datos
     */
    public function actualizar(Rol $rol, array $datos, User $actor): Rol
    {
        $this->asegurarEditable($rol);
        $this->escalacion->asegurarPuedeOtorgarPermisos(
            $actor,
            array_values(array_diff($this->filtrarCatalogo($datos['permisos']), $this->nombresPermisos($rol))),
        );

        return DB::transaction(function () use ($rol, $datos): Rol {
            $anteriores = [
                'etiqueta' => $rol->etiqueta,
                'descripcion' => $rol->descripcion,
                'permisos' => $this->nombresPermisos($rol),
            ];

            $rol->fill(['etiqueta' => $datos['etiqueta'], 'descripcion' => $datos['descripcion'] ?? null])->save();
            $rol->syncPermissions($this->filtrarCatalogo($datos['permisos']));

            $nuevos = [
                'etiqueta' => $rol->etiqueta,
                'descripcion' => $rol->descripcion,
                'permisos' => $this->nombresPermisos($rol->refresh()),
            ];

            if ($anteriores !== $nuevos) {
                $this->auditoria->registrar(
                    accion: 'editar',
                    modulo: 'seguridad',
                    entidad: $rol,
                    valoresAnteriores: $anteriores,
                    valoresNuevos: $nuevos,
                    descripcion: "Rol actualizado: {$rol->etiqueta}",
                    contexto: [
                        'permisos_otorgados' => array_values(array_diff($nuevos['permisos'], $anteriores['permisos'])),
                        'permisos_revocados' => array_values(array_diff($anteriores['permisos'], $nuevos['permisos'])),
                    ],
                );
            }

            return $rol;
        });
    }

    public function duplicar(Rol $original, User $actor): Rol
    {
        $permisos = $original->esSuperadministrador() ? CatalogoPermisos::nombres() : $this->nombresPermisos($original);

        return $this->crear([
            'etiqueta' => 'Copia de '.$original->etiquetaVisible(),
            'descripcion' => $original->descripcion,
            'permisos' => $permisos,
        ], $actor);
    }

    /**
     * Activa o restringe un rol. Restringido, el rol conserva sus usuarios y permisos asignados pero no otorga
     * ninguno. Los roles de sistema (superadministrador, cliente) no se restringen. Reactivar devuelve permisos a
     * sus usuarios, por lo que el actor debe poseerlos (prevención de escalación).
     */
    public function cambiarEstado(Rol $rol, bool $activo, string $motivo, User $actor): Rol
    {
        $this->asegurarEditable($rol);

        if ($rol->activo === $activo) {
            return $rol;
        }

        if ($activo) {
            $this->escalacion->asegurarPuedeOtorgarPermisos($actor, $this->nombresPermisos($rol));
        }

        DB::transaction(function () use ($rol, $activo, $motivo): void {
            $rol->forceFill(['activo' => $activo])->save();

            $this->auditoria->registrar(
                accion: $activo ? 'activar' : 'restringir',
                modulo: 'seguridad',
                entidad: $rol,
                valoresAnteriores: ['activo' => ! $activo],
                valoresNuevos: ['activo' => $activo],
                descripcion: ($activo ? 'Rol reactivado: ' : 'Rol restringido: ').$rol->etiquetaVisible(),
                motivo: $motivo,
                contexto: ['usuarios_afectados' => $rol->users()->count()],
            );
        });

        app(PermissionRegistrar::class)->forgetCachedPermissions();

        return $rol;
    }

    public function eliminar(Rol $rol): void
    {
        $this->asegurarEditable($rol);

        if ($rol->users()->exists()) {
            throw ValidationException::withMessages(['rol' => 'No es posible eliminar un rol con usuarios asignados.']);
        }

        DB::transaction(function () use ($rol): void {
            $this->auditoria->registrar(
                accion: 'eliminar',
                modulo: 'seguridad',
                entidad: $rol,
                valoresAnteriores: [
                    'name' => $rol->name,
                    'etiqueta' => $rol->etiqueta,
                    'permisos' => $this->nombresPermisos($rol),
                ],
                descripcion: "Rol eliminado: {$rol->etiqueta}",
            );

            $rol->delete();
        });

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    private function asegurarEditable(Rol $rol): void
    {
        if ($rol->es_sistema) {
            throw ValidationException::withMessages(['rol' => 'Los roles de sistema no se pueden modificar ni eliminar.']);
        }
    }

    /**
     * @param  list<string>  $permisos
     * @return list<string>
     */
    private function filtrarCatalogo(array $permisos): array
    {
        return array_values(array_unique(array_filter($permisos, CatalogoPermisos::existe(...))));
    }

    /**
     * @return list<string>
     */
    private function nombresPermisos(Rol $rol): array
    {
        return Listas::cadenas($rol->permissions()->pluck('name'), ordenar: true);
    }

    private function nombreUnico(string $etiqueta): string
    {
        $base = Str::slug($etiqueta, '_') ?: 'rol';
        $nombre = $base;
        $sufijo = 2;

        while (Rol::query()->where('name', $nombre)->exists()) {
            $nombre = "{$base}_{$sufijo}";
            $sufijo++;
        }

        return $nombre;
    }
}
