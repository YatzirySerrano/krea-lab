<?php

require_once __DIR__.'/Ayudantes.php';

use App\Enums\EstadoMantenimiento;
use App\Enums\EstadoMaquina;
use App\Enums\TipoDocumentoMaquina;
use App\Models\DocumentoMaquina;
use App\Models\MantenimientoMaquina;
use App\Models\Maquina;
use App\Models\RegistroAuditoria;
use App\Models\TipoMaquina;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->administrador = personalMaquinariaCon(['maquinaria.maquinas.consultar', 'maquinaria.maquinas.administrar', 'maquinaria.mantenimientos.consultar', 'maquinaria.mantenimientos.registrar']);
    $this->tipo = TipoMaquina::factory()->create();
});

test('a machine is registered with costs in centavos and starts operational', function () {
    $this->actingAs($this->administrador)
        ->post(route('admin.maquinaria.maquinas.store'), [
            'codigo' => 'fdm-01', 'nombre' => 'Impresora 1', 'tipo_maquina_id' => $this->tipo->id,
            'costo_adquisicion' => '15000.50', 'valor_residual' => '1500', 'vida_util_horas' => '5000',
            'potencia_watts' => '120', 'factor_uso_potencia' => '0.8', 'costo_operativo_por_hora' => '0.4', 'horometro_inicial_horas' => '12.5',
        ])
        ->assertSessionHasNoErrors();

    $maquina = Maquina::query()->sole();

    expect($maquina->codigo)->toBe('FDM-01')
        ->and($maquina->costo_adquisicion_centavos)->toBe(1_500_050)
        ->and($maquina->valor_residual_centavos)->toBe(150_000)
        ->and($maquina->costo_operativo_centavos_por_hora)->toBe('40.000000')
        ->and($maquina->horometro_horas)->toBe('12.5000')
        ->and($maquina->estado)->toBe(EstadoMaquina::Operativa)
        ->and($maquina->estaDisponible())->toBeTrue();
});

test('read-only users cannot register machines and do not see acquisition costs', function () {
    $lector = personalMaquinariaCon(['maquinaria.maquinas.consultar']);
    $maquina = Maquina::factory()->conDatosDeCosteo()->create();

    $this->actingAs($lector)->post(route('admin.maquinaria.maquinas.store'), ['codigo' => 'X', 'nombre' => 'X', 'tipo_maquina_id' => $this->tipo->id])->assertForbidden();

    $this->actingAs($lector)->get(route('admin.maquinaria.maquinas.show', $maquina))
        ->assertOk()
        ->assertInertia(fn (Assert $pagina) => $pagina
            ->component('admin/maquinaria/maquinas/Detalle')
            ->where('maquina.costo_adquisicion_centavos', null)
            ->where('maquina.depreciacion_por_hora', null)
            ->where('mantenimientos', null));
});

test('state changes require a reason, are audited and a decommissioned machine is final', function () {
    $maquina = Maquina::factory()->create();

    $this->actingAs($this->administrador)->patch(route('admin.maquinaria.maquinas.estado', $maquina), ['estado' => 'fuera_de_servicio'])->assertSessionHasErrors('motivo');
    $this->actingAs($this->administrador)->patch(route('admin.maquinaria.maquinas.estado', $maquina), ['estado' => 'fuera_de_servicio', 'motivo' => 'Boquilla dañada'])->assertSessionHasNoErrors();

    expect($maquina->fresh()?->estaDisponible())->toBeFalse()
        ->and(RegistroAuditoria::query()->where('accion', 'cambiar_estado')->sole()->motivo)->toBe('Boquilla dañada');

    $this->actingAs($this->administrador)->patch(route('admin.maquinaria.maquinas.estado', $maquina), ['estado' => 'baja', 'motivo' => 'Fin de vida útil'])->assertSessionHasNoErrors();
    $this->actingAs($this->administrador)->patch(route('admin.maquinaria.maquinas.estado', $maquina), ['estado' => 'operativa', 'motivo' => 'Reactivar'])->assertSessionHasErrors('estado');

    expect($maquina->fresh()?->estado)->toBe(EstadoMaquina::Baja);
});

