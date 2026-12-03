<?php

use App\Http\Requests\Admin\Configuracion\GuardarImpuestoRequest;
use App\Models\ArticuloInventario;
use App\Models\CategoriaMaterial;
use App\Models\Impuesto;
use App\Models\Material;
use App\Models\Producto;
use App\Models\UnidadMedida;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

dataset('catalogos', [
    'unidades' => ['admin.configuracion.unidades.index', 'admin.configuracion.unidades.store'],
    'impuestos' => ['admin.configuracion.impuestos.index', 'admin.configuracion.impuestos.store'],
    'categorías de materiales' => ['admin.configuracion.categorias.index', 'admin.configuracion.categorias.store'],
]);

test('catalog screens require the catalogs permission', function (string $rutaIndice, string $rutaGuardar) {
    $ventas = User::factory()->conRol('ventas')->create();
    $administrador = User::factory()->conRol('administrador')->create();

    $this->actingAs($ventas)->get(route($rutaIndice))->assertForbidden();
    $this->actingAs($ventas)->post(route($rutaGuardar), ['nombre' => 'X'])->assertForbidden();
    $this->actingAs($administrador)->get(route($rutaIndice))->assertOk();
})->with('catalogos');

test('a user with only the catalogs permission can manage catalogs but not folios', function () {
    $usuario = User::factory()->conRol('ventas')->create();
    $usuario->givePermissionTo('configuracion.catalogos.gestionar');

    $this->actingAs($usuario)->get(route('admin.configuracion.impuestos.index'))->assertOk();
    $this->actingAs($usuario)->get(route('admin.configuracion.folios.index'))->assertForbidden();
});

test('units are stored with a lowercase unique key and a positive factor', function () {
    $administrador = User::factory()->conRol('administrador')->create();

    $this->actingAs($administrador)
        ->post(route('admin.configuracion.unidades.store'), [
            'nombre' => 'Rollo', 'clave' => ' ROLLO ', 'magnitud' => 'unidad', 'factor_base' => '1', 'decimales' => 0, 'activo' => true,
        ])
        ->assertSessionHasNoErrors();

    expect(UnidadMedida::query()->where('clave', 'rollo')->sole()->factor_base)->toBe('1.000000');

    $this->actingAs($administrador)
        ->post(route('admin.configuracion.unidades.store'), [
            'nombre' => 'Otro', 'clave' => 'Rollo', 'magnitud' => 'unidad', 'factor_base' => '0', 'decimales' => 7, 'activo' => true,
        ])
        ->assertSessionHasErrors(['clave', 'factor_base', 'decimales']);
});

test('a unit used in inventory cannot be deleted nor change its factor, but can be deactivated', function () {
    $administrador = User::factory()->conRol('administrador')->create();
    $gramo = UnidadMedida::query()->where('clave', 'g')->sole();
    ArticuloInventario::factory()->create(['unidad_medida_id' => $gramo->id]);

    $this->actingAs($administrador)
        ->delete(route('admin.configuracion.unidades.destroy', $gramo))
        ->assertSessionHasErrors('registro');

    $datos = ['nombre' => 'Gramo', 'clave' => 'g', 'magnitud' => 'masa', 'decimales' => 2, 'activo' => false];

    $this->actingAs($administrador)
        ->put(route('admin.configuracion.unidades.update', $gramo), [...$datos, 'factor_base' => '2'])
        ->assertSessionHasErrors('factor_base');

    $this->actingAs($administrador)
        ->put(route('admin.configuracion.unidades.update', $gramo), [...$datos, 'factor_base' => '1.000000'])
        ->assertSessionHasNoErrors();

    expect($gramo->fresh())->not->toBeNull()
        ->and($gramo->fresh()?->activo)->toBeFalse();
});

test('an unused unit can be deleted', function () {
    $administrador = User::factory()->conRol('administrador')->create();
    $hora = UnidadMedida::query()->where('clave', 'h')->sole();

    $this->actingAs($administrador)
        ->delete(route('admin.configuracion.unidades.destroy', $hora))
        ->assertSessionHasNoErrors();

    expect(UnidadMedida::query()->whereKey($hora->id)->exists())->toBeFalse();
});

