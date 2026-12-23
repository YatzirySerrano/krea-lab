<?php

use App\Models\Rol;
use App\Models\User;
use App\Notifications\CorreoCuentaCambiado;
use App\Services\Auditoria\RegistradorAuditoria;
use App\Support\Permisos\CatalogoPermisos;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Support\Facades\Notification;

beforeEach(function () {
    $this->gestorRoles = Rol::query()->create(['name' => 'gestor_roles', 'guard_name' => 'web', 'etiqueta' => 'Gestor de roles']);
    $this->gestorRoles->syncPermissions([
        CatalogoPermisos::ACCESO_ERP,
        'seguridad.roles.consultar',
        'seguridad.roles.crear',
        'seguridad.roles.editar',
        'seguridad.usuarios.consultar',
        'seguridad.usuarios.asignar_roles',
    ]);
    $this->gestor = User::factory()->conRol('gestor_roles')->create();
});

test('a role manager cannot add permissions they do not hold to their own role', function () {
    $this->actingAs($this->gestor)
        ->put(route('admin.roles.update', $this->gestorRoles), [
            'etiqueta' => 'Gestor de roles',
            'permisos' => [...$this->gestorRoles->permissions->pluck('name'), 'seguridad.usuarios.activar'],
        ])
        ->assertSessionHasErrors('permisos');

    expect($this->gestor->fresh()->can('seguridad.usuarios.activar'))->toBeFalse();
});

test('a role manager cannot create or duplicate roles more powerful than themselves', function () {
    $this->actingAs($this->gestor)
        ->post(route('admin.roles.store'), ['etiqueta' => 'Atajo', 'permisos' => ['seguridad.auditoria.consultar']])
        ->assertSessionHasErrors('permisos');

    $this->actingAs($this->gestor)
        ->post(route('admin.roles.duplicar', Rol::findByName('administrador')))
        ->assertSessionHasErrors('permisos');

    expect(Rol::query()->whereIn('etiqueta', ['Atajo', 'Copia de Administrador'])->exists())->toBeFalse();
});

test('a role manager can still remove permissions and grant ones they hold', function () {
    $ventas = Rol::findByName('ventas');

    $this->actingAs($this->gestor)
        ->put(route('admin.roles.update', $ventas), [
            'etiqueta' => 'Ventas',
            'permisos' => ['seguridad.roles.consultar'],
        ])
        ->assertSessionHasNoErrors();

    expect($ventas->fresh()->permissions->pluck('name')->all())->toBe(['seguridad.roles.consultar']);
});

test('nobody but a superadministrator can change their own roles', function () {
    $this->actingAs($this->gestor)
        ->put(route('admin.usuarios.roles', $this->gestor), ['roles' => ['gestor_roles', 'ventas']])
        ->assertSessionHasErrors('roles');
});

test('roles carrying permissions the actor lacks cannot be assigned to others', function () {
    $otro = User::factory()->conRol('ventas')->create();

    $this->actingAs($this->gestor)
        ->put(route('admin.usuarios.roles', $otro), ['roles' => ['ventas', 'administrador']])
        ->assertSessionHasErrors('roles');

    $this->actingAs($this->gestor)
        ->put(route('admin.usuarios.roles', $otro), ['roles' => ['ventas', 'auditor']])
        ->assertSessionHasErrors('roles');

    expect($otro->fresh()->getRoleNames()->all())->toBe(['ventas']);
});

test('users with multiple roles get the union of their permissions and lose them on revocation', function () {
    $usuario = User::factory()->conRol('ventas')->create();
    $usuario->assignRole('auditor');

    $this->actingAs($usuario)->get(route('admin.auditoria.index'))->assertOk();

    $usuario->removeRole('auditor');

    $this->actingAs($usuario->fresh())->get(route('admin.auditoria.index'))->assertForbidden();
    $this->actingAs($usuario->fresh())->get(route('admin.panel'))->assertOk();
});

