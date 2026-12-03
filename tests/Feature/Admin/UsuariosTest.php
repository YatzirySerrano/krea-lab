<?php

use App\Models\RegistroAuditoria;
use App\Models\Rol;
use App\Models\User;
use App\Support\Permisos\CatalogoPermisos;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

beforeEach(function () {
    $this->superadmin = User::factory()->conRol(CatalogoPermisos::ROL_SUPERADMINISTRADOR)->create();
    $this->administrador = User::factory()->conRol('administrador')->create();
});

/**
 * Crea un rol de prueba con exactamente los permisos indicados.
 *
 * @param  list<string>  $permisos
 */
function rolConPermisos(string $nombre, array $permisos): Rol
{
    $rol = Rol::query()->create(['name' => $nombre, 'guard_name' => 'web', 'etiqueta' => $nombre]);
    $rol->syncPermissions([CatalogoPermisos::ACCESO_ERP, ...$permisos]);

    return $rol;
}

test('users without permission cannot list or open users', function () {
    $ventas = User::factory()->conRol('ventas')->create();

    $this->actingAs($ventas)->get(route('admin.usuarios.index'))->assertForbidden();
    $this->actingAs($ventas)->get(route('admin.usuarios.show', $this->administrador))->assertForbidden();
});

test('an administrator creates a staff user who receives a link to set the password', function () {
    Notification::fake();

    $this->actingAs($this->administrador)
        ->post(route('admin.usuarios.store'), [
            'name' => 'Ana Producción',
            'email' => 'Ana@Krealab.test',
            'roles' => ['produccion'],
        ])
        ->assertSessionHasNoErrors();

    $usuario = User::query()->where('email', 'ana@krealab.test')->sole();

    expect($usuario->hasRole('produccion'))->toBeTrue();
    Notification::assertSentTo($usuario, ResetPassword::class);
    expect(RegistroAuditoria::query()->where('accion', 'asignar_rol')->where('entidad_id', (string) $usuario->id)->exists())->toBeTrue();
});

test('creating users with roles requires the role assignment permission', function () {
    rolConPermisos('alta_personal', ['seguridad.usuarios.consultar', 'seguridad.usuarios.crear']);
    $reclutador = User::factory()->conRol('alta_personal')->create();

    $this->actingAs($reclutador)
        ->post(route('admin.usuarios.store'), ['name' => 'X', 'email' => 'x@krealab.test', 'roles' => ['ventas']])
        ->assertSessionHasErrors('roles');

    $this->actingAs($reclutador)
        ->post(route('admin.usuarios.store'), ['name' => 'Y', 'email' => 'y@krealab.test'])
        ->assertSessionHasNoErrors();

    expect(User::query()->where('email', 'y@krealab.test')->sole()->getRoleNames())->toBeEmpty();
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
        ->post(route('admin.usuarios.store'), ['name' => 'I', 'email' => 'i@krealab.test', 'roles' => ['rol_inventado']])
        ->assertSessionHasErrors('roles.0');
});

test('an administrator cannot open or change a superadministrator account', function () {
    $this->actingAs($this->administrador)
        ->put(route('admin.usuarios.update', $this->superadmin), ['name' => 'Cambio', 'email' => $this->superadmin->email])
        ->assertForbidden();

    $this->actingAs($this->administrador)
        ->put(route('admin.usuarios.roles', $this->superadmin), ['roles' => []])
        ->assertForbidden();

    $this->actingAs($this->administrador)
        ->patch(route('admin.usuarios.estado', $this->superadmin), ['activo' => false, 'motivo' => 'x'])
        ->assertForbidden();
});

test('editing user data does not touch roles', function () {
    $usuario = User::factory()->conRol('ventas')->create();

    $this->actingAs($this->administrador)
        ->put(route('admin.usuarios.update', $usuario), ['name' => 'Nuevo Nombre', 'email' => $usuario->email, 'roles' => ['inventario']])
        ->assertSessionHasNoErrors();

    expect($usuario->refresh()->name)->toBe('Nuevo Nombre')
        ->and($usuario->getRoleNames()->all())->toBe(['ventas']);
});

test('role changes are audited with previous and new roles', function () {
    $usuario = User::factory()->conRol('ventas')->create();

    $this->actingAs($this->administrador)
        ->put(route('admin.usuarios.roles', $usuario), ['roles' => ['ventas', 'inventario']])
        ->assertSessionHasNoErrors();

    $registro = RegistroAuditoria::query()->where('accion', 'asignar_rol')->where('entidad_id', (string) $usuario->id)->latest('id')->sole();

    expect($registro->valores_anteriores)->toBe(['roles' => ['ventas']])
        ->and($registro->valores_nuevos)->toBe(['roles' => ['inventario', 'ventas']])
        ->and($registro->contexto)->toBe(['roles_otorgados' => ['inventario'], 'roles_retirados' => []]);
});

