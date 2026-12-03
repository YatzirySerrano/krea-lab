<?php

use App\Models\Permiso;
use App\Models\Rol;
use App\Support\Permisos\CatalogoPermisos;

test('syncing the catalog is idempotent and respects role edits made in the ui', function () {
    Rol::findByName('ventas')->givePermissionTo('seguridad.usuarios.consultar');

    $this->artisan('krea:sincronizar-permisos')->assertSuccessful();

    expect(Permiso::query()->count())->toBe(count(CatalogoPermisos::nombres()))
        ->and(Rol::findByName('ventas')->hasPermissionTo('seguridad.usuarios.consultar'))->toBeTrue()
        ->and(Rol::findByName(CatalogoPermisos::ROL_SUPERADMINISTRADOR)->permissions)->toHaveCount(count(CatalogoPermisos::nombres()));
});

test('every initial role references only catalog permissions', function () {
    foreach (CatalogoPermisos::rolesIniciales() as $definicion) {
        if (is_array($definicion['permisos'])) {
            expect(array_diff($definicion['permisos'], CatalogoPermisos::nombres()))->toBe([]);
        }
    }
});
