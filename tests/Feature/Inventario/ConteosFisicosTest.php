<?php

use App\Enums\EstadoConteoFisico;
use App\Enums\TipoMovimientoInventario as Tipo;
use App\Models\Almacen;
use App\Models\ConteoFisico;
use App\Models\Existencia;
use App\Models\Material;
use App\Models\MovimientoInventario;
use App\Models\Rol;
use App\Models\User;
use App\Services\Inventario\ServicioInventario;
use App\Support\Permisos\CatalogoPermisos;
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
    $this->almacen = Almacen::factory()->create();
    $this->hilo = Material::factory()->create()->articulo;
    $this->tela = Material::factory()->create()->articulo;
    $inventario = app(ServicioInventario::class);
    $inventario->registrar($this->hilo, $this->almacen, Tipo::InventarioInicial, '10', '5');
    $inventario->registrar($this->tela, $this->almacen, Tipo::InventarioInicial, '4', '50');

    $this->contador = personalInventarioCon(['inventario.conteos.consultar', 'inventario.conteos.gestionar']);
    $this->supervisor = personalInventarioCon(['inventario.conteos.consultar', 'inventario.conteos.gestionar', 'inventario.conteos.cerrar']);
});

function conteoEnCurso(object $contexto): ConteoFisico
{
    $contexto->actingAs($contexto->contador)
        ->post(route('admin.inventario.conteos.store'), ['almacen_id' => $contexto->almacen->id])
        ->assertSessionHasNoErrors();

    $conteo = ConteoFisico::query()->latest('id')->firstOrFail();

    $contexto->actingAs($contexto->contador)
        ->post(route('admin.inventario.conteos.iniciar', $conteo))
        ->assertSessionHasNoErrors();

    return $conteo->fresh();
}

test('starting a count freezes the theoretical stock of the warehouse', function () {
    $conteo = conteoEnCurso($this);

    expect($conteo->estado)->toBe(EstadoConteoFisico::EnConteo)
        ->and($conteo->folio)->toStartWith('CF-')
        ->and($conteo->lineas()->count())->toBe(2)
        ->and($conteo->lineas()->where('articulo_inventario_id', $this->hilo->id)->sole()->cantidad_teorica)->toBe('10.0000');

    $this->actingAs($this->contador)
        ->post(route('admin.inventario.conteos.store'), ['almacen_id' => $this->almacen->id]);
    $otro = ConteoFisico::query()->latest('id')->firstOrFail();

    $this->actingAs($this->contador)
        ->post(route('admin.inventario.conteos.iniciar', $otro))
        ->assertSessionHasErrors();
});

test('closing generates one adjustment per difference and requires the sensitive permission', function () {
    $conteo = conteoEnCurso($this);
    $lineas = $conteo->lineas()->get()->keyBy('articulo_inventario_id');

    $this->actingAs($this->contador)
        ->put(route('admin.inventario.conteos.capturar', $conteo), ['lineas' => [
            ['id' => $lineas[$this->hilo->id]->id, 'cantidad_contada' => '8'],
            ['id' => $lineas[$this->tela->id]->id, 'cantidad_contada' => '4'],
        ]])
        ->assertSessionHasNoErrors();

    $this->actingAs($this->contador)
        ->post(route('admin.inventario.conteos.cerrar', $conteo))
        ->assertForbidden();

    $this->actingAs($this->supervisor)
        ->post(route('admin.inventario.conteos.cerrar', $conteo))
        ->assertSessionHasNoErrors();

    $ajuste = MovimientoInventario::query()->where('tipo', Tipo::AjusteNegativo)->sole();

    expect($conteo->fresh()->estado)->toBe(EstadoConteoFisico::Cerrado)
        ->and($ajuste->cantidad)->toBe('-2.0000')
        ->and($ajuste->clave_idempotencia)->toBe("conteo_fisico:{$conteo->id}:linea:{$lineas[$this->hilo->id]->id}")
        ->and($lineas[$this->hilo->id]->fresh()->movimiento_inventario_id)->toBe($ajuste->id)
        ->and(Existencia::query()->where('articulo_inventario_id', $this->hilo->id)->sole()->cantidad)->toBe('8.0000');

    $this->actingAs($this->supervisor)
        ->post(route('admin.inventario.conteos.cerrar', $conteo))
        ->assertSessionHasErrors();

    expect(MovimientoInventario::query()->where('tipo', Tipo::AjusteNegativo)->count())->toBe(1);
});

test('a count cannot be closed with uncounted lines', function () {
    $conteo = conteoEnCurso($this);

    $this->actingAs($this->supervisor)
        ->post(route('admin.inventario.conteos.cerrar', $conteo))
        ->assertSessionHasErrors();

    expect($conteo->fresh()->estado)->toBe(EstadoConteoFisico::EnConteo);
});

test('rows on an open count reject movements, so the difference is measured against the frozen theoretical stock', function () {
    $conteo = conteoEnCurso($this);

    expect(fn () => app(ServicioInventario::class)->registrar($this->hilo, $this->almacen, Tipo::EntradaCompra, '5', '5'))
        ->toThrow(ValidationException::class, 'está en el conteo físico');

    $linea = $conteo->lineas()->where('articulo_inventario_id', $this->hilo->id)->sole();

    $this->actingAs($this->contador)
        ->put(route('admin.inventario.conteos.capturar', $conteo), ['lineas' => [['id' => $linea->id, 'cantidad_contada' => '12']]])
        ->assertSessionHasNoErrors();

    expect($linea->fresh()->diferencia)->toBe('2.0000');
});

test('a found article can be added and the printable sheet hides the theoretical stock by default', function () {
    $conteo = conteoEnCurso($this);
    $nuevo = Material::factory()->create()->articulo;

    $this->actingAs($this->contador)
        ->post(route('admin.inventario.conteos.lineas.store', $conteo), ['articulo_inventario_id' => $nuevo->id])
        ->assertSessionHasNoErrors();

    expect($conteo->lineas()->where('articulo_inventario_id', $nuevo->id)->sole()->cantidad_teorica)->toBe('0.0000');

    $this->actingAs($this->contador)
        ->get(route('admin.inventario.conteos.hoja', $conteo))
        ->assertOk()
        ->assertInertia(fn ($pagina) => $pagina->where('mostrarTeorica', false)->has('lineas', 3)->where('lineas.0.cantidad_teorica', null));
});
