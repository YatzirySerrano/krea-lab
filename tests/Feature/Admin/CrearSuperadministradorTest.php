<?php

use App\Models\RegistroAuditoria;
use App\Models\User;
use App\Support\Permisos\CatalogoPermisos;
use Illuminate\Support\Facades\Hash;
use Illuminate\Testing\PendingCommand;

const CONTRASENA_VALIDA = 'Krea-Lab#2026seguro';

/**
 * Ejecuta el comando respondiendo a sus preguntas.
 */
function crearSuperadmin(string $nombre, string $correo, string $contrasena, ?string $confirmacion = null): PendingCommand
{
    return test()->artisan('krea:crear-superadministrador')
        ->expectsQuestion('Nombre completo', $nombre)
        ->expectsQuestion('Correo electrónico', $correo)
        ->expectsQuestion('Contraseña (mínimo 12 caracteres, mayúsculas, minúsculas, números y símbolos)', $contrasena)
        ->expectsQuestion('Confirma la contraseña', $confirmacion ?? $contrasena);
}

test('it creates a verified, active superadministrator', function () {
    crearSuperadmin('Dirección KREA', 'Direccion@KreaLab.test', CONTRASENA_VALIDA)
        ->expectsOutputToContain('Superadministrador creado: direccion@krealab.test')
        ->assertSuccessful();

    $usuario = User::query()->where('email', 'direccion@krealab.test')->sole();

    expect($usuario->esSuperadministrador())->toBeTrue()
        ->and($usuario->activo)->toBeTrue()
        ->and($usuario->email_verified_at)->not->toBeNull()
        ->and($usuario->getRoleNames()->all())->toBe([CatalogoPermisos::ROL_SUPERADMINISTRADOR]);
});

test('the password is stored hashed and never written to the audit log', function () {
    crearSuperadmin('Dirección KREA', 'direccion@krealab.test', CONTRASENA_VALIDA)->assertSuccessful();

    $usuario = User::query()->where('email', 'direccion@krealab.test')->sole();
    $auditoria = RegistroAuditoria::query()->where('entidad_id', (string) $usuario->id)->get();

    expect($usuario->getAttributes()['password'])->not->toBe(CONTRASENA_VALIDA)
        ->and(Hash::check(CONTRASENA_VALIDA, $usuario->password))->toBeTrue()
        ->and($auditoria)->not->toBeEmpty()
        ->and($auditoria->toJson())->not->toContain(CONTRASENA_VALIDA)
        ->and($auditoria->firstWhere('accion', 'asignar_rol')?->origen)->toBe('consola');
});

test('weak passwords are rejected', function (string $contrasena) {
    crearSuperadmin('Dirección', 'direccion@krealab.test', $contrasena)->assertFailed();

    expect(User::query()->count())->toBe(0);
})->with([
    'corta' => 'Ab1#corta',
    'sin símbolos' => 'SinSimbolos12345',
    'sin mayúsculas' => 'sin-mayusculas-123#',
    'sin números' => 'Sin-Numeros-Aqui#',
]);

test('mismatched confirmation is rejected', function () {
    crearSuperadmin('Dirección', 'direccion@krealab.test', CONTRASENA_VALIDA, 'Otra-Contrasena#2026')
        ->assertFailed();

    expect(User::query()->count())->toBe(0);
});

test('invalid email is rejected', function () {
    crearSuperadmin('Dirección', 'no-es-correo', CONTRASENA_VALIDA)
        ->expectsOutputToContain('correo electrónico')
        ->assertFailed();
});

test('duplicate emails are rejected regardless of case', function () {
    User::factory()->create(['email' => 'direccion@krealab.test']);

    crearSuperadmin('Dirección', 'DIRECCION@krealab.test', CONTRASENA_VALIDA)->assertFailed();

    expect(User::query()->where('email', 'direccion@krealab.test')->sole()->esSuperadministrador())->toBeFalse();
});

test('it refuses to run without an interactive terminal', function () {
    $this->artisan('krea:crear-superadministrador', ['--no-interaction' => true])
        ->expectsOutputToContain('requiere una terminal interactiva')
        ->assertFailed();

    expect(User::query()->count())->toBe(0);
});
