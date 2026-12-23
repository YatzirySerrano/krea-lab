<?php

use App\Actions\Compras\GestionarOrdenesCompra;
use App\Actions\Compras\RegistrarRecepcionCompra;
use App\Actions\Finanzas\AsegurarPeriodoAbierto;
use App\Enums\EstadoPeriodoFinanciero;
use App\Models\Almacen;
use App\Models\DocumentoSaldo;
use App\Models\Impuesto;
use App\Models\Material;
use App\Models\MovimientoInventario;
use App\Models\OrdenCompra;
use App\Models\Proveedor;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;

/*
| Una recepción fechada en otro mes registra la entrada de inventario y la cuenta por pagar en el mismo periodo.
*/

beforeEach(function () {
    $this->actor = User::factory()->conRol('administrador')->create();
    $this->almacen = Almacen::factory()->create();
    $this->material = Material::factory()->create();
    $this->mesAnterior = CarbonImmutable::now('America/Mexico_City')->startOfMonth()->subMonth()->addDays(9);
});

function ordenEnviadaDePrueba(object $contexto): OrdenCompra
{
    $ordenes = app(GestionarOrdenesCompra::class);
    $orden = $ordenes->crear([
        'proveedor_id' => Proveedor::factory()->create()->id,
        'almacen_id' => $contexto->almacen->id,
        'fecha_emision' => $contexto->mesAnterior->toDateString(),
        'lineas' => [[
            'articulo_inventario_id' => $contexto->material->articulo_inventario_id,
            'cantidad' => '10',
            'costo_unitario' => '35',
            'impuesto_id' => Impuesto::factory()->create()->id,
        ]],
    ], $contexto->actor);
    $ordenes->enviar($orden);

    return $orden;
}

test('a reception dated in an earlier open period books inventory and the payable in that period', function () {
    $orden = ordenEnviadaDePrueba($this);
    $periodo = app(AsegurarPeriodoAbierto::class)->ejecutar($this->mesAnterior->setTime(12, 0)->utc());

    $recepcion = app(RegistrarRecepcionCompra::class)->ejecutar($orden, [['linea_orden_compra_id' => $orden->lineas()->sole()->id, 'cantidad' => '4']], $this->almacen, $this->mesAnterior->toDateString(), $this->actor);

    $movimiento = MovimientoInventario::query()->sole();
    expect($movimiento->periodo_financiero_id)->toBe($periodo->id)
        ->and(DocumentoSaldo::query()->where('origen_id', $recepcion->id)->sole()->periodo_financiero_id)->toBe($periodo->id)
        ->and($movimiento->created_at->setTimezone('America/Mexico_City')->toDateString())->toBe($this->mesAnterior->toDateString());
});

test('a reception dated in a closed period is rejected without moving inventory', function () {
    $orden = ordenEnviadaDePrueba($this);
    app(AsegurarPeriodoAbierto::class)->ejecutar($this->mesAnterior->setTime(12, 0)->utc())
        ->forceFill(['estado' => EstadoPeriodoFinanciero::Cerrado, 'cerrado_en' => now()])->save();

    expect(fn () => app(RegistrarRecepcionCompra::class)->ejecutar($orden, [['linea_orden_compra_id' => $orden->lineas()->sole()->id, 'cantidad' => '4']], $this->almacen, $this->mesAnterior->toDateString(), $this->actor))
        ->toThrow(ValidationException::class, 'está cerrado')
        ->and(MovimientoInventario::query()->count())->toBe(0);
});
