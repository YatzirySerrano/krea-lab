<?php

namespace App\Actions\Seguridad;

use App\Models\Permiso;
use App\Models\Rol;
use App\Support\Listas;
use App\Support\Permisos\CatalogoPermisos;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\PermissionRegistrar;

/**
 * Sincroniza la tabla de permisos con el catálogo y crea los roles iniciales que falten.
 *
 * Es idempotente: no modifica los permisos de roles existentes (salvo los roles con `*`,
 * que reciben todo el catálogo) para respetar los ajustes hechos desde la interfaz.
 */
class SincronizarCatalogoPermisos
{
    /**
     * @return array{permisos_creados: int, permisos_obsoletos: list<string>, roles_creados: int}
     */
    public function ejecutar(): array
    {
        $registrar = app(PermissionRegistrar::class);
        $registrar->forgetCachedPermissions();

        $resultado = DB::transaction(function (): array {
            $creados = 0;

            foreach (CatalogoPermisos::permisos() as $nombre => $definicion) {
                $permiso = Permiso::query()->updateOrCreate(
                    ['name' => $nombre, 'guard_name' => 'web'],
                    [
                        'modulo' => $definicion['modulo'],
                        'descripcion' => $definicion['descripcion'],
                        'es_sensible' => $definicion['sensible'] ?? false,
                    ],
                );

                $creados += $permiso->wasRecentlyCreated ? 1 : 0;
            }

            $obsoletos = Listas::cadenas(
                Permiso::query()->whereNotIn('name', CatalogoPermisos::nombres())->pluck('name'),
            );

            $rolesCreados = 0;

            foreach (CatalogoPermisos::rolesIniciales() as $nombre => $definicion) {
                $rol = Rol::query()->firstOrCreate(
                    ['name' => $nombre, 'guard_name' => 'web'],
                    [
                        'etiqueta' => $definicion['etiqueta'],
                        'descripcion' => $definicion['descripcion'],
                        'es_sistema' => $definicion['sistema'],
                    ],
                );

                if ($definicion['permisos'] === '*' && ($definicion['sistema'] || $rol->wasRecentlyCreated)) {
                    $rol->syncPermissions(CatalogoPermisos::nombres());
                } elseif ($rol->wasRecentlyCreated && is_array($definicion['permisos'])) {
                    $rol->syncPermissions($definicion['permisos']);
                }

                $rolesCreados += $rol->wasRecentlyCreated ? 1 : 0;
            }

            return [
                'permisos_creados' => $creados,
                'permisos_obsoletos' => $obsoletos,
                'roles_creados' => $rolesCreados,
            ];
        });

        $registrar->forgetCachedPermissions();

        return $resultado;
    }
}
