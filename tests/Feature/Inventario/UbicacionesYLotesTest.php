<?php

use App\Enums\TipoMovimientoInventario as Tipo;
use App\Models\Almacen;
use App\Models\Existencia;
use App\Models\LoteInventario;
use App\Models\Material;
use App\Models\Rol;
use App\Models\UbicacionAlmacen;
use App\Models\User;
use App\Services\Inventario\ServicioInventario;
use App\Support\Permisos\CatalogoPermisos;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

if (! function_exists('personalInventarioCon')) {
    /**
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
    $this->inventario = app(ServicioInventario::class);
    $this->almacen = Almacen::factory()->create();
    $this->estante = UbicacionAlmacen::factory()->for($this->almacen)->create(['codigo' => 'E-01']);
    $this->anaquel = UbicacionAlmacen::factory()->for($this->almacen)->create(['codigo' => 'A-01']);
    $this->articulo = Material::factory()->create()->articulo;
});

test('stock is kept per location while the movement balance is the warehouse total', function () {
    $this->inventario->registrar($this->articulo, $this->almacen, Tipo::InventarioInicial, '10', '20', ubicacion: $this->estante);
    $movimiento = $this->inventario->registrar($this->articulo, $this->almacen, Tipo::InventarioInicial, '4', '20', ubicacion: $this->anaquel);

    expect($movimiento->saldo_resultante)->toBe('14.0000')
        ->and($movimiento->ubicacion_almacen_id)->toBe($this->anaquel->id)
        ->and(Existencia::query()->count())->toBe(2)
        ->and($this->inventario->existenciaEnAlmacen($this->articulo, $this->almacen))->toBe('14.0000');

    expect(fn () => $this->inventario->registrar($this->articulo, $this->almacen, Tipo::AjusteNegativo, '5', ubicacion: $this->anaquel))
        ->toThrow(ValidationException::class);
});

test('a location of another warehouse is rejected', function () {
    $otra = UbicacionAlmacen::factory()->create();

    expect(fn () => $this->inventario->registrar($this->articulo, $this->almacen, Tipo::InventarioInicial, '1', '1', ubicacion: $otra))
        ->toThrow(ValidationException::class);
});

test('transfers can move stock between locations of the same warehouse', function () {
    $this->inventario->registrar($this->articulo, $this->almacen, Tipo::InventarioInicial, '10', '20', ubicacion: $this->estante);

    $this->inventario->transferir($this->articulo, $this->almacen, $this->almacen, '3', ubicacionOrigen: $this->estante, ubicacionDestino: $this->anaquel);

    expect(Existencia::query()->where('ubicacion_almacen_id', $this->anaquel->id)->sole()->cantidad)->toBe('3.0000')
        ->and(Existencia::query()->where('ubicacion_almacen_id', $this->estante->id)->sole()->cantidad)->toBe('7.0000')
        ->and($this->inventario->existenciaEnAlmacen($this->articulo, $this->almacen))->toBe('10.0000');

    expect(fn () => $this->inventario->transferir($this->articulo, $this->almacen, $this->almacen, '1', ubicacionOrigen: $this->estante, ubicacionDestino: $this->estante))
        ->toThrow(ValidationException::class);
});

test('lot rules follow the article lot control flag', function () {
    $conLotes = LoteInventario::factory()->create(['codigo' => 'L-001']);
    $articuloConLotes = $conLotes->articulo;

    expect(fn () => $this->inventario->registrar($articuloConLotes, $this->almacen, Tipo::InventarioInicial, '5', '10'))
        ->toThrow(ValidationException::class);

    $otroLote = LoteInventario::factory()->for($articuloConLotes, 'articulo')->create(['codigo' => 'L-002']);
    $this->inventario->registrar($articuloConLotes, $this->almacen, Tipo::InventarioInicial, '5', '10', lote: $conLotes);
    $this->inventario->registrar($articuloConLotes, $this->almacen, Tipo::InventarioInicial, '2', '10', lote: $otroLote);

    expect(Existencia::query()->where('articulo_inventario_id', $articuloConLotes->id)->count())->toBe(2);

    expect(fn () => $this->inventario->registrar($articuloConLotes, $this->almacen, Tipo::AjusteNegativo, '3', lote: $otroLote))
        ->toThrow(ValidationException::class);

    expect(fn () => $this->inventario->registrar($this->articulo, $this->almacen, Tipo::InventarioInicial, '1', '1', lote: $conLotes))
        ->toThrow(ValidationException::class);
});

test('the existence uniqueness holds even when location and lot are null', function () {
    $this->inventario->registrar($this->articulo, $this->almacen, Tipo::InventarioInicial, '1', '1');
    $this->inventario->registrar($this->articulo, $this->almacen, Tipo::InventarioInicial, '1', '1');

    expect(Existencia::query()->sole()->cantidad)->toBe('2.0000');

    expect(fn () => DB::table('existencias')->insert([
        'almacen_id' => $this->almacen->id,
        'articulo_inventario_id' => $this->articulo->id,
        'cantidad' => '0',
        'cantidad_reservada' => '0',
        'created_at' => now(),
        'updated_at' => now(),
    ]))->toThrow(QueryException::class);
});

test('locations with stock cannot be deactivated or deleted', function () {
    $usuario = personalInventarioCon(['inventario.almacenes.gestionar']);
    $this->inventario->registrar($this->articulo, $this->almacen, Tipo::InventarioInicial, '1', '1', ubicacion: $this->estante);

    $this->actingAs($usuario)
        ->delete(route('admin.inventario.almacenes.ubicaciones.destroy', [$this->almacen, $this->estante]))
        ->assertSessionHasErrors();

    expect($this->estante->fresh()->activo)->toBeTrue();

    $this->actingAs($usuario)
        ->delete(route('admin.inventario.almacenes.ubicaciones.destroy', [$this->almacen, $this->anaquel]))
        ->assertSessionHasNoErrors();

    expect(UbicacionAlmacen::query()->find($this->anaquel->id))->toBeNull();

    $this->actingAs($usuario)
        ->delete(route('admin.inventario.almacenes.ubicaciones.destroy', [Almacen::factory()->create(), $this->estante]))
        ->assertNotFound();
});