test('tax rates entered as percentages are stored as exact fractions', function (string $porcentaje, string $tasa) {
    $administrador = User::factory()->conRol('administrador')->create();

    $this->actingAs($administrador)
        ->post(route('admin.configuracion.impuestos.store'), [
            'nombre' => 'Impuesto capturado', 'clave' => 'imp-prueba', 'tipo' => 'traslado', 'porcentaje' => $porcentaje, 'activo' => true,
        ])
        ->assertSessionHasNoErrors();

    expect(Impuesto::query()->where('clave', 'IMP-PRUEBA')->sole()->tasa)->toBe($tasa)
        ->and(GuardarImpuestoRequest::porcentajeATasa($porcentaje))->toBe($tasa);
})->with([
    'dieciséis' => ['16', '0.160000'],
    'ocho punto cinco' => ['8.5', '0.085000'],
    'cero' => ['0', '0.000000'],
    'cien' => ['100', '1.000000'],
    'cuatro decimales' => ['10.6667', '0.106667'],
]);

test('tax rates outside 0 to 100 are rejected', function (string $porcentaje) {
    $administrador = User::factory()->conRol('administrador')->create();

    $this->actingAs($administrador)
        ->post(route('admin.configuracion.impuestos.store'), [
            'nombre' => 'Inválido', 'clave' => 'INVALIDO', 'tipo' => 'traslado', 'porcentaje' => $porcentaje, 'activo' => true,
        ])
        ->assertSessionHasErrors('porcentaje');
})->with(['100.01', '-1', 'abc', '16.12345']);

test('tax index shows the stored rate as a percentage', function () {
    $administrador = User::factory()->conRol('administrador')->create();
    Impuesto::factory()->create(['tasa' => '0.085000']);

    $this->actingAs($administrador)
        ->get(route('admin.configuracion.impuestos.index'))
        ->assertInertia(fn (Assert $pagina) => $pagina
            ->component('admin/configuracion/impuestos/Index')
            ->where('impuestos.0.porcentaje', '8.5'));
});

test('a tax assigned to products cannot be deleted', function () {
    $administrador = User::factory()->conRol('administrador')->create();
    $usado = Impuesto::factory()->create();
    $libre = Impuesto::factory()->create();
    Producto::factory()->create(['impuesto_id' => $usado->id]);

    $this->actingAs($administrador)
        ->delete(route('admin.configuracion.impuestos.destroy', $usado))
        ->assertSessionHasErrors('registro');
    $this->actingAs($administrador)
        ->delete(route('admin.configuracion.impuestos.destroy', $libre))
        ->assertSessionHasNoErrors();

    expect(Impuesto::query()->whereKey($usado->id)->exists())->toBeTrue()
        ->and(Impuesto::query()->whereKey($libre->id)->exists())->toBeFalse();
});

test('material categories have unique names and cannot be deleted while in use', function () {
    $administrador = User::factory()->conRol('administrador')->create();

    $this->actingAs($administrador)
        ->post(route('admin.configuracion.categorias.store'), ['nombre' => 'Filamentos', 'activo' => true])
        ->assertSessionHasNoErrors();
    $this->actingAs($administrador)
        ->post(route('admin.configuracion.categorias.store'), ['nombre' => 'Filamentos', 'activo' => true])
        ->assertSessionHasErrors('nombre');

    $categoria = CategoriaMaterial::query()->where('nombre', 'Filamentos')->sole();
    Material::factory()->create(['categoria_material_id' => $categoria->id]);

    $this->actingAs($administrador)
        ->delete(route('admin.configuracion.categorias.destroy', $categoria))
        ->assertSessionHasErrors('registro');

    expect(CategoriaMaterial::query()->whereKey($categoria->id)->exists())->toBeTrue();
});

test('the configuration hub lists only the sections the user can open', function () {
    $auditor = User::factory()->conRol('auditor')->create();
    $ventas = User::factory()->conRol('ventas')->create();

    $this->actingAs($auditor)
        ->get(route('admin.configuracion.index'))
        ->assertInertia(fn (Assert $pagina) => $pagina
            ->component('admin/configuracion/Index')
            ->where('secciones.0.clave', 'empresa')
            ->where('secciones.1.clave', 'auditoria')
            ->count('secciones', 2));

    $this->actingAs($ventas)->get(route('admin.configuracion.index'))->assertForbidden();
});
