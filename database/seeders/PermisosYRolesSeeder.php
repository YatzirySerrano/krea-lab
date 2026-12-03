<?php

namespace Database\Seeders;

use App\Actions\Seguridad\SincronizarCatalogoPermisos;
use Illuminate\Database\Seeder;

/**
 * Configuración esencial: catálogo de permisos y roles iniciales. Seguro para producción.
 */
class PermisosYRolesSeeder extends Seeder
{
    public function run(SincronizarCatalogoPermisos $sincronizar): void
    {
        $sincronizar->ejecutar();
    }
}
