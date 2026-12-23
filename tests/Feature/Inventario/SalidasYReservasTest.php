<?php

use App\Actions\Comercial\GestionarPedidos;
use App\Actions\Inventario\GestionarConteosFisicos;
use App\Actions\Inventario\TransferirExistencias;
use App\Actions\PuntoVenta\CancelarVentaMostrador;
use App\Enums\CanalPedido;
use App\Enums\ConceptoLinea;
use App\Enums\EstadoReservaInventario;
use App\Enums\EstadoVentaMostrador;
use App\Enums\TipoMovimientoInventario;
use App\Models\Almacen;
use App\Models\Cliente;
use App\Models\Existencia;
use App\Models\LoteInventario;
use App\Models\Material;
use App\Models\MovimientoInventario;
use App\Models\NotaCredito;
use App\Models\Pedido;
use App\Models\UbicacionAlmacen;
use App\Models\User;
use App\Services\Inventario\ServicioInventario;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\Feature\PuntoVenta\MundoMostrador;

/*
| Salidas que respetan reservas, disponibilidad vendible única, bloqueo por conteo físico y cancelación de tickets
| de total cero. `MundoMostrador`: producto P con 10 unidades en el almacén predeterminado.
*/

function pedidoAdministrativo(): Pedido
{
    return app(GestionarPedidos::class)->crear(Cliente::factory()->create(), CanalPedido::Administrativo, [
        ['concepto' => ConceptoLinea::Servicio, 'descripcion' => 'Servicio', 'cantidad' => '1', 'precio_lista_centavos' => 1000, 'precio_incluye_impuestos' => true, 'impuesto' => null],
    ], 0, User::factory()->create());
}

beforeEach(function () {
    $this->inventario = app(ServicioInventario::class);
});

test('the counter cannot sell units reserved and paid online, and sells them once released', function () {
    $mundo = MundoMostrador::crear();
    $articulo = $mundo->finanzas->variante->articulo;
    $pedido = pedidoAdministrativo();
    $this->inventario->reservar($pedido, $articulo, '10', null);
    $this->inventario->confirmarReservas($pedido);
    $sesion = $mundo->abrir();

    expect(fn () => $mundo->vender($sesion, MundoMostrador::efectivo(116000)))->toThrow(ValidationException::class, 'Existencias insuficientes')
        ->and(MovimientoInventario::query()->where('tipo', TipoMovimientoInventario::SalidaVenta)->count())->toBe(0);

    $this->inventario->liberarReservas($pedido);
    $mundo->vender($sesion, MundoMostrador::efectivo(116000));

    expect(Existencia::query()->where('articulo_inventario_id', $articulo->id)->sole()->cantidad)->toBe('9.0000');
});

test('a sale of an order consumes its own reservations across locations while other stock stays protected', function () {
    $material = Material::factory()->create()->articulo;
    $almacen = Almacen::factory()->create(['es_predeterminado' => true]);
    $estante = UbicacionAlmacen::factory()->create(['almacen_id' => $almacen->id]);
    $this->inventario->registrar($material, $almacen, TipoMovimientoInventario::InventarioInicial, '2', '10');
    $this->inventario->registrar($material, $almacen, TipoMovimientoInventario::InventarioInicial, '3', '10', ubicacion: $estante);
    $propio = pedidoAdministrativo();
    $ajeno = pedidoAdministrativo();
    $this->inventario->reservar($propio, $material, '4', null);
    $this->inventario->reservar($ajeno, $material, '1', null);

    $piezas = $this->inventario->registrarSalidaRepartida($material, $almacen, TipoMovimientoInventario::SalidaVenta, '4', 'prueba:venta-propia', consumeReservasDe: $propio);

    expect(array_map(fn (MovimientoInventario $m): string => $m->clave_idempotencia, $piezas))->toBe(['prueba:venta-propia', 'prueba:venta-propia:p2'])
        ->and($propio->reservasInventario()->pluck('estado')->unique()->values()->all())->toBe([EstadoReservaInventario::Consumida])
        ->and(Existencia::query()->where('articulo_inventario_id', $material->id)->sum('cantidad_reservada'))->toEqual(1)
        ->and($this->inventario->registrarSalidaRepartida($material, $almacen, TipoMovimientoInventario::SalidaVenta, '4', 'prueba:venta-propia', consumeReservasDe: $propio))->toHaveCount(2)
        ->and(fn () => $this->inventario->registrarSalidaRepartida($material, $almacen, TipoMovimientoInventario::SalidaVenta, '1', 'prueba:mostrador'))
        ->toThrow(ValidationException::class, 'hay 0 disponibles');
});

