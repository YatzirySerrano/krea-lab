<?php

require_once __DIR__.'/Ayudantes.php';

use App\Actions\Comercial\GestionarPedidos;
use App\Actions\Produccion\CrearOrdenProduccion;
use App\Actions\Produccion\GestionarOrdenesProduccion;
use App\Enums\CanalPedido;
use App\Enums\ConceptoLinea;
use App\Enums\EstadoOrdenProduccion;
use App\Enums\EstadoReservaInventario;
use App\Enums\TipoMovimientoInventario;
use App\Models\Cliente;
use App\Models\Existencia;
use App\Models\LoteInventario;
use App\Models\MovimientoInventario;
use App\Models\OrdenProduccion;
use App\Models\Pedido;
use App\Models\ReservaInventario;
use App\Models\UbicacionAlmacen;
use App\Models\User;
use App\Services\Inventario\ServicioInventario;
use Illuminate\Validation\ValidationException;

/*
| Consumo de producción repartido entre ubicaciones y lotes (FEFO) y reservas de material por OP.
| Receta de `mundoProduccion`: 120 g de filamento con 5 % de merma (126 g) y 1 caja por pieza.
*/

beforeEach(function () {
    $this->crear = app(CrearOrdenProduccion::class);
    $this->ordenes = app(GestionarOrdenesProduccion::class);
    $this->inventario = app(ServicioInventario::class);
});

function ordenLiberada(array $mundo, string $piezas): OrdenProduccion
{
    $orden = app(CrearOrdenProduccion::class)->paraStock($mundo['variante'], $piezas, $mundo['almacen'], $mundo['usuario']);
    app(GestionarOrdenesProduccion::class)->planificar($orden, $mundo['usuario']);

    return app(GestionarOrdenesProduccion::class)->liberar($orden, $mundo['usuario']);
}

function pedidoDeServicio(): Pedido
{
    return app(GestionarPedidos::class)->crear(Cliente::factory()->create(), CanalPedido::Administrativo, [
        ['concepto' => ConceptoLinea::Servicio, 'descripcion' => 'Servicio', 'cantidad' => '1', 'precio_lista_centavos' => 1000, 'precio_incluye_impuestos' => true, 'impuesto' => null],
    ], 0, User::factory()->create());
}

function filamentoEn(array $mundo, ?UbicacionAlmacen $ubicacion = null, ?LoteInventario $lote = null): string
{
    return (string) Existencia::query()
        ->where('articulo_inventario_id', $mundo['filamento']->id)
        ->where('clave_ubicacion', $ubicacion->id ?? 0)
        ->where('clave_lote', $lote->id ?? 0)
        ->value('cantidad');
}

test('material stored on a shelf is consumed from that shelf and returns there when the order is cancelled', function () {
    $mundo = mundoProduccion('1000', '10');
    $estante = UbicacionAlmacen::factory()->create(['almacen_id' => $mundo['almacen']->id]);
    $this->inventario->transferir($mundo['filamento'], $mundo['almacen'], $mundo['almacen'], '900', ubicacionDestino: $estante);

    $orden = ordenLiberada($mundo, '5');
    $this->ordenes->iniciar($orden, $mundo['usuario']);

    $consumos = MovimientoInventario::query()->where('clave_idempotencia', 'like', "op:{$orden->id}:consumo:%")->where('articulo_inventario_id', $mundo['filamento']->id)->orderBy('id')->get();

    expect($consumos->pluck('cantidad', 'clave_idempotencia')->all())->toHaveCount(2)
        ->and(filamentoEn($mundo))->toBe('0.0000')
        ->and(filamentoEn($mundo, $estante))->toBe('370.0000');

    $this->ordenes->cancelar($orden, 'Pedido retirado', $mundo['usuario'], $orden->consumos()->pluck('cantidad_estimada', 'id')->all());

    expect(filamentoEn($mundo))->toBe('100.0000')
        ->and(filamentoEn($mundo, $estante))->toBe('900.0000');
});

