<?php

use App\Enums\TipoMovimientoInventario as Tipo;
use App\Events\ExistenciaBajoMinimo;
use App\Models\Almacen;
use App\Models\Existencia;
use App\Models\Material;
use App\Models\MovimientoInventario;
use App\Models\User;
use App\Notifications\AlertaExistenciaBaja;
use App\Services\Inventario\ServicioInventario;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;

beforeEach(function () {
    $this->inventario = app(ServicioInventario::class);
    $this->almacen = Almacen::factory()->create();
    $this->material = Material::factory()->create();
    $this->articulo = $this->material->articulo;
});

test('entries increase stock and leave an auditable movement with running balance', function () {
    $movimiento = $this->inventario->registrar($this->articulo, $this->almacen, Tipo::EntradaCompra, '1000', '35');

    expect($movimiento->cantidad)->toBe('1000.0000')
        ->and($movimiento->saldo_resultante)->toBe('1000.0000')
        ->and($movimiento->costo_total_centavos)->toBe(35000)
        ->and(Existencia::query()->sole()->cantidad)->toBe('1000.0000');
});

test('weighted average cost is recalculated on purchase entries only', function () {
    $this->inventario->registrar($this->articulo, $this->almacen, Tipo::EntradaCompra, '1000', '30');
    $this->inventario->registrar($this->articulo, $this->almacen, Tipo::EntradaCompra, '500', '45');

    expect($this->articulo->fresh()->costo_promedio)->toBe('35.000000');

    $salida = $this->inventario->registrar($this->articulo, $this->almacen, Tipo::Merma, '100');

    expect($salida->costo_unitario)->toBe('35.000000')
        ->and($salida->costo_total_centavos)->toBe(-3500)
        ->and($this->articulo->fresh()->costo_promedio)->toBe('35.000000');
});

test('outgoing movements cannot leave negative stock unless the article allows it', function () {
    $this->inventario->registrar($this->articulo, $this->almacen, Tipo::InventarioInicial, '10', '100');

    expect(fn () => $this->inventario->registrar($this->articulo, $this->almacen, Tipo::AjusteNegativo, '10.5'))
        ->toThrow(ValidationException::class);

    expect(Existencia::query()->sole()->cantidad)->toBe('10.0000')
        ->and(MovimientoInventario::query()->count())->toBe(1);

    $this->articulo->update(['permite_negativo' => true]);
    $this->inventario->registrar($this->articulo->fresh(), $this->almacen, Tipo::AjusteNegativo, '10.5');

    expect(Existencia::query()->sole()->cantidad)->toBe('-0.5000');
});

test('the idempotency key prevents duplicate movements on retries', function () {
    $primero = $this->inventario->registrar($this->articulo, $this->almacen, Tipo::EntradaCompra, '5', '10', claveIdempotencia: 'recepcion:1');
    $segundo = $this->inventario->registrar($this->articulo, $this->almacen, Tipo::EntradaCompra, '5', '10', claveIdempotencia: 'recepcion:1');

    expect($segundo->id)->toBe($primero->id)
        ->and(MovimientoInventario::query()->count())->toBe(1)
        ->and(Existencia::query()->sole()->cantidad)->toBe('5.0000');
});

test('transfers create paired movements and keep the total stock', function () {
    $destino = Almacen::factory()->create();
    $this->inventario->registrar($this->articulo, $this->almacen, Tipo::InventarioInicial, '20', '50');

    $resultado = $this->inventario->transferir($this->articulo, $this->almacen, $destino, '7.5');

    expect($resultado['salida']->grupo)->toBe($resultado['entrada']->grupo)
        ->and($this->inventario->existenciaTotal($this->articulo))->toBe('20.0000')
        ->and(Existencia::query()->where('almacen_id', $destino->id)->sole()->cantidad)->toBe('7.5000');

    expect(fn () => $this->inventario->transferir($this->articulo, $this->almacen, $destino, '100'))
        ->toThrow(ValidationException::class);

    expect($this->inventario->existenciaTotal($this->articulo))->toBe('20.0000');
});

test('movements are immutable at model, builder and database level', function () {
    $movimiento = $this->inventario->registrar($this->articulo, $this->almacen, Tipo::InventarioInicial, '1', '1');

    expect(fn () => $movimiento->forceFill(['motivo' => 'x'])->save())->toThrow(LogicException::class)
        ->and(fn () => MovimientoInventario::query()->delete())->toThrow(LogicException::class)
        ->and(fn () => DB::table('movimientos_inventario')->update(['motivo' => 'x']))->toThrow(QueryException::class);
});

test('crossing below the minimum notifies users who can see stock, once', function () {
    Notification::fake();
    $this->articulo->update(['stock_minimo' => '100']);
    $encargado = User::factory()->conRol('administrador')->create();
    $ventas = User::factory()->conRol('ventas')->create();

    $this->inventario->registrar($this->articulo->fresh(), $this->almacen, Tipo::InventarioInicial, '150', '10');
    $this->inventario->registrar($this->articulo->fresh(), $this->almacen, Tipo::Merma, '60');
    $this->inventario->registrar($this->articulo->fresh(), $this->almacen, Tipo::Merma, '10');

    Notification::assertSentToTimes($encargado, AlertaExistenciaBaja::class, 1);
    Notification::assertNotSentTo($ventas, AlertaExistenciaBaja::class);
});

test('transfers never trigger a low stock alert because total stock does not change', function () {
    Event::fake([ExistenciaBajoMinimo::class]);
    $this->articulo->update(['stock_minimo' => '10']);
    $this->inventario->registrar($this->articulo->fresh(), $this->almacen, Tipo::InventarioInicial, '15', '10');

    $this->inventario->transferir($this->articulo->fresh(), $this->almacen, Almacen::factory()->create(), '10');

    Event::assertNotDispatched(ExistenciaBajoMinimo::class);
});
