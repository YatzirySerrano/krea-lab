<?php

use App\Models\RegistroAuditoria;
use App\Models\User;
use App\Services\Auditoria\RegistradorAuditoria;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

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

test('audit records are immutable through the model', function () {
    $registro = app(RegistradorAuditoria::class)->registrar('crear', 'seguridad');

    expect(fn () => $registro->update(['accion' => 'otra']))->toThrow(LogicException::class)
        ->and(fn () => $registro->delete())->toThrow(LogicException::class);
});

test('mass operations on the audit log are rejected by the query builder', function () {
    app(RegistradorAuditoria::class)->registrar('crear', 'seguridad');

    expect(fn () => RegistroAuditoria::query()->where('modulo', 'seguridad')->update(['accion' => 'x']))->toThrow(LogicException::class)
        ->and(fn () => RegistroAuditoria::query()->delete())->toThrow(LogicException::class)
        ->and(fn () => RegistroAuditoria::query()->truncate())->toThrow(LogicException::class)
        ->and(fn () => RegistroAuditoria::query()->increment('id'))->toThrow(LogicException::class);
});

test('direct database statements cannot alter or delete audit records', function () {
    $registro = app(RegistradorAuditoria::class)->registrar('crear', 'seguridad');

    expect(fn () => DB::table('registros_auditoria')->where('id', $registro->id)->update(['accion' => 'x']))->toThrow(QueryException::class)
        ->and(fn () => DB::table('registros_auditoria')->where('id', $registro->id)->delete())->toThrow(QueryException::class)
        ->and(RegistroAuditoria::query()->find($registro->id)?->accion)->toBe('crear');
});

test('deleting a user account keeps its audit trail intact', function () {
    $usuario = User::factory()->create();
    app(RegistradorAuditoria::class)->registrar('iniciar_sesion', 'autenticacion', $usuario, usuario: $usuario);

    $usuario->delete();

    expect(RegistroAuditoria::query()->where('accion', 'iniciar_sesion')->sole()->usuario_id)->toBe($usuario->id);
});

test('retention can be configured only with its special permission and never deletes records', function () {
    $auditor = User::factory()->conRol('auditor')->create();
    $administrador = User::factory()->conRol('administrador')->create();
    app(RegistradorAuditoria::class)->registrar('crear', 'seguridad');
    $antes = RegistroAuditoria::query()->count();

    $this->actingAs($auditor)
        ->put(route('admin.configuracion.update', 'auditoria'), ['retencion_meses' => 36])
        ->assertForbidden();

    $this->actingAs($administrador)
        ->put(route('admin.configuracion.update', 'auditoria'), ['retencion_meses' => 6])
        ->assertSessionHasErrors('retencion_meses');

    $this->actingAs($administrador)
        ->put(route('admin.configuracion.update', 'auditoria'), ['retencion_meses' => 36])
        ->assertSessionHasNoErrors();

    expect(RegistroAuditoria::query()->count())->toBe($antes + 1);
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

test('audit records carry the correlation id returned in the response header', function () {
    $administrador = User::factory()->conRol('administrador')->create();
    $ventas = User::factory()->conRol('ventas')->create();

    $respuesta = $this->actingAs($administrador)
        ->put(route('admin.usuarios.update', $ventas), [
            'name' => 'Nombre Nuevo',
            'email' => $ventas->email,
        ]);

    $ids = RegistroAuditoria::query()->where('entidad_id', (string) $ventas->id)->where('created_at', '>=', now()->subMinute())
        ->where('accion', 'editar')->pluck('id_correlacion')->unique();

    expect($ids)->toHaveCount(1)
        ->and($ids->first())->toBe($respuesta->headers->get('X-Correlation-Id'));
});

test('the audit log can be filtered by module', function () {
    $auditor = User::factory()->conRol('auditor')->create();
    app(RegistradorAuditoria::class)->registrar('editar', 'modulo_de_prueba', descripcion: 'Cambio de prueba');

    $this->actingAs($auditor)
        ->get(route('admin.auditoria.index', ['modulo' => 'modulo_de_prueba']))
        ->assertInertia(fn ($page) => $page
            ->component('admin/auditoria/Index')
            ->has('registros.data', 1)
            ->where('registros.data.0.descripcion', 'Cambio de prueba'),
        );
});

test('cost values in the audit log are hidden from auditors without cost permissions', function () {
    $auditor = User::factory()->conRol('auditor')->create();
    $administrador = User::factory()->conRol('administrador')->create();
    $registro = app(RegistradorAuditoria::class)->registrar(
        'editar', 'catalogo',
        valoresAnteriores: ['costo_estimado_centavos' => 9000, 'nombre' => 'Termo'],
        valoresNuevos: ['costo_estimado_centavos' => 9500, 'nombre' => 'Termo'],
    );

    $this->actingAs($auditor)->get(route('admin.auditoria.show', $registro))
        ->assertInertia(fn ($page) => $page->where('registro.cambios', fn ($cambios) => collect($cambios)->firstWhere('campo', 'costo_estimado_centavos')['nuevo'] === '[Restringido: requiere permiso de costos]'
            && collect($cambios)->firstWhere('campo', 'nombre')['nuevo'] === 'Termo'));

    $this->actingAs($administrador)->get(route('admin.auditoria.show', $registro))
        ->assertInertia(fn ($page) => $page->where('registro.cambios', fn ($cambios) => collect($cambios)->firstWhere('campo', 'costo_estimado_centavos')['nuevo'] === 9500));
});
