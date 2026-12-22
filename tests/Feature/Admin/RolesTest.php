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
