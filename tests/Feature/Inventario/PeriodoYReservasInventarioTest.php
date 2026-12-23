<?php

use App\Actions\Comercial\GestionarPedidos;
use App\Actions\Finanzas\AsegurarPeriodoAbierto;
use App\Enums\CanalPedido;
use App\Enums\ConceptoLinea;
use App\Enums\EstadoPeriodoFinanciero;
use App\Enums\EstadoReservaInventario;
use App\Enums\TipoMovimientoInventario;
use App\Models\Almacen;
use App\Models\Cliente;
use App\Models\Existencia;
use App\Models\Material;
use App\Models\MovimientoInventario;
use App\Models\User;
use App\Services\Inventario\ServicioInventario;
use Illuminate\Validation\ValidationException;

/*
| Movimientos de inventario ligados al periodo financiero y reservas de existencias (tienda en línea).
*/

test('every movement records its financial period', function () {
    $material = Material::factory()->create();
    $movimiento = app(ServicioInventario::class)->registrar($material->articulo, Almacen::factory()->create(), TipoMovimientoInventario::InventarioInicial, '5', '10');

    $periodo = app(AsegurarPeriodoAbierto::class)->ejecutar(now());
    expect($movimiento->periodo_financiero_id)->toBe($periodo->id);
});

test('a movement in a closed period is rejected', function () {
    $material = Material::factory()->create();
    $almacen = Almacen::factory()->create();
    app(AsegurarPeriodoAbierto::class)->ejecutar(now())->forceFill(['estado' => EstadoPeriodoFinanciero::Cerrado, 'cerrado_en' => now()])->save();

    expect(fn () => app(ServicioInventario::class)->registrar($material->articulo, $almacen, TipoMovimientoInventario::InventarioInicial, '5', '10'))
        ->toThrow(ValidationException::class);
    expect(MovimientoInventario::query()->count())->toBe(0)
        ->and(Existencia::query()->count())->toBe(0);
});

test('reservations hold available stock, reject overbooking and are released back', function () {
    $material = Material::factory()->create();
    $almacen = Almacen::factory()->create(['es_predeterminado' => true]);
    $servicio = app(ServicioInventario::class);
    $servicio->registrar($material->articulo, $almacen, TipoMovimientoInventario::InventarioInicial, '3', '10');
    $pedido = app(GestionarPedidos::class)->crear(Cliente::factory()->create(), CanalPedido::Administrativo, [
        ['concepto' => ConceptoLinea::Servicio, 'descripcion' => 'Servicio', 'cantidad' => '1', 'precio_lista_centavos' => 1000, 'precio_incluye_impuestos' => true, 'impuesto' => null],
    ], 0, User::factory()->create());

    $servicio->reservar($pedido, $material->articulo, '2', now()->addMinutes(30));

    expect($servicio->disponibleParaReserva($material->articulo))->toBe('1.0000')
        ->and(fn () => $servicio->reservar($pedido, $material->articulo, '2', now()->addMinutes(30)))->toThrow(ValidationException::class);

    expect($servicio->liberarReservas($pedido))->toBe(1)
        ->and($pedido->reservasInventario()->sole()->estado)->toBe(EstadoReservaInventario::Liberada)
        ->and(Existencia::query()->sole()->cantidad_reservada)->toBe('0.0000');
});
