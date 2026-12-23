<?php

require_once __DIR__.'/Ayudantes.php';

use App\Actions\Comercial\EntregarPedido;
use App\Actions\Comercial\GestionarPedidos;
use App\Actions\Maquinaria\GestionarMantenimientos;
use App\Actions\Maquinaria\RegistrarUsoMaquina;
use App\Actions\Produccion\CrearOrdenProduccion;
use App\Actions\Produccion\GestionarOrdenesProduccion;
use App\Actions\Produccion\GestionarVersionesReceta;
use App\Actions\Produccion\RegistrarTiempoProduccion;
use App\Enums\CanalPedido;
use App\Enums\EstadoActividadEmpleado;
use App\Enums\EstadoFabricacionPedido;
use App\Enums\EstadoMaquina;
use App\Enums\EstadoOrdenProduccion;
use App\Enums\EstadoPedido;
use App\Enums\EstadoReservaInventario;
use App\Enums\FuenteUsoMaquina;
use App\Enums\TipoMovimientoInventario;
use App\Enums\TipoTiempoProduccion;
use App\Models\ActividadEmpleado;
use App\Models\Cliente;
use App\Models\Empleado;
use App\Models\EventoOrdenProduccion;
use App\Models\Maquina;
use App\Models\MovimientoInventario;
use App\Models\OrdenProduccion;
use App\Models\Pedido;
use App\Models\RegistroUsoMaquina;
use App\Models\ReservaInventario;
use App\Models\TarifaCosteo;
use App\Models\VarianteProducto;
use App\Services\Costeo\CostoRealOrdenProduccion;
use App\Services\Finanzas\IndicadoresFinancieros;
use App\Services\Finanzas\RangoComercial;
use App\Services\Inventario\ServicioInventario;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

beforeEach(function () {
    $this->mundo = mundoProduccion();
    $this->usuario = $this->mundo['usuario'];
    $this->crear = app(CrearOrdenProduccion::class);
    $this->ordenes = app(GestionarOrdenesProduccion::class);
    $this->tiempos = app(RegistrarTiempoProduccion::class);
});

function pedidoConfirmado(array $mundo, string $cantidad = '10'): Pedido
{
    $pedidos = app(GestionarPedidos::class);
    $pedido = $pedidos->crear(Cliente::factory()->create(), CanalPedido::TiendaEnLinea, [['variante' => $mundo['variante'], 'cantidad' => $cantidad]], 0, $mundo['usuario']);

    return $pedidos->confirmar($pedido, $mundo['usuario']);
}

function ordenEnProceso(object $prueba, string $cantidad = '10'): OrdenProduccion
{
    $orden = $prueba->crear->paraStock($prueba->mundo['variante'], $cantidad, $prueba->mundo['almacen'], $prueba->usuario);
    $prueba->ordenes->planificar($orden, $prueba->usuario);
    $prueba->ordenes->liberar($orden, $prueba->usuario);

    return $prueba->ordenes->iniciar($orden, $prueba->usuario);
}