test('a user who can only activate accounts can change status without editing data or roles', function () {
    rolConPermisos('control_acceso', ['seguridad.usuarios.consultar', 'seguridad.usuarios.activar']);
    $operador = User::factory()->conRol('control_acceso')->create();
    $usuario = User::factory()->conRol('ventas')->create();

    $this->actingAs($operador)
        ->get(route('admin.usuarios.show', $usuario))
        ->assertInertia(fn ($page) => $page
            ->component('admin/usuarios/Detalle')
            ->where('permisos', ['editar' => false, 'asignarRoles' => false, 'cambiarEstado' => true, 'cerrarSesiones' => false]),
        );

    $this->actingAs($operador)
        ->patch(route('admin.usuarios.estado', $usuario), ['activo' => false, 'motivo' => 'Baja temporal'])
        ->assertSessionHasNoErrors();

    $this->actingAs($operador)
        ->put(route('admin.usuarios.update', $usuario), ['name' => 'Otro', 'email' => $usuario->email])
        ->assertForbidden();

    $this->actingAs($operador)
        ->put(route('admin.usuarios.roles', $usuario), ['roles' => []])
        ->assertForbidden();

    expect($usuario->refresh()->activo)->toBeFalse();
});

test('a user who can only edit data cannot change status', function () {
    rolConPermisos('capturista', ['seguridad.usuarios.consultar', 'seguridad.usuarios.editar']);
    $capturista = User::factory()->conRol('capturista')->create();
    $usuario = User::factory()->conRol('ventas')->create();

    $this->actingAs($capturista)
        ->patch(route('admin.usuarios.estado', $usuario), ['activo' => false, 'motivo' => 'x'])
        ->assertForbidden();

    $this->actingAs($capturista)
        ->put(route('admin.usuarios.update', $usuario), ['name' => 'Corrección', 'email' => $usuario->email])
        ->assertSessionHasNoErrors();
});

test('deactivating a user requires a reason', function () {
    $usuario = User::factory()->conRol('ventas')->create();

    $this->actingAs($this->administrador)
        ->patch(route('admin.usuarios.estado', $usuario), ['activo' => false])
        ->assertSessionHasErrors('motivo');

    expect($usuario->refresh()->activo)->toBeTrue();
});

test('deactivating a user closes their sessions and is audited', function () {
    config(['session.driver' => 'database']);
    $usuario = User::factory()->conRol('ventas')->create(['remember_token' => 'token-anterior']);
    DB::table('sessions')->insert(['id' => 'sesion-1', 'user_id' => $usuario->id, 'payload' => '', 'last_activity' => time()]);

    $this->actingAs($this->administrador)
        ->patch(route('admin.usuarios.estado', $usuario), ['activo' => false, 'motivo' => 'Baja temporal']);

    $usuario->refresh();

    expect($usuario->activo)->toBeFalse()
        ->and($usuario->remember_token)->not->toBe('token-anterior')
        ->and(DB::table('sessions')->where('user_id', $usuario->id)->exists())->toBeFalse()
        ->and(RegistroAuditoria::query()->where('accion', 'desactivar')->value('motivo'))->toBe('Baja temporal');
});

test('users cannot deactivate themselves', function () {
    $this->actingAs($this->administrador)
        ->patch(route('admin.usuarios.estado', $this->administrador), ['activo' => false, 'motivo' => 'Prueba'])
        ->assertForbidden();
});

test('the last active superadministrator keeps its role and cannot be deactivated', function () {
    $this->actingAs($this->superadmin)
        ->put(route('admin.usuarios.roles', $this->superadmin), ['roles' => ['administrador']])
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

test('sessions can be closed with their own permission and the action is audited', function () {
    rolConPermisos('soporte_accesos', ['seguridad.usuarios.consultar', 'seguridad.usuarios.cerrar_sesiones']);
    $soporte = User::factory()->conRol('soporte_accesos')->create();
    $usuario = User::factory()->conRol('ventas')->create(['remember_token' => 'token-anterior']);

    $this->actingAs($soporte)
        ->delete(route('admin.usuarios.sesiones', $usuario), ['motivo' => 'Equipo extraviado'])
        ->assertSessionHasNoErrors();

    expect($usuario->refresh()->remember_token)->not->toBe('token-anterior')
        ->and($usuario->activo)->toBeTrue()
        ->and(RegistroAuditoria::query()->where('accion', 'cerrar_sesiones')->value('motivo'))->toBe('Equipo extraviado');

    $this->actingAs($this->administrador->fresh())
        ->get(route('admin.usuarios.show', $usuario))
        ->assertOk();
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
