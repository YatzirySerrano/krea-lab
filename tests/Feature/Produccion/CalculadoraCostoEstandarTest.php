<?php

require_once __DIR__.'/Ayudantes.php';

use App\Enums\ClaveTarifaCosteo;
use App\Models\TarifaCosteo;
use App\Models\UnidadMedida;
use App\Services\Costeo\CalculadoraCostoEstandar;
use App\Services\Costeo\CalculadoraPrecio;

test('the standard cost reproduces the PRODUCTION.md example to the centavo, rounding only component totals', function () {
    $resultado = app(CalculadoraCostoEstandar::class)->calcular(escenarioEjemploCosteo()['version']);

    expect($resultado->completo)->toBeTrue()
        ->and($resultado->faltantes)->toBe([])
        ->and($resultado->totales)->toBe([
            'materiales' => 44,
            'insumos' => 0,
            'empaque' => 800,
            'maquina' => 1016,
            'mano_obra' => 1500,
            'indirectos' => 256,
            'otros' => 0,
            'total' => 3616,
            'capitalizable' => 844,
            'no_capitalizable' => 2772,
        ])
        ->and($resultado->importesSinRedondear['materiales'])->toBe('44.10000000')
        ->and($resultado->importesSinRedondear['maquina'])->toBe('1016.40000000')
        ->and($resultado->importesSinRedondear['indirectos'])->toBe('256.05000000')
        ->and($resultado->operaciones[0]['tarifa_maquina_centavos_por_hora'])->toBe([
            'depreciacion' => '270.00000000',
            'energia' => '28.80000000',
            'operativo' => '40.00000000',
            'total' => '338.80000000',
        ])
        ->and($resultado->costoUnitarioCentavos)->toBe('3616.000000');
});

test('machine time, labor and overhead never enter the capitalizable (inventory) cost', function () {
    $resultado = app(CalculadoraCostoEstandar::class)->calcular(escenarioEjemploCosteo()['version']);

    expect($resultado->totales['capitalizable'] ?? null)->toBe(44 + 800)
        ->and(($resultado->totales['capitalizable'] ?? 0) + ($resultado->totales['no_capitalizable'] ?? 0))->toBe($resultado->totalCentavos());
});

test('missing rates are reported instead of calculating with zeros', function () {
    $escenario = escenarioEjemploCosteo(conTarifas: false);
    $escenario['filamento']->forceFill(['costo_promedio' => '0'])->save();

    $resultado = app(CalculadoraCostoEstandar::class)->calcular($escenario['version']->fresh() ?? $escenario['version']);

    expect($resultado->completo)->toBeFalse()
        ->and($resultado->totales)->toBeNull()
        ->and($resultado->costoUnitarioCentavos)->toBeNull()
        ->and(implode(' ', $resultado->faltantes))
        ->toContain('energía eléctrica')
        ->toContain('mano de obra')
        ->toContain('indirectos')
        ->toContain('no tiene costo promedio');
});

test('a snapshot keeps its value when rates change later and costing at the original date reproduces it', function () {
    $escenario = escenarioEjemploCosteo();
    $calculadora = app(CalculadoraCostoEstandar::class);
    $instante = now();
    $instantanea = json_decode((string) json_encode($calculadora->calcular($escenario['version'], '1', $instante)->toArray()), true);

    $this->travel(1)->hours();
    TarifaCosteo::query()->where('clave', ClaveTarifaCosteo::ManoObraHora->value)->firstOrFail()->forceFill(['vigente_hasta' => now()])->save();
    TarifaCosteo::query()->create(['clave' => ClaveTarifaCosteo::ManoObraHora, 'valor' => '9000', 'vigente_desde' => now()]);

    expect($instantanea['totales']['total'])->toBe(3616)
        ->and($calculadora->calcular($escenario['version'], '1', $instante)->totalCentavos())->toBe(3616)
        ->and($calculadora->calcular($escenario['version'])->totalCentavos())->toBe(3616 + 750 + 75);
});

test('component quantities are converted to the article unit and batches round up', function () {
    $escenario = escenarioEjemploCosteo();
    $kilo = UnidadMedida::query()->firstOrCreate(['clave' => 'kg'], ['nombre' => 'Kilogramo', 'magnitud' => 'masa', 'factor_base' => '1000']);
    $componente = $escenario['version']->componentes()->where('tipo', 'material')->firstOrFail();
    $componente->update(['cantidad' => '0.12', 'unidad_medida_id' => $kilo->id]);
    $escenario['version']->operaciones()->firstOrFail()->update(['unidades_por_lote' => '2']);

    $resultado = app(CalculadoraCostoEstandar::class)->calcular($escenario['version']->fresh() ?? $escenario['version'], '3');

    expect($resultado->importesSinRedondear['materiales'])->toBe('132.30000000')
        ->and($resultado->operaciones[0]['lotes'])->toBe('2')
        ->and($resultado->importesSinRedondear['maquina'])->toBe('2032.80000000');
});

test('margin, markup and suggested prices follow FINANCIAL_RULES §8 and round up to the commercial multiple', function () {
    $precios = app(CalculadoraPrecio::class);

    expect($precios->margen(10000, 6000))->toBe('40.000000')
        ->and($precios->markup(10000, 6000))->toBe('66.666666')
        ->and($precios->precioDesdeMargen(6000, '40'))->toBe(10000)
        ->and($precios->precioDesdeMarkup(6000, '40'))->toBe(8400)
        ->and($precios->precioDesdeMargen(6001, '40', 100))->toBe(10100)
        ->and($precios->precioNeto(11600, true, '0.160000'))->toBe(10000)
        ->and($precios->comisionEstimada(10000, '2.9', '250'))->toBe(540);
});