test('lot-controlled material starts production consuming the earliest expiring lot first and returns leftovers to its lot', function () {
    $mundo = mundoProduccion('1', '10');
    $mundo['filamento']->forceFill(['controla_lotes' => true])->save();
    $tardio = LoteInventario::factory()->create(['articulo_inventario_id' => $mundo['filamento']->id, 'fecha_caducidad' => now()->addMonths(6)]);
    $proximo = LoteInventario::factory()->create(['articulo_inventario_id' => $mundo['filamento']->id, 'fecha_caducidad' => now()->addMonth()]);
    $vencido = LoteInventario::factory()->create(['articulo_inventario_id' => $mundo['filamento']->id, 'fecha_caducidad' => now()->subMonth()]);
    $this->inventario->registrar($mundo['filamento'], $mundo['almacen'], TipoMovimientoInventario::InventarioInicial, '500', '0.35', lote: $tardio);
    $this->inventario->registrar($mundo['filamento'], $mundo['almacen'], TipoMovimientoInventario::InventarioInicial, '200', '0.35', lote: $proximo);
    $this->inventario->registrar($mundo['filamento'], $mundo['almacen'], TipoMovimientoInventario::InventarioInicial, '900', '0.35', lote: $vencido);

    $orden = ordenLiberada($mundo, '2');
    $this->ordenes->iniciar($orden, $mundo['usuario']);

    expect(filamentoEn($mundo, lote: $proximo))->toBe('0.0000')
        ->and(filamentoEn($mundo, lote: $tardio))->toBe('448.0000')
        ->and(filamentoEn($mundo, lote: $vencido))->toBe('900.0000')
        ->and(filamentoEn($mundo))->toBe('1.0000');

    $consumo = $orden->consumos()->where('articulo_inventario_id', $mundo['filamento']->id)->sole();
    $this->ordenes->registrarConsumoReal($orden, [$consumo->id => '240'], $mundo['usuario']);

    expect(filamentoEn($mundo, lote: $tardio))->toBe('460.0000')
        ->and(filamentoEn($mundo, lote: $proximo))->toBe('0.0000')
        ->and($consumo->fresh()->costo_total_centavos)->toBe(84);
});

test('a released order reserves its material so a second order cannot take it, and cancelling releases it', function () {
    $mundo = mundoProduccion('300', '10');
    $primera = ordenLiberada($mundo, '2');

    expect(Existencia::query()->where('articulo_inventario_id', $mundo['filamento']->id)->sole()->cantidad_reservada)->toBe('252.0000')
        ->and(fn () => ordenLiberada($mundo, '2'))->toThrow(ValidationException::class, 'hay 48.0000 disponibles');

    $segunda = OrdenProduccion::query()->latest('id')->firstOrFail();
    expect($segunda->estado)->toBe(EstadoOrdenProduccion::Planificada);

    $this->ordenes->cancelar($primera, 'Se reprograma', $mundo['usuario']);

    expect(ReservaInventario::query()->where('orden_produccion_id', $primera->id)->pluck('estado')->unique()->values()->all())->toBe([EstadoReservaInventario::Liberada])
        ->and($this->ordenes->liberar($segunda, $mundo['usuario'])->estado)->toBe(EstadoOrdenProduccion::EnCola);

    $this->ordenes->iniciar($segunda, $mundo['usuario']);

    expect(Existencia::query()->where('articulo_inventario_id', $mundo['filamento']->id)->sole()->only(['cantidad', 'cantidad_reservada']))
        ->toBe(['cantidad' => '48.0000', 'cantidad_reservada' => '0.0000']);
});

test('an online order reservation keeps a released order from overbooking the same stock', function () {
    $mundo = mundoProduccion('300', '10');
    $pedido = pedidoDeServicio();
    $this->inventario->reservar($pedido, $mundo['filamento'], '100', now()->addHour(), almacen: $mundo['almacen']);

    expect(fn () => ordenLiberada($mundo, '2'))->toThrow(ValidationException::class, 'Material insuficiente');
});