test('the full cycle from an order line to delivery fabricates, enters finished goods and updates the order', function () {
    $pedido = pedidoConfirmado($this->mundo);
    $linea = $pedido->lineas()->sole();

    expect($pedido->estado_fabricacion)->toBe(EstadoFabricacionPedido::Pendiente);

    $orden = $this->crear->desdeLineaPedido($linea, $this->usuario);

    expect($this->crear->desdeLineaPedido($linea, $this->usuario)->id)->toBe($orden->id)
        ->and($orden->numero_division)->toBe(1)
        ->and($orden->estado)->toBe(EstadoOrdenProduccion::Borrador);

    $this->ordenes->planificar($orden, $this->usuario);
    $this->ordenes->liberar($orden, $this->usuario);
    $this->ordenes->iniciar($orden, $this->usuario);

    expect($pedido->fresh()->estado_fabricacion)->toBe(EstadoFabricacionPedido::EnProceso);

    $operacion = $this->mundo['version']->operaciones()->sole();
    $empleado = Empleado::factory()->create();
    $this->tiempos->registrar($orden, TipoTiempoProduccion::Maquina, now()->subMinutes(1800), now(), $this->usuario, $operacion);
    $this->tiempos->registrar($orden, TipoTiempoProduccion::ManoObra, now()->subMinutes(150), now(), $this->usuario, $operacion, empleado: $empleado);

    $this->ordenes->enviarAControlCalidad($orden, '10', [], $this->usuario);
    $this->ordenes->terminar($orden, '10', $this->usuario);

    $orden->refresh();
    $entrada = MovimientoInventario::query()->where('clave_idempotencia', "op:{$orden->id}:entrada")->sole();

    expect($orden->estado)->toBe(EstadoOrdenProduccion::Terminada)
        ->and($entrada->tipo)->toBe(TipoMovimientoInventario::EntradaProduccion)
        ->and($entrada->cantidad)->toBe('10.0000')
        ->and($entrada->costo_total_centavos)->toBe(8441)
        ->and($orden->costo_real_materiales_centavos + $orden->costo_real_empaque_centavos)->toBe(8441)
        ->and($pedido->fresh()->estado_fabricacion)->toBe(EstadoFabricacionPedido::Terminada)
        ->and(RegistroUsoMaquina::query()->sole()->fuente)->toBe(FuenteUsoMaquina::OrdenProduccion)
        ->and(ActividadEmpleado::query()->sole()->estado)->toBe(EstadoActividadEmpleado::Completada)
        ->and(ActividadEmpleado::query()->sole()->asignable_id)->toBe($orden->id)
        ->and(EventoOrdenProduccion::query()->where('orden_produccion_id', $orden->id)->pluck('estado_nuevo')->map->value->all())
        ->toBe(['borrador', 'planificada', 'en_cola', 'en_proceso', 'control_calidad', 'terminada']);

    app(EntregarPedido::class)->ejecutar($pedido->fresh(), $this->usuario, 'entrega-total');

    expect($pedido->fresh()->estado)->toBe(EstadoPedido::Completado)
        ->and(MovimientoInventario::query()->where('tipo', TipoMovimientoInventario::SalidaVenta)->sole()->costo_total_centavos)->toBe(-8441);
});

test('concurrent creation for the same line returns the same order and divisions respect the line quantity', function () {
    $linea = pedidoConfirmado($this->mundo)->lineas()->sole();

    $primera = $this->crear->desdeLineaPedido($linea, $this->usuario);
    $segunda = $this->crear->desdeLineaPedido($linea->fresh(), $this->usuario);

    expect($segunda->id)->toBe($primera->id)
        ->and(OrdenProduccion::query()->count())->toBe(1);

    $division = $this->crear->dividir($primera, '4', $this->usuario);

    expect($primera->fresh()->cantidad_planeada)->toBe('6.0000')
        ->and($division->numero_division)->toBe(2)
        ->and(fn () => $this->crear->nuevaDivision($linea, '1', $this->usuario))->toThrow(ValidationException::class);

    $sinPermiso = personalProduccionCon(['produccion.ordenes.planificar']);

    expect(fn () => $this->crear->dividir($primera, '1', $sinPermiso))->toThrow(ValidationException::class);
});

test('planning freezes the recipe version and its standard cost even after a new version or new rates', function () {
    $orden = $this->crear->paraStock($this->mundo['variante'], '10', $this->mundo['almacen'], $this->usuario);
    $this->ordenes->planificar($orden, $this->usuario);
    $orden->refresh();
    $versionOriginal = $this->mundo['version'];

    expect($orden->version_receta_id)->toBe($versionOriginal->id)
        ->and($versionOriginal->fresh()->primer_uso_en)->not->toBeNull()
        ->and($orden->costo_estimado_total_centavos)->toBe(36166)
        ->and($orden->costo_estimado_materiales_centavos)->toBe(441)
        ->and($orden->consumos()->pluck('cantidad_estimada')->all())->toBe(['1260.0000', '10.0000']);

    $versiones = app(GestionarVersionesReceta::class);
    $nueva = $versiones->crearVersion($versionOriginal->receta, $versionOriginal, $this->usuario);
    $nueva->componentes()->first()->update(['cantidad' => '200']);
    $versiones->activar($nueva, $this->usuario);
    TarifaCosteo::query()->create(['clave' => 'mano_obra_hora', 'valor' => '9000', 'vigente_desde' => now()]);

    expect($orden->fresh()->version_receta_id)->toBe($versionOriginal->id)
        ->and($orden->fresh()->costo_estimado_total_centavos)->toBe(36166)
        ->and(fn () => $versionOriginal->componentes()->first()->update(['cantidad' => '1']))->toThrow(LogicException::class);
});

