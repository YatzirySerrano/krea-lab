<?php

use App\Models\RegistroAuditoria;
use App\Models\User;
use App\Services\Auditoria\RegistradorAuditoria;

test('audit log requires its permission', function () {
    $ventas = User::factory()->conRol('ventas')->create();
    $auditor = User::factory()->conRol('auditor')->create();

    $this->actingAs($ventas)->get(route('admin.auditoria.index'))->assertForbidden();
    $this->actingAs($auditor)->get(route('admin.auditoria.index'))->assertOk();
});

test('sensitive values are never stored in the audit log', function () {
    $registro = app(RegistradorAuditoria::class)->registrar(
        accion: 'editar',
        modulo: 'configuracion',
        valoresNuevos: [
            'llave_privada' => 'sk_live_123',
            'password' => 'secreta',
            'openpay' => ['api_key' => 'abc', 'modo' => 'sandbox'],
            'nombre' => 'KREA LAB',
        ],
    );

    expect($registro->valores_nuevos)->toBe([
        'llave_privada' => RegistradorAuditoria::VALOR_OCULTO,
        'password' => RegistradorAuditoria::VALOR_OCULTO,
        'openpay' => ['api_key' => RegistradorAuditoria::VALOR_OCULTO, 'modo' => 'sandbox'],
        'nombre' => 'KREA LAB',
    ]);
});

test('audit records are immutable', function () {
    $registro = app(RegistradorAuditoria::class)->registrar('crear', 'seguridad');

    expect(fn () => $registro->update(['accion' => 'otra']))->toThrow(LogicException::class)
        ->and(fn () => $registro->delete())->toThrow(LogicException::class);
});

test('logins and failed attempts are recorded without credentials', function () {
    $usuario = User::factory()->create();

    $this->post(route('login.store'), ['email' => $usuario->email, 'password' => 'incorrecta']);
    $this->post(route('login.store'), ['email' => $usuario->email, 'password' => 'password']);

    $fallido = RegistroAuditoria::query()->where('accion', 'inicio_fallido')->sole();

    expect($fallido->contexto)->toBe(['correo' => $usuario->email])
        ->and(json_encode($fallido->toArray()))->not->toContain('incorrecta')
        ->and(RegistroAuditoria::query()->where('accion', 'iniciar_sesion')->where('usuario_id', $usuario->id)->exists())->toBeTrue()
        ->and($usuario->refresh()->ultimo_acceso_en)->not->toBeNull();
});

test('records from one request share the correlation id returned in the response header', function () {
    $administrador = User::factory()->conRol('administrador')->create();
    $ventas = User::factory()->conRol('ventas')->create();

    $respuesta = $this->actingAs($administrador)
        ->put(route('admin.usuarios.update', $ventas), [
            'name' => 'Nombre Nuevo',
            'email' => $ventas->email,
            'roles' => ['ventas', 'compras'],
        ]);

    $ids = RegistroAuditoria::query()->where('entidad_id', (string) $ventas->id)->where('created_at', '>=', now()->subMinute())
        ->whereIn('accion', ['editar', 'asignar_rol'])->pluck('id_correlacion')->unique();

    expect($ids)->toHaveCount(1)
        ->and($ids->first())->toBe($respuesta->headers->get('X-Correlation-Id'));
});

test('the audit log can be filtered by module', function () {
    $auditor = User::factory()->conRol('auditor')->create();
    app(RegistradorAuditoria::class)->registrar('editar', 'configuracion', descripcion: 'Cambio de configuración');

    $this->actingAs($auditor)
        ->get(route('admin.auditoria.index', ['modulo' => 'configuracion']))
        ->assertInertia(fn ($page) => $page
            ->component('admin/auditoria/Index')
            ->has('registros.data', 1)
            ->where('registros.data.0.descripcion', 'Cambio de configuración'),
        );
});
