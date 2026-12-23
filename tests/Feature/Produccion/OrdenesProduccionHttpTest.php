<?php

require_once __DIR__.'/Ayudantes.php';

use App\Actions\Produccion\CrearOrdenProduccion;
use App\Actions\Produccion\GestionarOrdenesProduccion;
use App\Enums\EstadoOrdenProduccion;
use App\Models\Empleado;
use App\Models\OrdenProduccion;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->mundo = mundoProduccion();
    $this->usuario = $this->mundo['usuario'];
});

function ordenPlanificada(array $mundo, string $cantidad = '2'): OrdenProduccion
{
    $orden = app(CrearOrdenProduccion::class)->paraStock($mundo['variante'], $cantidad, $mundo['almacen'], $mundo['usuario']);

    return app(GestionarOrdenesProduccion::class)->planificar($orden, $mundo['usuario']);
}

test('the full cycle runs over HTTP with backend authorization at every step', function () {
    $this->actingAs($this->usuario)->post(route('admin.produccion.ordenes.store'), [
        'variante_producto_id' => $this->mundo['variante']->id,
        'almacen_id' => $this->mundo['almacen']->id,
        'cantidad' => '2',
        'prioridad' => 1,
    ])->assertSessionHasNoErrors();

    $orden = OrdenProduccion::query()->sole();
    $operacion = $this->mundo['version']->operaciones()->sole();
    $empleado = Empleado::factory()->create();

    foreach (['planificar', 'liberar', 'iniciar'] as $accion) {
        $this->actingAs($this->usuario)->post(route("admin.produccion.ordenes.{$accion}", $orden))->assertSessionHasNoErrors();
    }

    $this->actingAs($this->usuario)->post(route('admin.produccion.tiempos.store', $orden), ['tipo' => 'maquina', 'minutos' => 360, 'operacion_receta_id' => $operacion->id])->assertSessionHasNoErrors();
    $this->actingAs($this->usuario)->post(route('admin.produccion.tiempos.store', $orden), ['tipo' => 'mano_obra', 'minutos' => 30, 'empleado_id' => $empleado->id])->assertSessionHasNoErrors();
    $this->actingAs($this->usuario)->post(route('admin.produccion.ordenes.calidad', $orden), ['cantidad_producida' => '2'])->assertSessionHasNoErrors();
    $this->actingAs($this->usuario)->post(route('admin.produccion.ordenes.terminar', $orden), ['cantidad_aprobada' => '2'])->assertSessionHasNoErrors();

    expect($orden->fresh()->estado)->toBe(EstadoOrdenProduccion::Terminada)
        ->and($orden->tiempos()->count())->toBe(2);

    $this->actingAs($this->usuario)->get(route('admin.produccion.ordenes.show', $orden))
        ->assertInertia(fn (Assert $pagina) => $pagina->component('admin/produccion/ordenes/Detalle')
            ->where('orden.estado', 'terminada')
            ->where('costos.real.materiales', $orden->fresh()->costo_real_materiales_centavos)
            ->has('costos.varianzas.total')
            ->has('consumos.0.costo_total_centavos'));
});

test('costs are hidden from production staff without the cost permission and the workshop sheet never shows them', function () {
    $orden = ordenPlanificada($this->mundo);
    $operador = personalProduccionCon(['produccion.ordenes.consultar', 'produccion.ordenes.ejecutar']);

    $this->actingAs($operador)->get(route('admin.produccion.ordenes.show', $orden))
        ->assertInertia(fn (Assert $pagina) => $pagina->component('admin/produccion/ordenes/Detalle')
            ->where('costos', null)
            ->where('permisos.verCostos', false)
            ->missing('consumos.0.costo_total_centavos')
            ->missing('consumos.0.costo_unitario'));

    $this->actingAs($operador)->get(route('admin.produccion.ordenes.index'))
        ->assertInertia(fn (Assert $pagina) => $pagina->where('ordenes.data.0.costo_real_total_centavos', null));

    $this->actingAs($this->usuario)->get(route('admin.produccion.ordenes.hoja', $orden))
        ->assertInertia(fn (Assert $pagina) => $pagina->component('admin/produccion/ordenes/HojaTrabajo')
            ->missing('costos')
            ->missing('consumos.0.costo_total_centavos')
            ->has('operaciones', 1));
});

test('actions require their own permission on the server', function () {
    $orden = ordenPlanificada($this->mundo);
    $consulta = personalProduccionCon(['produccion.ordenes.consultar']);
    $operador = personalProduccionCon(['produccion.ordenes.consultar', 'produccion.ordenes.ejecutar', 'produccion.ordenes.cancelar']);

    $this->actingAs($consulta)->post(route('admin.produccion.ordenes.liberar', $orden))->assertForbidden();
    $this->actingAs($consulta)->post(route('admin.produccion.ordenes.store'), ['variante_producto_id' => $this->mundo['variante']->id, 'almacen_id' => $this->mundo['almacen']->id, 'cantidad' => '1'])->assertForbidden();
    $this->actingAs($consulta)->post(route('admin.produccion.ordenes.cancelar', $orden), ['motivo' => 'Sin uso'])->assertForbidden();

    app(GestionarOrdenesProduccion::class)->liberar($orden, $this->usuario);
    $this->actingAs($consulta)->post(route('admin.produccion.ordenes.iniciar', $orden))->assertForbidden();
    $this->actingAs($operador)->post(route('admin.produccion.ordenes.iniciar', $orden))->assertSessionHasNoErrors();

    $this->actingAs($operador)->post(route('admin.produccion.ordenes.cancelar', $orden), ['motivo' => 'Cliente desistió'])->assertSessionHasErrors();

    expect($orden->fresh()->estado)->toBe(EstadoOrdenProduccion::EnProceso);

    $this->actingAs(personalProduccionCon([]))->get(route('admin.produccion.tablero'))->assertForbidden();
});

test('the board groups the queue by state and shows busy and unavailable machines', function () {
    $orden = ordenPlanificada($this->mundo);
    app(GestionarOrdenesProduccion::class)->liberar($orden, $this->usuario);
    app(GestionarOrdenesProduccion::class)->iniciar($orden, $this->usuario);

    $this->actingAs($this->usuario)->get(route('admin.produccion.tablero'))
        ->assertInertia(fn (Assert $pagina) => $pagina->component('admin/produccion/Tablero')
            ->where('columnas.3.estado', 'en_proceso')
            ->where('columnas.3.ordenes.0.folio', $orden->folio)
            ->where('maquinas.0.orden_en_proceso', $orden->folio));

    $this->actingAs($this->usuario)->get(route('admin.produccion.taller'))
        ->assertInertia(fn (Assert $pagina) => $pagina->component('admin/produccion/Taller')
            ->where('ordenes.0.folio', $orden->folio)
            ->missing('ordenes.0.costo_real_total_centavos')
            ->where('puedeEjecutar', true));
});
