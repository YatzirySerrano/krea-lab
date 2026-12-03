<?php

use App\Models\User;
use App\Support\Permisos\CatalogoPermisos;

pest()->group('browser');

test('login page renders without javascript errors', function () {
    visit(route('login'))
        ->assertPresent('input[name="email"]')
        ->assertPresent('input[name="password"]')
        ->assertNoSmoke();
});

test('an administrator opens the main erp pages without console errors', function () {
    $this->actingAs(User::factory()->conRol('administrador')->create());

    $paginas = visit([
        route('admin.panel'),
        route('admin.roles.index'),
        route('admin.auditoria.index'),
        route('admin.configuracion.edit', 'empresa'),
    ]);

    foreach ($paginas as $pagina) {
        $pagina->assertPresent('[data-slot="sidebar"]')->assertNoSmoke();
    }
});

test('a customer is forbidden from the erp', function () {
    $cliente = User::factory()->create();
    $cliente->assignRole(CatalogoPermisos::ROL_CLIENTE);

    $this->actingAs($cliente);

    visit(route('admin.panel'))
        ->assertSee('403')
        ->assertNotPresent('[data-slot="sidebar"]');
});

test('the module checkbox selects and clears every permission of the module', function () {
    $this->actingAs(User::factory()->conRol('administrador')->create());

    $modulo = CatalogoPermisos::modulos()['seguridad'];
    $permisosDelModulo = collect(CatalogoPermisos::permisos())->where('modulo', 'seguridad')->count();
    $totalPermisos = count(CatalogoPermisos::permisos());
    $casilla = '[aria-label="Seleccionar todos los permisos de '.$modulo.'"]';

    $pagina = visit(route('admin.roles.create'))
        ->assertAttribute($casilla, 'data-state', 'unchecked')
        ->assertSee("0 de {$totalPermisos}");

    $pagina->click($casilla)
        ->assertAttribute($casilla, 'data-state', 'checked')
        ->assertSee("{$permisosDelModulo} / {$permisosDelModulo}")
        ->assertSee("{$permisosDelModulo} de {$totalPermisos}");

    $pagina->click($casilla)
        ->assertAttribute($casilla, 'data-state', 'unchecked')
        ->assertSee("0 de {$totalPermisos}")
        ->assertNoSmoke();
});