test('starting maintenance makes the machine unavailable and completing restores it', function () {
    $maquina = Maquina::factory()->create();

    $this->actingAs($this->administrador)->post(route('admin.maquinaria.mantenimientos.store', $maquina), ['tipo' => 'preventivo', 'titulo' => 'Limpieza'])->assertSessionHasNoErrors();
    $mantenimiento = MantenimientoMaquina::query()->sole();

    $this->actingAs($this->administrador)->post(route('admin.maquinaria.mantenimientos.iniciar', $mantenimiento))->assertSessionHasNoErrors();
    expect($maquina->fresh()?->estado)->toBe(EstadoMaquina::EnMantenimiento)
        ->and($maquina->fresh()?->estaDisponible())->toBeFalse()
        ->and(Maquina::query()->disponibles()->count())->toBe(0);

    $this->actingAs($this->administrador)->patch(route('admin.maquinaria.maquinas.estado', $maquina), ['estado' => 'operativa', 'motivo' => 'Prisa'])->assertSessionHasErrors('estado');

    $this->actingAs($this->administrador)->post(route('admin.maquinaria.mantenimientos.completar', $mantenimiento), ['costo_servicio' => '350.00', 'notas' => 'Listo'])->assertSessionHasNoErrors();

    expect($mantenimiento->fresh()?->estado)->toBe(EstadoMantenimiento::Completado)
        ->and($mantenimiento->fresh()?->costo_servicio_centavos)->toBe(35_000)
        ->and($maquina->fresh()?->estado)->toBe(EstadoMaquina::Operativa);

    $this->actingAs($this->administrador)->post(route('admin.maquinaria.mantenimientos.cancelar', $mantenimiento), ['motivo' => 'Error'])->assertSessionHasErrors('estado');
});

test('an incident that stops the machine is a corrective maintenance and closing it brings the machine back', function () {
    $maquina = Maquina::factory()->create();

    $this->actingAs($this->administrador)->post(route('admin.maquinaria.incidencias.store', $maquina), ['titulo' => 'Atasco de extrusor', 'deja_fuera_servicio' => true])->assertSessionHasNoErrors();
    $incidencia = MantenimientoMaquina::query()->sole();

    expect($incidencia->es_incidencia)->toBeTrue()
        ->and($incidencia->tipo->value)->toBe('correctivo')
        ->and($maquina->fresh()?->estado)->toBe(EstadoMaquina::FueraDeServicio);

    $this->actingAs($this->administrador)->post(route('admin.maquinaria.mantenimientos.cancelar', $incidencia), ['motivo' => 'Falsa alarma'])->assertSessionHasNoErrors();

    expect($maquina->fresh()?->estado)->toBe(EstadoMaquina::Operativa);
});

test('machine documents are private and invoices are only downloadable with document management', function () {
    Storage::fake('local');
    $maquina = Maquina::factory()->create();
    $gestor = personalMaquinariaCon(['maquinaria.maquinas.consultar', 'maquinaria.documentos.gestionar']);

    $this->actingAs($gestor)->post(route('admin.maquinaria.documentos.store', $maquina), ['tipo' => 'factura', 'archivo' => UploadedFile::fake()->create('factura.pdf', 20, 'application/pdf')])->assertSessionHasNoErrors();
    $this->actingAs($gestor)->post(route('admin.maquinaria.documentos.store', $maquina), ['tipo' => 'manual', 'archivo' => UploadedFile::fake()->create('manual.pdf', 20, 'application/pdf')])->assertSessionHasNoErrors();

    $factura = DocumentoMaquina::query()->where('tipo', TipoDocumentoMaquina::Factura->value)->sole();
    $manual = DocumentoMaquina::query()->where('tipo', TipoDocumentoMaquina::Manual->value)->sole();
    Storage::disk('local')->assertExists($factura->ruta);

    $lector = personalMaquinariaCon(['maquinaria.maquinas.consultar']);
    $this->actingAs($lector)->get(route('admin.maquinaria.documentos.descargar', $factura))->assertForbidden();
    $this->actingAs($lector)->get(route('admin.maquinaria.documentos.descargar', $manual))->assertOk();
    $this->actingAs($gestor)->get(route('admin.maquinaria.documentos.descargar', $factura))->assertOk();
    $this->actingAs($lector)->post(route('admin.maquinaria.documentos.store', $maquina), ['tipo' => 'manual', 'archivo' => UploadedFile::fake()->create('otro.pdf', 5)])->assertForbidden();

    $this->actingAs($gestor)->delete(route('admin.maquinaria.documentos.destroy', $factura))->assertRedirect();
    Storage::disk('local')->assertMissing($factura->ruta);
});

test('machine types are administrable and spare parts can be linked to inventory items', function () {
    $this->actingAs($this->administrador)->post(route('admin.maquinaria.tipos.store'), ['nombre' => 'Cortadora de vinil'])->assertSessionHasNoErrors();
    expect(TipoMaquina::query()->where('clave', 'cortadora_de_vinil')->exists())->toBeTrue();

    $maquina = Maquina::factory()->create();
    $this->actingAs($this->administrador)->post(route('admin.maquinaria.refacciones.store', $maquina), ['tipo' => 'refaccion', 'nombre' => 'Boquilla 0.4'])->assertSessionHasNoErrors();
    $refaccion = $maquina->refacciones()->sole();

    $otra = Maquina::factory()->create();
    $this->actingAs($this->administrador)->put(route('admin.maquinaria.refacciones.update', [$otra, $refaccion]), ['tipo' => 'refaccion', 'nombre' => 'X'])->assertNotFound();
});
