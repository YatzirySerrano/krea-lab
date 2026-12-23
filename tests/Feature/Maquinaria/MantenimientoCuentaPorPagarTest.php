<?php

require_once __DIR__.'/Ayudantes.php';

use App\Enums\EstadoDocumentoSaldo;
use App\Enums\NaturalezaDocumento;
use App\Models\CategoriaFinanciera;
use App\Models\DocumentoSaldo;
use App\Models\Empleado;
use App\Models\MantenimientoMaquina;
use App\Models\Maquina;

beforeEach(function () {
    $this->tecnico = personalMaquinariaCon(['maquinaria.maquinas.consultar', 'maquinaria.maquinas.administrar', 'maquinaria.mantenimientos.consultar', 'maquinaria.mantenimientos.registrar']);
    $this->tecnicoConFinanzas = personalMaquinariaCon(['maquinaria.mantenimientos.consultar', 'maquinaria.mantenimientos.registrar', 'finanzas.gastos.registrar']);
    $this->maquina = Maquina::factory()->create();
});

function mantenimientoEnProceso(object $prueba): MantenimientoMaquina
{
    $prueba->actingAs($prueba->tecnico)->post(route('admin.maquinaria.mantenimientos.store', $prueba->maquina), ['tipo' => 'correctivo', 'titulo' => 'Cambio de boquilla']);
    $mantenimiento = MantenimientoMaquina::query()->latest('id')->firstOrFail();
    $prueba->actingAs($prueba->tecnico)->post(route('admin.maquinaria.mantenimientos.iniciar', $mantenimiento));

    return $mantenimiento;
}

test('completing a maintenance with service cost can create its payable once, only with the finance permission', function () {
    $mantenimiento = mantenimientoEnProceso($this);
    $categoria = CategoriaFinanciera::sistema('gastos_operativos');
    $datos = ['costo_servicio' => '350.00', 'proveedor_servicio' => 'Taller Norte', 'cuenta_por_pagar' => true, 'categoria_financiera_id' => $categoria->id, 'impuesto' => '56.00'];

    $this->actingAs($this->tecnico)->post(route('admin.maquinaria.mantenimientos.completar', $mantenimiento), $datos)->assertForbidden();

    $this->actingAs($this->tecnicoConFinanzas)->post(route('admin.maquinaria.mantenimientos.completar', $mantenimiento), $datos)->assertSessionHasNoErrors();
    $documento = DocumentoSaldo::query()->sole();

    expect($documento->naturaleza)->toBe(NaturalezaDocumento::PorPagar)
        ->and([$documento->subtotal_centavos, $documento->impuesto_centavos, $documento->total_centavos])->toBe([35000, 5600, 40600])
        ->and($documento->estado)->toBe(EstadoDocumentoSaldo::Pendiente)
        ->and($mantenimiento->fresh()->documento_saldo_id)->toBe($documento->id);

    $this->actingAs($this->tecnicoConFinanzas)->post(route('admin.maquinaria.mantenimientos.cuenta_por_pagar', $mantenimiento), ['categoria_financiera_id' => $categoria->id])->assertSessionHasNoErrors();

    expect(DocumentoSaldo::query()->count())->toBe(1);
});

test('a completed maintenance without payable can register it later and one without service cost cannot', function () {
    $mantenimiento = mantenimientoEnProceso($this);
    $categoria = CategoriaFinanciera::sistema('gastos_operativos');
    $this->actingAs($this->tecnico)->post(route('admin.maquinaria.mantenimientos.completar', $mantenimiento), ['costo_servicio' => '100'])->assertSessionHasNoErrors();

    expect(DocumentoSaldo::query()->count())->toBe(0);

    $this->actingAs($this->tecnico)->post(route('admin.maquinaria.mantenimientos.cuenta_por_pagar', $mantenimiento), ['categoria_financiera_id' => $categoria->id])->assertForbidden();
    $this->actingAs($this->tecnicoConFinanzas)->post(route('admin.maquinaria.mantenimientos.cuenta_por_pagar', $mantenimiento), ['categoria_financiera_id' => $categoria->id])->assertSessionHasNoErrors();

    expect(DocumentoSaldo::query()->sole()->total_centavos)->toBe(10000);

    $sinCosto = mantenimientoEnProceso($this);
    $this->actingAs($this->tecnico)->post(route('admin.maquinaria.mantenimientos.completar', $sinCosto), [])->assertSessionHasNoErrors();
    $this->actingAs($this->tecnicoConFinanzas)->post(route('admin.maquinaria.mantenimientos.cuenta_por_pagar', $sinCosto), ['categoria_financiera_id' => $categoria->id])->assertSessionHasErrors('costo_servicio_centavos');
});

test('a machine stores its responsible employee', function () {
    $empleado = Empleado::factory()->create();

    $this->actingAs($this->tecnico)->put(route('admin.maquinaria.maquinas.update', $this->maquina), [
        'codigo' => $this->maquina->codigo, 'nombre' => $this->maquina->nombre, 'tipo_maquina_id' => $this->maquina->tipo_maquina_id, 'empleado_id' => $empleado->id,
    ])->assertSessionHasNoErrors();

    expect($this->maquina->fresh()->empleadoResponsable?->id)->toBe($empleado->id);
});
