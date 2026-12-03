<?php

use App\Enums\TipoMovimientoInventario;
use App\Models\Almacen;
use App\Models\ArticuloInventario;
use App\Models\Existencia;
use App\Models\Material;
use App\Models\MovimientoInventario;
use App\Models\Rol;
use App\Models\User;
use App\Support\Permisos\CatalogoPermisos;
use Illuminate\Support\Str;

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
    $this->almacen = Almacen::factory()->create();
    $this->material = Material::factory()->create();
    $this->ajustador = personalInventarioCon(['inventario.movimientos.ajustar', 'inventario.movimientos.transferir', 'inventario.existencias.consultar']);
});

function existenciaDe(ArticuloInventario $articulo, Almacen $almacen): ?string
{
    return Existencia::query()->where('articulo_inventario_id', $articulo->id)->where('almacen_id', $almacen->id)->value('cantidad');
}

/**
 * @param  array<string, mixed>  $cambios
 * @return array<string, mixed>
 */
function datosAjuste(object $contexto, array $cambios = []): array
{
    return [
        'clave_idempotencia' => (string) Str::uuid(),
        'tipo' => TipoMovimientoInventario::AjustePositivo->value,
        'articulo_inventario_id' => $contexto->material->articulo_inventario_id,
        'almacen_id' => $contexto->almacen->id,
        'cantidad' => '10',
        'motivo' => 'Conteo físico',
        ...$cambios,
    ];
}

test('an adjustment requires a reason', function () {
    $this->actingAs($this->ajustador)
        ->post(route('admin.inventario.ajustes.store'), datosAjuste($this, ['motivo' => '']))
        ->assertSessionHasErrors('motivo');

    expect(MovimientoInventario::query()->count())->toBe(0);
});

test('initial inventory requires a unit cost captured in pesos and stored in centavos per unit', function () {
    $this->actingAs($this->ajustador)
        ->post(route('admin.inventario.ajustes.store'), datosAjuste($this, ['tipo' => 'inventario_inicial', 'cantidad' => '1000']))
        ->assertSessionHasErrors('costo_unitario');

    $this->actingAs($this->ajustador)
        ->post(route('admin.inventario.ajustes.store'), datosAjuste($this, ['tipo' => 'inventario_inicial', 'cantidad' => '1000', 'costo_unitario' => '0.35']))
        ->assertSessionHasNoErrors();

    $movimiento = MovimientoInventario::query()->sole();

    expect($movimiento->costo_unitario)->toBe('35.000000')
        ->and($movimiento->costo_total_centavos)->toBe(35000)
        ->and($this->material->articulo->fresh()->costo_promedio)->toBe('35.000000');
});

test('a negative adjustment cannot exceed stock unless the article allows negatives', function () {
    $this->actingAs($this->ajustador)
        ->post(route('admin.inventario.ajustes.store'), datosAjuste($this, ['tipo' => 'merma', 'cantidad' => '1']))
        ->assertSessionHasErrors('cantidad');

    expect(MovimientoInventario::query()->count())->toBe(0);

    $this->material->articulo->update(['permite_negativo' => true]);

    $this->actingAs($this->ajustador)
        ->post(route('admin.inventario.ajustes.store'), datosAjuste($this, ['tipo' => 'merma', 'cantidad' => '1']))
        ->assertSessionHasNoErrors();

    expect(existenciaDe($this->material->articulo, $this->almacen))->toBe('-1.0000');
});

test('submitting the same adjustment twice registers it once', function () {
    $datos = datosAjuste($this);

    $this->actingAs($this->ajustador)->post(route('admin.inventario.ajustes.store'), $datos)->assertSessionHasNoErrors();
    $this->actingAs($this->ajustador)->post(route('admin.inventario.ajustes.store'), $datos)->assertSessionHasNoErrors();

    expect(MovimientoInventario::query()->count())->toBe(1)
        ->and(existenciaDe($this->material->articulo, $this->almacen))->toBe('10.0000');
});

test('registering adjustments requires its permission', function () {
    $this->actingAs(personalInventarioCon(['inventario.existencias.consultar', 'inventario.movimientos.transferir']))
        ->post(route('admin.inventario.ajustes.store'), datosAjuste($this))
        ->assertForbidden();

    expect(MovimientoInventario::query()->count())->toBe(0);
});

test('a transfer moves stock between warehouses once even if submitted twice', function () {
    $destino = Almacen::factory()->create();
    $this->actingAs($this->ajustador)->post(route('admin.inventario.ajustes.store'), datosAjuste($this, ['cantidad' => '10']));

    $datos = [
        'clave_idempotencia' => (string) Str::uuid(),
        'articulo_inventario_id' => $this->material->articulo_inventario_id,
        'almacen_origen_id' => $this->almacen->id,
        'almacen_destino_id' => $destino->id,
        'cantidad' => '4',
    ];

    $this->actingAs($this->ajustador)->post(route('admin.inventario.transferencias.store'), $datos)->assertSessionHasNoErrors();
    $this->actingAs($this->ajustador)->post(route('admin.inventario.transferencias.store'), $datos)->assertSessionHasNoErrors();

    $movimientos = MovimientoInventario::query()->whereIn('tipo', [TipoMovimientoInventario::TransferenciaSalida, TipoMovimientoInventario::TransferenciaEntrada])->get();

    expect($movimientos)->toHaveCount(2)
        ->and($movimientos->pluck('grupo')->unique()->all())->toBe([$datos['clave_idempotencia']])
        ->and(existenciaDe($this->material->articulo, $this->almacen))->toBe('6.0000')
        ->and(existenciaDe($this->material->articulo, $destino))->toBe('4.0000');
});

test('a transfer cannot exceed the origin stock nor target the same warehouse', function () {
    $destino = Almacen::factory()->create();
    $base = [
        'clave_idempotencia' => (string) Str::uuid(),
        'articulo_inventario_id' => $this->material->articulo_inventario_id,
        'almacen_origen_id' => $this->almacen->id,
        'cantidad' => '1',
    ];

    $this->actingAs($this->ajustador)
        ->post(route('admin.inventario.transferencias.store'), [...$base, 'almacen_destino_id' => $this->almacen->id])
        ->assertSessionHasErrors('almacen_destino_id');

    $this->actingAs($this->ajustador)
        ->post(route('admin.inventario.transferencias.store'), [...$base, 'almacen_destino_id' => $destino->id])
        ->assertSessionHasErrors('cantidad');

    expect(MovimientoInventario::query()->count())->toBe(0);
});
