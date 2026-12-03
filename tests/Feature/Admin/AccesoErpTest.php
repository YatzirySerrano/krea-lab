<?php

use App\Models\User;
use App\Support\Permisos\CatalogoPermisos;

test('guests are redirected to login from the erp', function () {
    $this->get(route('admin.panel'))->assertRedirect(route('login'));
});

test('customers cannot reach the erp by url', function () {
    $cliente = User::factory()->create();
    $cliente->assignRole(CatalogoPermisos::ROL_CLIENTE);

    $this->actingAs($cliente)->get(route('admin.panel'))->assertForbidden();
    $this->actingAs($cliente)->get(route('admin.usuarios.index'))->assertForbidden();
});

test('staff without confirmed two factor are sent to security settings', function () {
    $usuario = User::factory()->create();
    $usuario->assignRole('administrador');

    $this->actingAs($usuario)->get(route('admin.panel'))->assertRedirect(route('security.edit'));
});

test('staff with confirmed two factor can open the erp panel', function () {
    $usuario = User::factory()->conRol('ventas')->create();

    $this->actingAs($usuario)->get(route('admin.panel'))->assertOk();
});

test('deactivated users are logged out on their next request', function () {
    $usuario = User::factory()->conRol('administrador')->inactivo()->create();

    $this->actingAs($usuario)->get(route('admin.panel'))->assertRedirect(route('login'));
    $this->assertGuest();
});

test('dashboard sends staff to the erp and keeps customers out of it', function () {
    $personal = User::factory()->conRol('ventas')->create();
    $cliente = User::factory()->create();
    $cliente->assignRole(CatalogoPermisos::ROL_CLIENTE);

    $this->actingAs($personal)->get(route('dashboard'))->assertRedirect(route('admin.panel'));
    $this->actingAs($cliente)->get(route('dashboard'))->assertRedirect(route('cuenta.inicio'));
});

test('public registration only creates customer accounts', function () {
    $this->post(route('register.store'), [
        'name' => 'Cliente Nuevo',
        'email' => 'cliente@example.com',
        'password' => 'password',
        'password_confirmation' => 'password',
    ]);

    $usuario = User::query()->where('email', 'cliente@example.com')->sole();

    expect($usuario->getRoleNames()->all())->toBe([CatalogoPermisos::ROL_CLIENTE])
        ->and($usuario->tieneAccesoErp())->toBeFalse();
});

test('shared props expose effective permissions for navigation', function () {
    $auditor = User::factory()->conRol('auditor')->create();

    $this->actingAs($auditor)->get(route('admin.panel'))
        ->assertInertia(fn ($page) => $page
            ->where('auth.accesoErp', true)
            ->where('auth.permisos', fn ($permisos) => collect($permisos)->contains('seguridad.auditoria.consultar')
                && ! collect($permisos)->contains('seguridad.usuarios.crear')),
        );
});
