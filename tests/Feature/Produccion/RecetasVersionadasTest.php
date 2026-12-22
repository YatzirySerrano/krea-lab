<?php

require_once __DIR__.'/Ayudantes.php';

use App\Enums\EstadoVersionReceta;
use App\Models\Material;
use App\Models\Producto;
use App\Models\Receta;
use App\Models\UnidadMedida;
use App\Models\VersionReceta;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->editor = personalProduccionCon(['produccion.recetas.consultar', 'produccion.recetas.editar', 'produccion.recetas.activar']);
    $this->gramo = UnidadMedida::query()->firstOrCreate(['clave' => 'g'], ['nombre' => 'Gramo', 'magnitud' => 'masa', 'factor_base' => '1']);
    $this->material = Material::factory()->create()->articulo()->firstOrFail();
    $this->material->forceFill(['unidad_medida_id' => $this->gramo->id])->save();
});

/**
 * Crea una receta con su versión 1 en borrador vía HTTP y devuelve la versión.
 */
function crearRecetaConComponente(object $prueba): VersionReceta
{
    $producto = Producto::factory()->create();
    $prueba->actingAs($prueba->editor)
        ->post(route('admin.produccion.recetas.store'), ['producto_id' => $producto->id, 'nombre' => 'Llavero'])
        ->assertSessionHasNoErrors();

    $version = VersionReceta::query()->latest('id')->firstOrFail();

    $prueba->actingAs($prueba->editor)
        ->post(route('admin.produccion.componentes.store', $version), [
            'tipo' => 'material', 'articulo_inventario_id' => $prueba->material->id, 'cantidad' => '25', 'unidad_medida_id' => $prueba->gramo->id, 'merma_porcentaje' => '3',
        ])
        ->assertSessionHasNoErrors();

    return $version;
}

test('creating a recipe opens version 1 as an editable draft', function () {
    $version = crearRecetaConComponente($this);

    expect($version->numero)->toBe(1)
        ->and($version->estado)->toBe(EstadoVersionReceta::Borrador)
        ->and($version->componentes()->sole()->cantidad)->toBe('25.0000');
});

test('an active version cannot be edited and a new version leaves the previous one intact', function () {
    $v1 = crearRecetaConComponente($this);
    $this->actingAs($this->editor)->post(route('admin.produccion.versiones.activar', $v1))->assertSessionHasNoErrors();
    $componente = $v1->componentes()->sole();

    $this->actingAs($this->editor)
        ->put(route('admin.produccion.componentes.update', [$v1, $componente]), [
            'tipo' => 'material', 'articulo_inventario_id' => $this->material->id, 'cantidad' => '99', 'unidad_medida_id' => $this->gramo->id,
        ])
        ->assertSessionHasErrors('version');

    $this->actingAs($this->editor)->post(route('admin.produccion.versiones.store', $v1->receta_id), ['base_version_id' => $v1->id]);
    $v2 = VersionReceta::query()->where('numero', 2)->sole();

    $this->actingAs($this->editor)
        ->put(route('admin.produccion.componentes.update', [$v2, $v2->componentes()->sole()]), [
            'tipo' => 'material', 'articulo_inventario_id' => $this->material->id, 'cantidad' => '30', 'unidad_medida_id' => $this->gramo->id,
        ])
        ->assertSessionHasNoErrors();
    $this->actingAs($this->editor)->post(route('admin.produccion.versiones.activar', $v2))->assertSessionHasNoErrors();

    expect($v1->fresh()?->estado)->toBe(EstadoVersionReceta::Retirada)
        ->and($v1->componentes()->sole()->cantidad)->toBe('25.0000')
        ->and($v2->fresh()?->estado)->toBe(EstadoVersionReceta::Activa)
        ->and($v2->componentes()->sole()->cantidad)->toBe('30.0000')
        ->and(Receta::query()->sole()->versionActiva?->id)->toBe($v2->id);
});

test('a draft used by production becomes immutable and cannot be deleted', function () {
    $version = crearRecetaConComponente($this);
    $version->marcarUsada();

    $this->actingAs($this->editor)->delete(route('admin.produccion.versiones.destroy', $version))->assertSessionHasErrors('version');
    $this->actingAs($this->editor)->delete(route('admin.produccion.componentes.destroy', [$version, $version->componentes()->sole()]))->assertSessionHasErrors('version');

    expect(fn () => $version->componentes()->sole()->update(['cantidad' => '1']))->toThrow(LogicException::class)
        ->and(VersionReceta::query()->whereKey($version->id)->exists())->toBeTrue();
});

test('activating a version requires the sensitive activation permission', function () {
    $version = crearRecetaConComponente($this);

    $this->actingAs(personalProduccionCon(['produccion.recetas.consultar', 'produccion.recetas.editar']))
        ->post(route('admin.produccion.versiones.activar', $version))
        ->assertForbidden();

    expect($version->fresh()?->estado)->toBe(EstadoVersionReceta::Borrador);
});

test('a component unit must be convertible to the article unit', function () {
    $version = crearRecetaConComponente($this);
    $pieza = UnidadMedida::query()->firstOrCreate(['clave' => 'pza'], ['nombre' => 'Pieza', 'magnitud' => 'unidad', 'factor_base' => '1']);

    $this->actingAs($this->editor)
        ->post(route('admin.produccion.componentes.store', $version), [
            'tipo' => 'material', 'articulo_inventario_id' => $this->material->id, 'cantidad' => '1', 'unidad_medida_id' => $pieza->id,
        ])
        ->assertSessionHasErrors('unidad_medida_id');
});

test('only one active recipe per product or variant can exist', function () {
    $producto = Producto::factory()->create();
    $this->actingAs($this->editor)->post(route('admin.produccion.recetas.store'), ['producto_id' => $producto->id, 'nombre' => 'A'])->assertSessionHasNoErrors();
    $this->actingAs($this->editor)->post(route('admin.produccion.recetas.store'), ['producto_id' => $producto->id, 'nombre' => 'B'])->assertSessionHasErrors('producto_id');
});

test('recipe pages never expose costs', function () {
    $version = crearRecetaConComponente($this);
    $lector = personalProduccionCon(['produccion.recetas.consultar']);

    $respuesta = $this->actingAs($lector)->get(route('admin.produccion.versiones.show', $version))
        ->assertOk()
        ->assertInertia(fn (Assert $pagina) => $pagina->component('admin/produccion/versiones/Editor')->where('permisos.editar', false)->where('opciones', null));

    expect(json_encode($respuesta->viewData('page')['props']))->not->toContain('costo');

    $this->actingAs($lector)->get(route('admin.produccion.costeo.show', $version->receta_id))->assertForbidden();
    $this->actingAs($lector)->get(route('admin.produccion.tarifas.index'))->assertForbidden();
});