test('starting emits consumption once and retries never duplicate it', function () {
    $orden = ordenEnProceso($this);
    $consumos = MovimientoInventario::query()->where('tipo', TipoMovimientoInventario::ConsumoProduccion)->get();
    $componente = $orden->consumos()->first();

    expect($consumos)->toHaveCount(2)
        ->and($consumos->sum('costo_total_centavos'))->toBe(-8441)
        ->and(fn () => $this->ordenes->iniciar($orden, $this->usuario))->toThrow(ValidationException::class);

    $reintento = app(ServicioInventario::class)->registrar(
        $this->mundo['filamento'], $this->mundo['almacen'], TipoMovimientoInventario::ConsumoProduccion, '1260',
        claveIdempotencia: "op:{$orden->id}:consumo:{$componente->componente_receta_id}",
    );

    $this->ordenes->registrarConsumoReal($orden, [$componente->id => '1300'], $this->usuario);
    $this->ordenes->registrarConsumoReal($orden, [$componente->id => '1300'], $this->usuario);

    expect($reintento->id)->toBe($consumos->first()->id)
        ->and(MovimientoInventario::query()->where('tipo', TipoMovimientoInventario::ConsumoProduccion)->count())->toBe(3)
        ->and(MovimientoInventario::query()->where('clave_idempotencia', "op:{$orden->id}:ajuste:{$componente->componente_receta_id}")->sole()->costo_total_centavos)->toBe(-14)
        ->and($componente->fresh()->costo_total_centavos)->toBe(455);

    $this->ordenes->registrarConsumoReal($orden, [$componente->id => '1250'], $this->usuario);

    expect(MovimientoInventario::query()->where('clave_idempotencia', "op:{$orden->id}:ajuste:{$componente->componente_receta_id}:2")->sole()->costo_total_centavos)->toBe(18)
        ->and($componente->fresh()->costo_total_centavos)->toBe(437)
        ->and($this->mundo['filamento']->fresh()->costo_promedio)->toBe('0.350000');
});

test('two orders competing for the last material: the second cannot be released and stock never goes negative', function () {
    $mundo = $this->mundo;
    app(ServicioInventario::class)->registrar($mundo['filamento'], $mundo['almacen'], TipoMovimientoInventario::Merma, '8740', motivo: 'Dejar solo lo de una orden');
    $planificar = function () use ($mundo): OrdenProduccion {
        $orden = $this->crear->paraStock($mundo['variante'], '10', $mundo['almacen'], $this->usuario);

        return $this->ordenes->planificar($orden, $this->usuario);
    };
    $primera = $this->ordenes->liberar($planificar(), $this->usuario);
    $segunda = $planificar();

    expect(fn () => $this->ordenes->liberar($segunda, $this->usuario))->toThrow(ValidationException::class, 'Material insuficiente')
        ->and($segunda->fresh()->estado)->toBe(EstadoOrdenProduccion::Planificada)
        ->and(ReservaInventario::query()->where('orden_produccion_id', $segunda->id)->count())->toBe(0);

    $this->ordenes->iniciar($primera, $this->usuario);
    $tercera = $planificar();

    expect(MovimientoInventario::query()->where('origen_id', $segunda->id)->where('origen_type', $segunda->getMorphClass())->count())->toBe(0)
        ->and(app(ServicioInventario::class)->existenciaEnAlmacen($mundo['filamento'], $mundo['almacen']))->toBe('0.0000')
        ->and(ReservaInventario::query()->where('orden_produccion_id', $primera->id)->pluck('estado')->unique()->values()->all())->toBe([EstadoReservaInventario::Consumida])
        ->and(fn () => $this->ordenes->liberar($tercera, $this->usuario))->toThrow(ValidationException::class);
});

