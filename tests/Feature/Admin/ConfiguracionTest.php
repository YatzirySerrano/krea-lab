<?php

use App\Models\RegistroAuditoria;
use App\Models\User;
use App\Services\Configuracion\ServicioConfiguracion;

test('company settings require their permissions', function () {
    $ventas = User::factory()->conRol('ventas')->create();
    $auditor = User::factory()->conRol('auditor')->create();

    $this->actingAs($ventas)->get(route('admin.configuracion.edit', 'empresa'))->assertForbidden();
    $this->actingAs($auditor)->get(route('admin.configuracion.edit', 'empresa'))->assertOk();
    $this->actingAs($auditor)
        ->put(route('admin.configuracion.update', 'empresa'), ['nombre_comercial' => 'X'])
        ->assertForbidden();
});

test('undeclared groups do not exist', function () {
    $administrador = User::factory()->conRol('administrador')->create();

    $this->actingAs($administrador)->get(route('admin.configuracion.edit', 'servidor'))->assertNotFound();
});

test('company settings are validated, saved and audited only when they change', function () {
    $administrador = User::factory()->conRol('administrador')->create();

    $this->actingAs($administrador)
        ->put(route('admin.configuracion.update', 'empresa'), ['rfc' => 'NO-ES-RFC'])
        ->assertSessionHasErrors('rfc');

    $this->actingAs($administrador)
        ->put(route('admin.configuracion.update', 'empresa'), [
            'nombre_comercial' => 'KREA LAB',
            'rfc' => 'kla240101ab1',
            'clave_no_declarada' => 'ignorada',
        ])
        ->assertSessionHasNoErrors();

    $this->actingAs($administrador)
        ->put(route('admin.configuracion.update', 'empresa'), ['nombre_comercial' => 'KREA LAB'])
        ->assertSessionHasNoErrors();

    $servicio = app(ServicioConfiguracion::class);

    expect($servicio->obtener('empresa', 'nombre_comercial'))->toBe('KREA LAB')
        ->and($servicio->obtener('empresa', 'rfc'))->toBe('KLA240101AB1')
        ->and(RegistroAuditoria::query()->where('contexto->grupo', 'empresa')->count())->toBe(1)
        ->and(RegistroAuditoria::query()->where('contexto->grupo', 'empresa')->sole()->valores_nuevos)
        ->toEqual(['nombre_comercial' => 'KREA LAB', 'rfc' => 'KLA240101AB1']);
});
