<?php

use App\Models\Rol;
use App\Models\User;
use App\Support\Permisos\CatalogoPermisos;
use Illuminate\Support\Str;

/*
| Ayudantes compartidos por las pruebas de maquinaria (no contiene pruebas).
*/

if (! function_exists('personalMaquinariaCon')) {
    /**
     * Usuario interno con exactamente los permisos indicados (además del acceso al ERP).
     *
     * @param  list<string>  $permisos
     */
    function personalMaquinariaCon(array $permisos): User
    {
        $nombre = 'prueba_'.Str::lower(Str::random(8));
        Rol::query()->create(['name' => $nombre, 'guard_name' => 'web', 'etiqueta' => $nombre])
            ->syncPermissions([CatalogoPermisos::ACCESO_ERP, ...$permisos]);

        return User::factory()->conRol($nombre)->create();
    }
}
