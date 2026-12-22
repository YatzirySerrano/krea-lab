<?php

use App\Models\RegistroAuditoria;
use App\Models\Rol;
use App\Models\User;
use App\Support\Permisos\CatalogoPermisos;

beforeEach(function () {
    $this->administrador = User::factory()->conRol('administrador')->create();
});

test('a role can be created with catalog permissions only', function () {
    $this->actingAs($this->administrador)
        ->post(route('admin.roles.store'), [
            'etiqueta' => 'Supervisión',
            'descripcion' => 'Consulta',
            'permisos' => [CatalogoPermisos::ACCESO_ERP, 'seguridad.usuarios.consultar'],
        ])
        ->assertSessionHasNoErrors();

    $rol = Rol::query()->where('etiqueta', 'Supervisión')->sole();

    expect($rol->name)->toBe('supervision')
        ->and($rol->permissions->pluck('name')->sort()->values()->all())
        ->toBe([CatalogoPermisos::ACCESO_ERP, 'seguridad.usuarios.consultar']);
});

test('permission names outside the catalog are rejected', function () {
    $this->actingAs($this->administrador)
        ->post(route('admin.roles.store'), [
            'etiqueta' => 'Invento',
            'permisos' => ['finanzas.todo.borrar'],
        ])
        ->assertSessionHasErrors('permisos.0');
});

test('system roles cannot be edited or deleted', function () {
    $superadmin = Rol::findByName(CatalogoPermisos::ROL_SUPERADMINISTRADOR);

    $this->actingAs($this->administrador)
        ->put(route('admin.roles.update', $superadmin), ['etiqueta' => 'X', 'permisos' => []])
        ->assertForbidden();

    $this->actingAs($this->administrador)
        ->delete(route('admin.roles.destroy', $superadmin))
        ->assertForbidden();
});

test('roles with assigned users cannot be deleted', function () {
    User::factory()->conRol('ventas')->create();

    $this->actingAs($this->administrador)
        ->delete(route('admin.roles.destroy', Rol::findByName('ventas')))
        ->assertSessionHasErrors('rol');

    expect(Rol::query()->where('name', 'ventas')->exists())->toBeTrue();
});

test('permission changes are audited with granted and revoked permissions', function () {
    $rol = Rol::findByName('ventas');
    $anteriores = $rol->permissions->pluck('name')->sort()->values()->all();

    $this->actingAs($this->administrador)
        ->put(route('admin.roles.update', $rol), [
            'etiqueta' => 'Ventas',
            'permisos' => ['seguridad.usuarios.consultar'],
        ])
        ->assertSessionHasNoErrors();

    $registro = RegistroAuditoria::query()->where('modulo', 'seguridad')->where('accion', 'editar')->where('entidad_id', (string) $rol->id)->sole();

    expect($registro->contexto)->toBe([
        'permisos_otorgados' => ['seguridad.usuarios.consultar'],
        'permisos_revocados' => $anteriores,
    ]);
});

test('revoking a permission removes access immediately', function () {
    $ventas = User::factory()->conRol('ventas')->create();
    Rol::findByName('ventas')->revokePermissionTo(CatalogoPermisos::ACCESO_ERP);

    $this->actingAs($ventas)->get(route('admin.panel'))->assertForbidden();
});

test('duplicating a role copies its permissions under a new name', function () {
    $this->actingAs($this->administrador)
        ->post(route('admin.roles.duplicar', Rol::findByName('auditor')))
        ->assertRedirect();

    $copia = Rol::query()->where('etiqueta', 'Copia de Auditor')->sole();

    expect($copia->es_sistema)->toBeFalse()
        ->and($copia->permissions->pluck('name')->sort()->values()->all())
        ->toBe(Rol::findByName('auditor')->permissions->pluck('name')->sort()->values()->all());
});

test('users with read-only access cannot create roles', function () {
    $auditor = User::factory()->conRol('auditor')->create();

    $this->actingAs($auditor)->get(route('admin.roles.index'))->assertOk();
    $this->actingAs($auditor)
        ->post(route('admin.roles.store'), ['etiqueta' => 'X', 'permisos' => []])
        ->assertForbidden();
});

test('restricting a role stops granting its permissions immediately and is audited with a reason', function () {
    $rol = Rol::findByName('compras');
    $rol->givePermissionTo('compras.ordenes.consultar');
    $comprador = User::factory()->conRol('compras')->create();

    expect($comprador->fresh()->can('compras.ordenes.consultar'))->toBeTrue();

    $this->actingAs($this->administrador)
        ->patch(route('admin.roles.estado', $rol), ['activo' => false, 'motivo' => 'Revisión de accesos'])
        ->assertSessionHasNoErrors();

    $comprador = $comprador->fresh();
    expect($rol->fresh()->activo)->toBeFalse()
        ->and($comprador->hasRole('compras'))->toBeTrue()
        ->and($comprador->can('compras.ordenes.consultar'))->toBeFalse()
        ->and($comprador->tieneAccesoErp())->toBeFalse()
        ->and($comprador->getAllPermissions()->pluck('name')->all())->toBe([]);

    $this->actingAs($comprador)->get(route('admin.compras.ordenes.index'))->assertForbidden();

    $registro = RegistroAuditoria::query()->where('accion', 'restringir')->sole();
    expect($registro->motivo)->toBe('Revisión de accesos');
});

test('restricting requires a reason and is not allowed on system roles', function () {
    $ruta = route('admin.roles.estado', Rol::findByName('compras'));

    $this->actingAs($this->administrador)->patch($ruta, ['activo' => false])->assertSessionHasErrors('motivo');

    $this->actingAs($this->administrador)
        ->patch(route('admin.roles.estado', Rol::findByName(CatalogoPermisos::ROL_SUPERADMINISTRADOR)), ['activo' => false, 'motivo' => 'Intento indebido'])
        ->assertForbidden();

    expect(Rol::findByName(CatalogoPermisos::ROL_SUPERADMINISTRADOR)->activo)->toBeTrue();
});

test('reactivating a role requires holding all of its permissions', function () {
    $rol = Rol::findByName('compras');
    $rol->givePermissionTo(['compras.ordenes.consultar', 'compras.ordenes.cancelar']);
    $rol->forceFill(['activo' => false])->save();

    $gestor = User::factory()->create()->givePermissionTo(['erp.acceder', 'seguridad.roles.editar', 'seguridad.roles.consultar']);
    $gestor->forceFill(['two_factor_secret' => encrypt('secreto'), 'two_factor_confirmed_at' => now()])->save();

    $this->actingAs($gestor)
        ->patch(route('admin.roles.estado', $rol), ['activo' => true, 'motivo' => 'Reactivar sin permisos'])
        ->assertSessionHasErrors();

    expect($rol->fresh()->activo)->toBeFalse();

    $this->actingAs($this->administrador)
        ->patch(route('admin.roles.estado', $rol), ['activo' => true, 'motivo' => 'Accesos revisados'])
        ->assertSessionHasNoErrors();

    expect($rol->fresh()->activo)->toBeTrue();
});
