<?php

use App\Models\RegistroAuditoria;
use App\Models\User;
use App\Support\Permisos\CatalogoPermisos;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Support\Facades\Notification;

beforeEach(function () {
    $this->superadmin = User::factory()->conRol(CatalogoPermisos::ROL_SUPERADMINISTRADOR)->create();
    $this->administrador = User::factory()->conRol('administrador')->create();
});

test('users without permission cannot list users', function () {
    $ventas = User::factory()->conRol('ventas')->create();

    $this->actingAs($ventas)->get(route('admin.usuarios.index'))->assertForbidden();
});

test('an administrator creates a staff user who receives a link to set the password', function () {
    Notification::fake();

    $this->actingAs($this->administrador)
        ->post(route('admin.usuarios.store'), [
            'name' => 'Ana Producción',
            'email' => 'Ana@Krealab.test',
            'roles' => ['produccion'],
        ])
        ->assertRedirect(route('admin.usuarios.index'));

    $usuario = User::query()->where('email', 'ana@krealab.test')->sole();

    expect($usuario->hasRole('produccion'))->toBeTrue();
    Notification::assertSentTo($usuario, ResetPassword::class);
    expect(RegistroAuditoria::query()->where('accion', 'asignar_rol')->where('entidad_id', (string) $usuario->id)->exists())->toBeTrue();
});

test('only a superadministrator can grant the superadministrator role', function () {
    $this->actingAs($this->administrador)
        ->post(route('admin.usuarios.store'), [
            'name' => 'Intento',
            'email' => 'intento@krealab.test',
            'roles' => [CatalogoPermisos::ROL_SUPERADMINISTRADOR],
        ])
        ->assertSessionHasErrors('roles');

    expect(User::query()->where('email', 'intento@krealab.test')->exists())->toBeFalse();
});

test('unknown roles are rejected', function () {
    $this->actingAs($this->administrador)
        ->post(route('admin.usuarios.store'), [
            'name' => 'Intento',
            'email' => 'intento@krealab.test',
            'roles' => ['rol_inventado'],
        ])
        ->assertSessionHasErrors('roles.0');
});

test('an administrator cannot edit a superadministrator account', function () {
    $this->actingAs($this->administrador)
        ->put(route('admin.usuarios.update', $this->superadmin), [
            'name' => 'Cambio',
            'email' => $this->superadmin->email,
        ])
        ->assertForbidden();
});

test('role changes are audited with previous and new roles', function () {
    $usuario = User::factory()->conRol('ventas')->create();

    $this->actingAs($this->administrador)
        ->put(route('admin.usuarios.update', $usuario), [
            'name' => $usuario->name,
            'email' => $usuario->email,
            'roles' => ['ventas', 'inventario'],
        ])
        ->assertSessionHasNoErrors();

    $registro = RegistroAuditoria::query()->where('accion', 'asignar_rol')->where('entidad_id', (string) $usuario->id)->latest('id')->sole();

    expect($registro->valores_anteriores)->toBe(['roles' => ['ventas']])
        ->and($registro->valores_nuevos)->toBe(['roles' => ['inventario', 'ventas']]);
});

test('deactivating a user requires a reason and is audited', function () {
    $usuario = User::factory()->conRol('ventas')->create();

    $this->actingAs($this->administrador)
        ->patch(route('admin.usuarios.estado', $usuario), ['activo' => false])
        ->assertSessionHasErrors('motivo');

    $this->actingAs($this->administrador)
        ->patch(route('admin.usuarios.estado', $usuario), ['activo' => false, 'motivo' => 'Baja temporal'])
        ->assertSessionHasNoErrors();

    expect($usuario->refresh()->activo)->toBeFalse()
        ->and(RegistroAuditoria::query()->where('accion', 'desactivar')->value('motivo'))->toBe('Baja temporal');
});

test('users cannot deactivate themselves', function () {
    $this->actingAs($this->administrador)
        ->patch(route('admin.usuarios.estado', $this->administrador), ['activo' => false, 'motivo' => 'Prueba'])
        ->assertForbidden();
});

test('the last active superadministrator keeps its role and access', function () {
    $this->actingAs($this->superadmin)
        ->put(route('admin.usuarios.update', $this->superadmin), [
            'name' => $this->superadmin->name,
            'email' => $this->superadmin->email,
            'roles' => ['administrador'],
        ])
        ->assertSessionHasErrors('roles');

    expect($this->superadmin->refresh()->esSuperadministrador())->toBeTrue();
});

test('a second superadministrator can be deactivated by another one', function () {
    $otro = User::factory()->conRol(CatalogoPermisos::ROL_SUPERADMINISTRADOR)->create();

    $this->actingAs($this->superadmin)
        ->patch(route('admin.usuarios.estado', $otro), ['activo' => false, 'motivo' => 'Rotación'])
        ->assertSessionHasNoErrors();

    expect($otro->refresh()->activo)->toBeFalse();
});

test('the user list can be filtered by role and state', function () {
    User::factory()->conRol('compras')->inactivo()->create(['name' => 'Inactivo Compras']);

    $this->actingAs($this->administrador)
        ->get(route('admin.usuarios.index', ['rol' => 'compras', 'estado' => 'inactivos']))
        ->assertInertia(fn ($page) => $page
            ->component('admin/usuarios/Index')
            ->has('usuarios.data', 1)
            ->where('usuarios.data.0.nombre', 'Inactivo Compras'),
        );
});
