<?php

namespace App\Console\Commands;

use App\Actions\Seguridad\SincronizarCatalogoPermisos;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('krea:sincronizar-permisos')]
#[Description('Sincroniza el catálogo de permisos y crea los roles iniciales faltantes')]
class SincronizarPermisos extends Command
{
    public function handle(SincronizarCatalogoPermisos $sincronizar): int
    {
        $resultado = $sincronizar->ejecutar();

        $this->components->info("Permisos nuevos: {$resultado['permisos_creados']}. Roles nuevos: {$resultado['roles_creados']}.");

        if ($resultado['permisos_obsoletos'] !== []) {
            $this->components->warn('Permisos en base de datos que ya no están en el catálogo (no se eliminaron):');
            $this->components->bulletList($resultado['permisos_obsoletos']);
        }

        return self::SUCCESS;
    }
}
