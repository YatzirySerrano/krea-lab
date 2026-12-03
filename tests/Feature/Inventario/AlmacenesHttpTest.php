<?php

use App\Enums\TipoMovimientoInventario;
use App\Models\Almacen;
use App\Models\Material;
use App\Models\Rol;
use App\Models\User;
use App\Services\Inventario\ServicioInventario;
use App\Support\Permisos\CatalogoPermisos;
use Illuminate\Support\Str;

if (! function_exists('personalInventarioCon')) {
    /**
     * Usuario interno con exactamente los permisos indicados (además del acceso al ERP).
     *
     * @param  list<string>  $permisos
     */
    function personalInventarioCon(array $permisos): User
    {
        $nombre = 'prueba_'.Str::lower(Str::random(8));
        Rol::query()->create(['name' => $nombre, 'guard_name' => 'web', 'etiqueta' => $nombre])
            ->syncPermissions([CatalogoPermisos::ACCESO_ERP, ...$permisos]);

        return User::factory()->conRol($nombre)->create();
    }
}

beforeEach(function () {
    $this->gestor = personalInventarioCon(['inventario.almacenes.gestionar']);
});

test('only one warehouse is the default: marking another one unsets the previous', function () {
    $this->actingAs($this->gestor)
        ->post(route('admin.inventario.almacenes.store'), ['nombre' => 'Taller', 'clave' => 'taller'])
        ->assertSessionHasNoErrors();

    $taller = Almacen::query()->where('clave', 'TALLER')->sole();
    expect($taller->es_predeterminado)->toBeTrue();

    $this->actingAs($this->gestor)
        ->post(route('admin.inventario.almacenes.store'), ['nombre' => 'Bodega', 'clave' => 'BOD', 'es_predeterminado' => true])
        ->assertSessionHasNoErrors();

    expect($taller->fresh()->es_predeterminado)->toBeFalse()
        ->and(Almacen::query()->where('es_predeterminado', true)->pluck('clave')->all())->toBe(['BOD']);

    $this->actingAs($this->gestor)
        ->put(route('admin.inventario.almacenes.update', Almacen::query()->where('clave', 'BOD')->sole()), [
            'nombre' => 'Bodega', 'clave' => 'BOD', 'es_predeterminado' => false,
        ])
        ->assertSessionHasErrors('es_predeterminado');
});

test('a warehouse with movements is deactivated instead of deleted, an unused one is deleted', function () {
    Almacen::factory()->create(['es_predeterminado' => true]);
    $usado = Almacen::factory()->create();
    $vacio = Almacen::factory()->create();
    $material = Material::factory()->create();
    app(ServicioInventario::class)->registrar($material->articulo, $usado, TipoMovimientoInventario::AjustePositivo, '5', motivo: 'Conteo');

    $this->actingAs($this->gestor)->delete(route('admin.inventario.almacenes.destroy', $usado))->assertRedirect();
    $this->actingAs($this->gestor)->delete(route('admin.inventario.almacenes.destroy', $vacio))->assertRedirect();

    expect($usado->fresh()->activo)->toBeFalse()
        ->and(Almacen::query()->whereKey($vacio->id)->exists())->toBeFalse();
});

test('managing warehouses requires its permission', function () {
    $consulta = personalInventarioCon(['inventario.existencias.consultar']);

    $this->actingAs($consulta)->get(route('admin.inventario.almacenes.index'))->assertForbidden();
    $this->actingAs($consulta)
        ->post(route('admin.inventario.almacenes.store'), ['nombre' => 'X', 'clave' => 'X'])
        ->assertForbidden();

    expect(Almacen::query()->count())->toBe(0);
});
