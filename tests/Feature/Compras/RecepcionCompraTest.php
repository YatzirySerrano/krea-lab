<?php

use App\Actions\Compras\GestionarOrdenesCompra;
use App\Actions\Compras\RegistrarRecepcionCompra;
use App\Actions\Finanzas\CancelarDocumentoSaldo;
use App\Actions\Finanzas\RegistrarDocumentoCompra;
use App\Enums\EstadoDocumentoSaldo;
use App\Enums\EstadoOrdenCompra;
use App\Enums\NaturalezaDocumento;
use App\Models\Almacen;
use App\Models\DocumentoSaldo;
use App\Models\Impuesto;
use App\Models\Material;
use App\Models\MovimientoInventario;
use App\Models\OrdenCompra;
use App\Models\Proveedor;
use App\Models\User;
use Illuminate\Validation\ValidationException;

beforeEach(function () {
    $this->actor = User::factory()->conRol('administrador')->create();
    $this->almacen = Almacen::factory()->create();
    $this->proveedor = Proveedor::factory()->create();
    $this->material = Material::factory()->create();
    $this->ordenes = app(GestionarOrdenesCompra::class);
    $this->recepciones = app(RegistrarRecepcionCompra::class);
});

function ordenDePrueba(object $contexto, string $cantidad = '1000', string $costo = '35'): OrdenCompra
{
    return $contexto->ordenes->crear([
        'proveedor_id' => $contexto->proveedor->id,
        'almacen_id' => $contexto->almacen->id,
        'fecha_emision' => '2026-12-02',
        'lineas' => [[
            'articulo_inventario_id' => $contexto->material->articulo_inventario_id,
            'cantidad' => $cantidad,
            'costo_unitario' => $costo,
            'impuesto_id' => Impuesto::factory()->create()->id,
        ]],
    ], $contexto->actor);
}

test('purchase order totals are computed on the server with consecutive folios', function () {
    $orden = ordenDePrueba($this, '1000', '35.5');
    $otra = ordenDePrueba($this);

    expect($orden->subtotal_centavos)->toBe(35500)
        ->and($orden->impuestos_centavos)->toBe(5680)
        ->and($orden->total_centavos)->toBe(41180)
        ->and($orden->folio)->toBe('OC-000001')
        ->and($otra->folio)->toBe('OC-000002');
});

test('partial and final receptions create inventory entries at real acquisition cost', function () {
    $orden = ordenDePrueba($this);
    $this->ordenes->enviar($orden);
    $linea = $orden->lineas()->sole();

    $this->recepciones->ejecutar($orden, [['linea_orden_compra_id' => $linea->id, 'cantidad' => '400', 'costo_unitario' => '36']], $this->almacen, '2026-12-03', $this->actor);

    expect($orden->fresh()->estado)->toBe(EstadoOrdenCompra::RecibidaParcial);

    $this->recepciones->ejecutar($orden, [['linea_orden_compra_id' => $linea->id, 'cantidad' => '600']], $this->almacen, '2026-12-04', $this->actor);

    expect($orden->fresh()->estado)->toBe(EstadoOrdenCompra::Recibida)
        ->and(MovimientoInventario::query()->count())->toBe(2)
        ->and($this->material->articulo->fresh()->costo_promedio)->toBe('35.400000');
});

test('each reception creates its payable in the same transaction, once', function () {
    $orden = ordenDePrueba($this);
    $this->ordenes->enviar($orden);
    $linea = $orden->lineas()->sole();

    $recepcion = $this->recepciones->ejecutar($orden, [['linea_orden_compra_id' => $linea->id, 'cantidad' => '400', 'costo_unitario' => '36']], $this->almacen, '2026-12-03', $this->actor);
    $documento = DocumentoSaldo::query()->sole();

    expect($documento->naturaleza)->toBe(NaturalezaDocumento::PorPagar)
        ->and($documento->origen_id)->toBe($recepcion->id)
        ->and([$documento->subtotal_centavos, $documento->impuesto_centavos, $documento->total_centavos])->toBe([14400, 2304, 16704])
        ->and(app(RegistrarDocumentoCompra::class)->ejecutar($recepcion, $this->actor)->id)->toBe($documento->id)
        ->and(DocumentoSaldo::query()->count())->toBe(1);

    expect(fn () => $this->recepciones->ejecutar($orden, [['linea_orden_compra_id' => $linea->id, 'cantidad' => '601']], $this->almacen, '2026-12-04', $this->actor))
        ->toThrow(ValidationException::class);

    expect(DocumentoSaldo::query()->count())->toBe(1);
});

test('receiving more than pending is rejected without side effects', function () {
    $orden = ordenDePrueba($this, '10');
    $this->ordenes->enviar($orden);

    expect(fn () => $this->recepciones->ejecutar($orden, [['linea_orden_compra_id' => $orden->lineas()->sole()->id, 'cantidad' => '11']], $this->almacen, '2026-12-03', $this->actor))
        ->toThrow(ValidationException::class);

    expect(MovimientoInventario::query()->count())->toBe(0)
        ->and($orden->fresh()->recepciones()->count())->toBe(0);
});

test('draft orders cannot be received and received orders cannot be cancelled', function () {
    $orden = ordenDePrueba($this);

    expect(fn () => $this->recepciones->ejecutar($orden, [['linea_orden_compra_id' => $orden->lineas()->sole()->id, 'cantidad' => '1']], $this->almacen, '2026-12-03', $this->actor))
        ->toThrow(ValidationException::class);

    $this->ordenes->enviar($orden);
    $this->recepciones->ejecutar($orden, [['linea_orden_compra_id' => $orden->lineas()->sole()->id, 'cantidad' => '1']], $this->almacen, '2026-12-03', $this->actor);

    expect(fn () => $this->ordenes->cancelar($orden->fresh(), 'Ya no se requiere'))->toThrow(ValidationException::class);
});

test('the payable of a purchase reception cannot be cancelled while its inventory stays', function () {
    $orden = ordenDePrueba($this);
    $this->ordenes->enviar($orden);
    $this->recepciones->ejecutar($orden, [['linea_orden_compra_id' => $orden->lineas()->sole()->id, 'cantidad' => '10']], $this->almacen, '2026-12-03', $this->actor);
    $documento = DocumentoSaldo::query()->sole();

    $this->actingAs($this->actor)->get(route('admin.finanzas.documentos.show', $documento))
        ->assertInertia(fn ($pagina) => $pagina->where('permisos.cancelar', false));

    $this->actingAs($this->actor)->post(route('admin.finanzas.documentos.cancelar', $documento), ['motivo' => 'Error de captura'])
        ->assertForbidden();

    expect(fn () => app(CancelarDocumentoSaldo::class)->ejecutar($documento, 'Error de captura', $this->actor))
        ->toThrow(ValidationException::class);

    expect($documento->fresh()->estado)->toBe(EstadoDocumentoSaldo::Pendiente)
        ->and(DocumentoSaldo::query()->count())->toBe(1);
});
