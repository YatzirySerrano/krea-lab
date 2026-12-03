<?php

use App\Models\RegistroAuditoria;
use App\Models\SecuenciaFolio;
use App\Models\User;
use App\Services\Folios\GeneradorFolios;
use Inertia\Testing\AssertableInertia as Assert;

test('folio series require their permission', function () {
    $usuario = User::factory()->conRol('ventas')->create();
    $usuario->givePermissionTo('configuracion.catalogos.gestionar');
    $secuencia = SecuenciaFolio::query()->where('clave', 'orden_compra')->sole();

    $this->actingAs($usuario)->get(route('admin.configuracion.folios.index'))->assertForbidden();
    $this->actingAs($usuario)
        ->put(route('admin.configuracion.folios.update', $secuencia), ['prefijo' => 'X-', 'longitud' => 4, 'siguiente_numero' => 9])
        ->assertForbidden();
});

test('the index previews the next folio', function () {
    $administrador = User::factory()->conRol('administrador')->create();

    $this->actingAs($administrador)
        ->get(route('admin.configuracion.folios.index'))
        ->assertInertia(fn (Assert $pagina) => $pagina
            ->component('admin/configuracion/folios/Index')
            ->where('secuencias', fn ($secuencias) => collect($secuencias)->firstWhere('clave', 'orden_compra')['siguiente_folio'] === 'OC-000001'));
});

test('folio format and next number can be updated, audited, and the generator follows it', function () {
    $administrador = User::factory()->conRol('administrador')->create();
    $secuencia = SecuenciaFolio::query()->where('clave', 'orden_compra')->sole();

    $this->actingAs($administrador)
        ->put(route('admin.configuracion.folios.update', $secuencia), ['prefijo' => 'oc-26-', 'longitud' => 4, 'siguiente_numero' => 120])
        ->assertSessionHasNoErrors();

    expect(app(GeneradorFolios::class)->siguiente('orden_compra'))->toBe('OC-26-0120')
        ->and(RegistroAuditoria::query()
            ->where('entidad_tipo', $secuencia->getMorphClass())
            ->where('entidad_id', (string) $secuencia->id)
            ->where('accion', 'editar')
            ->sole()->valores_nuevos)
        ->toMatchArray(['prefijo' => 'OC-26-', 'longitud' => 4, 'siguiente_numero' => 120]);
});

test('the next number can never decrease, even after the generator advanced it', function () {
    $administrador = User::factory()->conRol('administrador')->create();
    $secuencia = SecuenciaFolio::query()->where('clave', 'orden_compra')->sole();

    app(GeneradorFolios::class)->siguiente('orden_compra');
    app(GeneradorFolios::class)->siguiente('orden_compra');

    $this->actingAs($administrador)
        ->put(route('admin.configuracion.folios.update', $secuencia), ['prefijo' => 'OC-', 'longitud' => 6, 'siguiente_numero' => 2])
        ->assertSessionHasErrors('siguiente_numero');

    expect($secuencia->fresh()?->siguiente_numero)->toBe(3);

    $this->actingAs($administrador)
        ->put(route('admin.configuracion.folios.update', $secuencia), ['prefijo' => 'OC-', 'longitud' => 6, 'siguiente_numero' => 3])
        ->assertSessionHasNoErrors();
});

test('folio format is validated', function () {
    $administrador = User::factory()->conRol('administrador')->create();
    $secuencia = SecuenciaFolio::query()->where('clave', 'orden_compra')->sole();

    $this->actingAs($administrador)
        ->put(route('admin.configuracion.folios.update', $secuencia), ['prefijo' => 'OC_Ñ', 'longitud' => 2, 'siguiente_numero' => 0])
        ->assertSessionHasErrors(['prefijo', 'longitud', 'siguiente_numero']);

    $this->actingAs($administrador)
        ->put(route('admin.configuracion.folios.update', $secuencia), ['prefijo' => '', 'longitud' => 12, 'siguiente_numero' => 1])
        ->assertSessionHasNoErrors();

    expect($secuencia->fresh()?->prefijo)->toBe('');
});