test('a machine under maintenance blocks starting and maintenance pauses orders in process', function () {
    $orden = $this->crear->paraStock($this->mundo['variante'], '2', $this->mundo['almacen'], $this->usuario);
    $this->ordenes->planificar($orden, $this->usuario);
    $this->ordenes->liberar($orden, $this->usuario);
    /** @var Maquina $maquina */
    $maquina = $this->mundo['maquina'];
    $mantenimientos = app(GestionarMantenimientos::class);
    $mantenimiento = $mantenimientos->programar($maquina, ['tipo' => 'correctivo', 'titulo' => 'Cambio de boquilla'], $this->usuario);
    $mantenimientos->iniciar($mantenimiento, $this->usuario);

    expect($maquina->fresh()->estado)->toBe(EstadoMaquina::EnMantenimiento)
        ->and(fn () => $this->ordenes->iniciar($orden, $this->usuario))->toThrow(ValidationException::class, 'no se puede iniciar')
        ->and(MovimientoInventario::query()->where('tipo', TipoMovimientoInventario::ConsumoProduccion)->count())->toBe(0);

    $mantenimientos->completar($mantenimiento, [], $this->usuario);
    $this->ordenes->iniciar($orden, $this->usuario);
    $segundo = $mantenimientos->programar($maquina, ['tipo' => 'correctivo', 'titulo' => 'Ruido en el eje'], $this->usuario);
    $mantenimientos->iniciar($segundo, $this->usuario);

    expect($orden->fresh()->estado)->toBe(EstadoOrdenProduccion::Pausada)
        ->and(fn () => $this->ordenes->reanudar($orden, $this->usuario))->toThrow(ValidationException::class);
});

test('variances against the frozen snapshot are exact with BCMath and rejected pieces go to scrap', function () {
    $orden = ordenEnProceso($this);
    $operacion = $this->mundo['version']->operaciones()->sole();
    $filamento = $orden->consumos()->first();
    $this->tiempos->registrar($orden, TipoTiempoProduccion::Maquina, now()->subMinutes(1900), now(), $this->usuario, $operacion);
    $this->tiempos->registrar($orden, TipoTiempoProduccion::ManoObra, now()->subMinutes(120), now(), $this->usuario, empleado: Empleado::factory()->create());
    TarifaCosteo::query()->create(['clave' => 'mano_obra_hora', 'valor' => '9000', 'vigente_desde' => now()]);

    $this->ordenes->enviarAControlCalidad($orden, '10', [$filamento->id => '1300'], $this->usuario);

    expect(fn () => $this->ordenes->terminar($orden, '9', $this->usuario))->toThrow(ValidationException::class);

    $this->ordenes->terminar($orden, '9', $this->usuario, 'Pieza deformada');
    $orden->refresh();
    $calculo = app(CostoRealOrdenProduccion::class)->calcular($orden);
    $merma = MovimientoInventario::query()->where('clave_idempotencia', "op:{$orden->id}:merma:1")->sole();

    expect($calculo['varianzas'])->toBe([
        'cantidad_material' => 14,
        'precio_material' => 0,
        'tiempo_maquina' => 565,
        'mano_obra' => -3000,
        'rendimiento' => 3617,
        'total' => 1196,
    ])
        ->and([$orden->costo_real_materiales_centavos, $orden->costo_real_empaque_centavos, $orden->costo_real_maquina_centavos, $orden->costo_real_mano_obra_centavos, $orden->costo_real_indirectos_centavos, $orden->costo_real_total_centavos])
        ->toBe([455, 8000, 10729, 12000, 2318, 33502])
        ->and([$orden->cantidad_aprobada, $orden->cantidad_rechazada])->toBe(['9.0000', '1.0000'])
        ->and($merma->tipo)->toBe(TipoMovimientoInventario::Merma)
        ->and($merma->costo_total_centavos)->toBe(-846)
        ->and($orden->costo_merma_centavos)->toBe(846)
        ->and(MovimientoInventario::query()->where('clave_idempotencia', "op:{$orden->id}:entrada")->sole()->costo_total_centavos)->toBe(8455);
});

