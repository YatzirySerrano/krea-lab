<?php

require_once __DIR__.'/Ayudantes.php';

use App\Enums\ClaveTarifaCosteo;
use App\Enums\EstadoVersionReceta;
use App\Models\RegistroAuditoria;
use App\Models\TarifaCosteo;
use App\Services\Costeo\TarifasVigentes;
use Inertia\Testing\AssertableInertia as Assert;

test('rates start empty and a new validity closes the previous one without editing its value', function () {
    $tarifista = personalProduccionCon(['produccion.costos.consultar', 'produccion.tarifas.editar']);
    expect(TarifaCosteo::query()->count())->toBe(0);

    $this->actingAs($tarifista)->post(route('admin.produccion.tarifas.store'), ['clave' => 'mano_obra_hora', 'valor' => '60'])->assertSessionHasNoErrors();
    $primera = TarifaCosteo::query()->sole();

    $this->travel(1)->hours();
    $this->actingAs($tarifista)->post(route('admin.produccion.tarifas.store'), ['clave' => 'mano_obra_hora', 'valor' => '75.5'])->assertSessionHasNoErrors();

    $primera->refresh();
    expect($primera->valor)->toBe('6000.000000')
        ->and($primera->vigente_hasta)->not->toBeNull()
        ->and(TarifasVigentes::en(now())->valor(ClaveTarifaCosteo::ManoObraHora))->toBe('7550.000000')
        ->and(TarifasVigentes::en($primera->vigente_desde)->valor(ClaveTarifaCosteo::ManoObraHora))->toBe('6000.000000')
        ->and(fn () => $primera->update(['valor' => '1']))->toThrow(LogicException::class);
});

test('retroactive validities and edits without permission are rejected', function () {
    $this->actingAs(personalProduccionCon(['produccion.costos.consultar']))
        ->post(route('admin.produccion.tarifas.store'), ['clave' => 'energia_kwh', 'valor' => '3'])
        ->assertForbidden();

    $this->actingAs(personalProduccionCon(['produccion.tarifas.editar']))
        ->post(route('admin.produccion.tarifas.store'), ['clave' => 'energia_kwh', 'valor' => '3', 'vigente_desde' => now()->subDays(3)->toDateString()])
        ->assertSessionHasNoErrors();

    expect(TarifaCosteo::query()->sole()->vigente_desde->greaterThan(now()->subMinute()))->toBeTrue();
});

test('rate values are audited under a cost key so the audit viewer hides them', function () {
    $this->actingAs(personalProduccionCon(['produccion.tarifas.editar']))
        ->post(route('admin.produccion.tarifas.store'), ['clave' => 'indirectos_porcentaje', 'valor' => '10']);

    $registro = RegistroAuditoria::query()->where('modulo', 'produccion')->where('entidad_tipo', (new TarifaCosteo)->getMorphClass())->sole();

    expect($registro->valores_nuevos)->toHaveKey('valor_costo')->not->toHaveKey('valor');
});

test('the costing screen shows cost, price, margin and markup only with the costs permission', function () {
    $escenario = escenarioEjemploCosteo();
    $version = $escenario['version'];
    $version->forceFill(['estado' => EstadoVersionReceta::Activa, 'vigente_desde' => now()])->save();
    $variante = $version->receta->producto->variantes()->create(['sku' => 'LLV-001', 'precio_centavos' => 10000, 'es_predeterminada' => true]);

    $this->actingAs(personalProduccionCon(['produccion.costos.consultar']))
        ->get(route('admin.produccion.costeo.show', ['receta' => $version->receta_id, 'margen_objetivo' => '40']))
        ->assertOk()
        ->assertInertia(fn (Assert $pagina) => $pagina
            ->component('admin/produccion/costeo/Detalle')
            ->where('resultado.totales.total', 3616)
            ->where('variantes.0.id', $variante->id)
            ->where('variantes.0.precio_centavos', 10000)
            ->where('variantes.0.margen', '63.840000')
            ->where('sugerido.desde_margen', 6027));

    expect($variante->fresh()?->precio_centavos)->toBe(10000);

    $this->actingAs(personalProduccionCon(['produccion.recetas.consultar']))
        ->get(route('admin.produccion.costeo.index'))
        ->assertForbidden();
});