test('the superadministrator cannot bypass business rules through Gate::before', function () {
    $superadmin = User::factory()->conRol(CatalogoPermisos::ROL_SUPERADMINISTRADOR)->create();
    $registro = app(RegistradorAuditoria::class)->registrar('crear', 'seguridad');

    expect($superadmin->can('update', $registro))->toBeFalse()
        ->and($superadmin->can('delete', $registro))->toBeFalse()
        ->and($superadmin->can('update', Rol::findByName(CatalogoPermisos::ROL_CLIENTE)))->toBeFalse()
        ->and($superadmin->can('cambiarEstado', $superadmin))->toBeFalse()
        ->and($superadmin->can('permiso.inexistente'))->toBeFalse();

    $this->actingAs($superadmin)
        ->put(route('admin.roles.update', Rol::findByName(CatalogoPermisos::ROL_SUPERADMINISTRADOR)), ['etiqueta' => 'X', 'permisos' => []])
        ->assertForbidden();
});

test('deactivated superadministrators lose every permission', function () {
    User::factory()->conRol(CatalogoPermisos::ROL_SUPERADMINISTRADOR)->create();
    $inactivo = User::factory()->conRol(CatalogoPermisos::ROL_SUPERADMINISTRADOR)->inactivo()->create();

    expect($inactivo->can(CatalogoPermisos::ACCESO_ERP))->toBeFalse()
        ->and($inactivo->can('seguridad.usuarios.crear'))->toBeFalse();
});

test('direct urls to every admin route reject customers', function () {
    $cliente = User::factory()->create();
    $cliente->assignRole(CatalogoPermisos::ROL_CLIENTE);
    $otro = User::factory()->conRol('ventas')->create();
    $registro = app(RegistradorAuditoria::class)->registrar('crear', 'seguridad');

    $rutas = [
        ['get', route('admin.usuarios.create')],
        ['get', route('admin.usuarios.show', $otro)],
        ['put', route('admin.usuarios.roles', $otro)],
        ['delete', route('admin.usuarios.sesiones', $otro)],
        ['get', route('admin.roles.create')],
        ['post', route('admin.roles.duplicar', Rol::findByName('ventas'))],
        ['get', route('admin.auditoria.show', $registro)],
        ['get', route('admin.configuracion.edit', 'empresa')],
    ];

    foreach ($rutas as [$metodo, $url]) {
        $this->actingAs($cliente)->{$metodo}($url)->assertForbidden();
    }
});

test('a user editor cannot change the email of an account with permissions they do not hold', function () {
    Notification::fake();
    Rol::query()->create(['name' => 'editor_usuarios', 'guard_name' => 'web', 'etiqueta' => 'Editor'])
        ->syncPermissions([CatalogoPermisos::ACCESO_ERP, 'seguridad.usuarios.consultar', 'seguridad.usuarios.editar']);
    $editor = User::factory()->conRol('editor_usuarios')->create();
    $administrador = User::factory()->conRol('administrador')->create();

    $this->actingAs($editor)
        ->put(route('admin.usuarios.update', $administrador), ['name' => $administrador->name, 'email' => 'atacante@example.com'])
        ->assertForbidden();
    expect($administrador->fresh()->email)->not->toBe('atacante@example.com');

    // A una cuenta con un subconjunto de sus permisos sí la edita: el correo nuevo queda sin verificar y se avisa al anterior.
    $par = User::factory()->conRol('editor_usuarios')->create(['email' => 'par@example.com']);
    $this->actingAs($editor)
        ->put(route('admin.usuarios.update', $par), ['name' => $par->name, 'email' => 'nuevo@example.com'])
        ->assertSessionHasNoErrors();

    expect($par->fresh()->email)->toBe('nuevo@example.com')
        ->and($par->fresh()->email_verified_at)->toBeNull();
    Notification::assertSentOnDemand(CorreoCuentaCambiado::class, fn ($notificacion, array $canales, object $destino): bool => $destino->routes['mail'] === 'par@example.com');
    Notification::assertSentTo($par->fresh(), VerifyEmail::class);
});