test('cancelling in process requires the sensitive permission and turns consumption into scrap', function () {
    $orden = ordenEnProceso($this);
    $operador = personalProduccionCon(['produccion.ordenes.ejecutar', 'produccion.ordenes.cancelar']);
    $indicadores = app(IndicadoresFinancieros::class);
    $inventarioAntes = $indicadores->inventario();

    expect(fn () => $this->ordenes->cancelar($orden, 'Cliente desistió', $operador))->toThrow(ValidationException::class)
        ->and($indicadores->produccionEnProceso())->toBe(8441);

    $caja = $orden->consumos()->get()->last();
    $this->ordenes->cancelar($orden, 'Cliente desistió', $this->usuario, [$caja->id => '10']);
    $orden->refresh();

    expect($orden->estado)->toBe(EstadoOrdenProduccion::Cancelada)
        ->and($orden->costo_merma_centavos)->toBe(441)
        ->and((int) MovimientoInventario::query()->where('tipo', TipoMovimientoInventario::Merma)->sum('costo_total_centavos'))->toBe(-441)
        ->and($indicadores->produccionEnProceso())->toBe(0)
        ->and($indicadores->inventario() - $inventarioAntes)->toBe(-441)
        ->and(app(ServicioInventario::class)->existenciaEnAlmacen($this->mundo['caja'], $this->mundo['almacen']))->toBe('100.0000');
});

test('an order without stock-controlled variant or without active recipe cannot be created or planned', function () {
    $sinInventario = VarianteProducto::factory()->create(['producto_id' => $this->mundo['variante']->producto_id]);

    expect(fn () => $this->crear->paraStock($sinInventario, '1', $this->mundo['almacen'], $this->usuario))->toThrow(ValidationException::class);

    $orden = $this->crear->paraStock($this->mundo['variante'], '1', $this->mundo['almacen'], $this->usuario);
    app(GestionarVersionesReceta::class)->retirar($this->mundo['version'], $this->usuario);

    expect(fn () => $this->ordenes->planificar($orden, $this->usuario))->toThrow(ValidationException::class)
        ->and(fn () => $this->ordenes->terminar($orden, '1', $this->usuario))->toThrow(ValidationException::class)
        ->and(fn () => $orden->delete())->toThrow(LogicException::class);
});

test('machine depreciation is computed from usage hours and capped at the depreciable amount', function () {
    /** @var Maquina $maquina */
    $maquina = $this->mundo['maquina'];
    $usos = app(RegistrarUsoMaquina::class);
    $rango = RangoComercial::dias(now()->subYear()->toDateString(), now()->addDay()->toDateString());
    $usos->ejecutar($maquina, now()->subMinutes(6000), now());

    expect(app(IndicadoresFinancieros::class)->depreciacion($rango))->toBe(27000);

    $registro = $usos->ejecutar($maquina, now()->subMinutes(30), now());
    $usos->anular($registro, 'Duplicado', $this->usuario);
    $maquina->forceFill(['vida_util_horas' => '50'])->save();

    expect(app(IndicadoresFinancieros::class)->depreciacion($rango))->toBe(1_350_000)
        ->and(DB::table('documentos_saldo')->count())->toBe(0);
});

test('an order with active production orders cannot be cancelled alone; the ERP cancels both together', function () {
    $pedido = pedidoConfirmado($this->mundo, '2');
    $linea = $pedido->lineas()->sole();

    $this->actingAs($this->usuario)
        ->get(route('admin.comercial.pedidos.show', $pedido))
        ->assertInertia(fn ($pagina) => $pagina
            ->where('lineas.0.fabricable', true)
            ->where('lineas.0.ordenes_produccion', [])
            ->where('permisos.planificar_produccion', true));

    $this->actingAs($this->usuario)
        ->post(route('admin.produccion.ordenes.desde_linea', $linea))
        ->assertRedirect();
    $orden = OrdenProduccion::query()->where('linea_pedido_id', $linea->id)->sole();

    expect(fn () => app(GestionarPedidos::class)->cancelar($pedido, 'Prueba', $this->usuario))
        ->toThrow(ValidationException::class);

    $this->actingAs($this->usuario)
        ->get(route('admin.comercial.pedidos.show', $pedido))
        ->assertInertia(fn ($pagina) => $pagina->where('lineas.0.ordenes_produccion.0.folio', $orden->folio));

    $this->actingAs($this->usuario)
        ->post(route('admin.comercial.pedidos.cancelar', $pedido), ['motivo' => 'Cliente desistió', 'clave_idempotencia' => (string) Str::uuid()])
        ->assertSessionHasNoErrors();

    expect($pedido->fresh()->estado)->toBe(EstadoPedido::Cancelado)
        ->and($orden->fresh()->estado)->toBe(EstadoOrdenProduccion::Cancelada);
});
