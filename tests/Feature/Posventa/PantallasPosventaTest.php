<?php

use App\Models\PoliticaPosventa;
use App\Models\User;
use App\Support\Permisos\CatalogoPermisos;

test('erp posventa screens render for authorised staff', function (string $ruta, string $componente) {
    $this->actingAs(User::factory()->conRol(CatalogoPermisos::ROL_SUPERADMINISTRADOR)->create())
        ->get(route($ruta))
        ->assertOk()
        ->assertInertia(fn ($pagina) => $pagina->component($componente));
})->with([
    ['admin.posventa.devoluciones.index', 'admin/posventa/devoluciones/Index'],
    ['admin.posventa.devoluciones.create', 'admin/posventa/devoluciones/Crear'],
    ['admin.posventa.garantias.index', 'admin/posventa/garantias/Index'],
    ['admin.posventa.garantias.create', 'admin/posventa/garantias/Crear'],
    ['admin.posventa.politicas.edit', 'admin/posventa/Politicas'],
    ['admin.comercial.cotizaciones.index', 'admin/comercial/cotizaciones/Index'],
    ['admin.comercial.cotizaciones.create', 'admin/comercial/cotizaciones/Formulario'],
]);

test('portal posventa screens render for a customer without a linked client record', function (string $ruta, string $componente) {
    $this->actingAs(User::factory()->conRol(CatalogoPermisos::ROL_CLIENTE)->create())
        ->get(route($ruta))
        ->assertOk()
        ->assertInertia(fn ($pagina) => $pagina->component($componente));
})->with([
    ['cuenta.devoluciones.index', 'cuenta/devoluciones/Index'],
    ['cuenta.devoluciones.create', 'cuenta/devoluciones/Crear'],
    ['cuenta.garantias.index', 'cuenta/garantias/Index'],
    ['cuenta.cotizaciones.index', 'cuenta/cotizaciones/Index'],
]);

test('customers and staff without permission cannot open the erp screens', function () {
    $this->actingAs(User::factory()->conRol(CatalogoPermisos::ROL_CLIENTE)->create())
        ->get(route('admin.posventa.devoluciones.index'))
        ->assertForbidden();
});

test('the policy is saved from the erp and validated', function () {
    $this->actingAs(User::factory()->conRol(CatalogoPermisos::ROL_SUPERADMINISTRADOR)->create())
        ->put(route('admin.posventa.politicas.update'), ['dias_ventana_devolucion' => 15, 'regla_personalizados' => 'solo_defecto', 'dias_garantia' => 0])
        ->assertSessionHasErrors('dias_garantia');

    $this->actingAs(User::factory()->conRol(CatalogoPermisos::ROL_SUPERADMINISTRADOR)->create())
        ->put(route('admin.posventa.politicas.update'), ['dias_ventana_devolucion' => 15, 'regla_personalizados' => 'solo_defecto'])
        ->assertSessionHasNoErrors();

    expect(PoliticaPosventa::vigente()->dias_ventana_devolucion)->toBe(15)
        ->and(PoliticaPosventa::vigente()->dias_garantia)->toBeNull();
});