test('a transfer cannot move reserved stock', function () {
    $material = Material::factory()->create()->articulo;
    $almacen = Almacen::factory()->create(['es_predeterminado' => true]);
    $otro = Almacen::factory()->create();
    $this->inventario->registrar($material, $almacen, TipoMovimientoInventario::InventarioInicial, '5', '10');
    $this->inventario->reservar(pedidoAdministrativo(), $material, '4', null);

    expect(fn () => app(TransferirExistencias::class)->ejecutar($material, $almacen, $otro, '2', (string) Str::uuid(), null))
        ->toThrow(ValidationException::class, 'apartado para otros pedidos');

    app(TransferirExistencias::class)->ejecutar($material, $almacen, $otro, '1', (string) Str::uuid(), null);
    expect($this->inventario->existenciaEnAlmacen($material, $otro))->toBe('1.0000');
});

test('online availability counts every location and live lot of the default warehouse only, and reservations use the same rows', function () {
    $material = Material::factory()->create()->articulo;
    $material->forceFill(['controla_lotes' => true])->save();
    $almacen = Almacen::factory()->create(['es_predeterminado' => true]);
    $otro = Almacen::factory()->create();
    $estante = UbicacionAlmacen::factory()->create(['almacen_id' => $almacen->id]);
    $vigente = LoteInventario::factory()->create(['articulo_inventario_id' => $material->id, 'fecha_caducidad' => now()->addMonth()]);
    $vencido = LoteInventario::factory()->create(['articulo_inventario_id' => $material->id, 'fecha_caducidad' => now()->subDays(3)]);
    $this->inventario->registrar($material, $almacen, TipoMovimientoInventario::InventarioInicial, '3', '10', ubicacion: $estante, lote: $vigente);
    $this->inventario->registrar($material, $almacen, TipoMovimientoInventario::InventarioInicial, '2', '10', lote: $vigente);
    $this->inventario->registrar($material, $almacen, TipoMovimientoInventario::InventarioInicial, '7', '10', lote: $vencido);
    $this->inventario->registrar($material, $otro, TipoMovimientoInventario::InventarioInicial, '9', '10', lote: $vigente);

    expect($this->inventario->disponibleParaReserva($material))->toBe('5.0000');

    $this->inventario->reservar(pedidoAdministrativo(), $material, '4', now()->addHour());

    expect($this->inventario->disponibleParaReserva($material))->toBe('1.0000')
        ->and(fn () => $this->inventario->reservar(pedidoAdministrativo(), $material, '2', now()->addHour()))->toThrow(ValidationException::class, 'disponible 1');
});

test('rows on an open physical count reject sales until the count is closed', function () {
    $material = Material::factory()->create()->articulo;
    $almacen = Almacen::factory()->create();
    $supervisor = User::factory()->create();
    $this->inventario->registrar($material, $almacen, TipoMovimientoInventario::InventarioInicial, '10', '10');
    $conteos = app(GestionarConteosFisicos::class);
    $conteo = $conteos->iniciar($conteos->crear(['almacen_id' => $almacen->id], $supervisor), $supervisor);

    expect(fn () => $this->inventario->registrarSalidaRepartida($material, $almacen, TipoMovimientoInventario::SalidaVenta, '2', 'prueba:durante-conteo'))
        ->toThrow(ValidationException::class, 'hay 0 disponibles');

    $linea = $conteo->lineas()->sole();
    $conteos->capturar($conteo, [['id' => $linea->id, 'cantidad_contada' => '8']], $supervisor);
    $conteos->cerrar($conteo, $supervisor);
    $this->inventario->registrarSalidaRepartida($material, $almacen, TipoMovimientoInventario::SalidaVenta, '2', 'prueba:despues-conteo');

    expect($this->inventario->existenciaEnAlmacen($material, $almacen))->toBe('6.0000');
});

test('cancelling a zero-total counter ticket restocks inventory without an empty credit note', function () {
    $mundo = MundoMostrador::crear();
    $articulo = $mundo->finanzas->variante->articulo;
    $sesion = $mundo->abrir(usuario: $mundo->finanzas->usuario);
    $ticket = $mundo->vender($sesion, [], cantidad: '2', descuentoManual: 232000, usuario: $mundo->finanzas->usuario);

    expect($ticket->venta->total_centavos)->toBe(0)
        ->and($this->inventario->existenciaEnAlmacen($articulo, $mundo->finanzas->almacen))->toBe('8.0000');

    app(CancelarVentaMostrador::class)->ejecutar($ticket, 'Promoción mal aplicada', $mundo->finanzas->usuario);
    app(CancelarVentaMostrador::class)->ejecutar($ticket, 'Reintento', $mundo->finanzas->usuario);

    expect($ticket->fresh()->estado)->toBe(EstadoVentaMostrador::Cancelada)
        ->and(NotaCredito::query()->count())->toBe(0)
        ->and(MovimientoInventario::query()->where('tipo', TipoMovimientoInventario::DevolucionCliente)->count())->toBe(1)
        ->and($this->inventario->existenciaEnAlmacen($articulo, $mundo->finanzas->almacen))->toBe('10.0000');
});
