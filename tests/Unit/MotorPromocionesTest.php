<?php

use App\Enums\AlcancePromocion;
use App\Enums\CanalPedido;
use App\Enums\TipoDescuentoPromocion;
use App\Services\Comercial\ContextoPromocion;
use App\Services\Comercial\LineaPromocion;
use App\Services\Comercial\MotorPromociones;
use App\Services\Comercial\PromocionEvaluable;
use App\Services\Comercial\ResultadoPromocion;
use Carbon\CarbonImmutable;

/*
| Motor de promociones puro: tabla de casos límite (importes ilustrativos en centavos).
*/

function instanteMotor(): CarbonImmutable
{
    return CarbonImmutable::parse('2026-12-15 20:00:00', 'UTC');
}

/**
 * @param  array<string, mixed>  $datos
 */
function promocionMotor(int $id, array $datos = []): PromocionEvaluable
{
    return new PromocionEvaluable(...[
        'id' => $id,
        'nombre' => "P{$id}",
        'tipoDescuento' => TipoDescuentoPromocion::Porcentaje,
        'alcance' => AlcancePromocion::Pedido,
        'iniciaEn' => instanteMotor()->subDay(),
        'canales' => [CanalPedido::PuntoVenta, CanalPedido::TiendaEnLinea],
        'porcentaje' => '10',
        ...$datos,
    ]);
}

/**
 * @param  list<PromocionEvaluable>  $promociones
 * @param  list<LineaPromocion>|null  $lineas
 */
function evaluarMotor(array $promociones, ?array $lineas = null, ?int $cliente = null, CanalPedido $canal = CanalPedido::PuntoVenta): ResultadoPromocion
{
    $lineas ??= [new LineaPromocion(0, 10000, productoId: 1, categoriaId: 10, coleccionIds: [100]), new LineaPromocion(1, 5000, productoId: 2, categoriaId: 20)];

    return (new MotorPromociones)->evaluar(new ContextoPromocion($canal, instanteMotor(), $lineas, $promociones, $cliente));
}

test('discounts are computed, rounded half up once per promotion and never exceed the line amounts', function (array $promociones, ?array $lineas, array $porLinea, int $total) {
    $resultado = evaluarMotor($promociones, $lineas);

    expect($resultado->descuentosPorLinea)->toBe($porLinea)
        ->and($resultado->descuentoTotalCentavos)->toBe($total)
        ->and(array_sum($resultado->descuentosPorLinea))->toBe($total);
})->with([
    'porcentaje sobre todo' => [[promocionMotor(1)], null, [0 => 1000, 1 => 500], 1500],
    'porcentaje con medio centavo (half-up)' => [[promocionMotor(1, ['porcentaje' => '12.5'])], [new LineaPromocion(0, 333)], [0 => 42], 42],
    'reparto por residuo mayor suma exacto' => [[promocionMotor(1, ['tipoDescuento' => TipoDescuentoPromocion::MontoFijo, 'porcentaje' => null, 'montoCentavos' => 100])], [new LineaPromocion(0, 1000), new LineaPromocion(1, 1000), new LineaPromocion(2, 1000)], [0 => 34, 1 => 33, 2 => 33], 100],
    'monto fijo mayor que la compra se limita (sin negativos)' => [[promocionMotor(1, ['tipoDescuento' => TipoDescuentoPromocion::MontoFijo, 'porcentaje' => null, 'montoCentavos' => 999999])], null, [0 => 10000, 1 => 5000], 15000],
    'cien por ciento deja cero, no negativo' => [[promocionMotor(1, ['porcentaje' => '100'])], null, [0 => 10000, 1 => 5000], 15000],
    'por producto solo afecta su línea' => [[promocionMotor(1, ['alcance' => AlcancePromocion::Productos, 'objetivoIds' => [2], 'porcentaje' => '20'])], null, [0 => 0, 1 => 1000], 1000],
    'por categoría' => [[promocionMotor(1, ['alcance' => AlcancePromocion::Categorias, 'objetivoIds' => [10]])], null, [0 => 1000, 1 => 0], 1000],
    'por colección' => [[promocionMotor(1, ['alcance' => AlcancePromocion::Colecciones, 'objetivoIds' => [100]])], null, [0 => 1000, 1 => 0], 1000],
    'acumulables en cascada sobre el restante' => [[
        promocionMotor(1, ['acumulable' => true, 'prioridad' => 10, 'porcentaje' => '50']),
        promocionMotor(2, ['acumulable' => true, 'prioridad' => 5, 'tipoDescuento' => TipoDescuentoPromocion::MontoFijo, 'porcentaje' => null, 'montoCentavos' => 9000]),
    ], null, [0 => 10000, 1 => 5000], 15000],
    'no acumulable gana si da más que las acumulables' => [[
        promocionMotor(1, ['acumulable' => true, 'porcentaje' => '5']),
        promocionMotor(2, ['acumulable' => true, 'porcentaje' => '5']),
        promocionMotor(3, ['porcentaje' => '15']),
    ], null, [0 => 1500, 1 => 750], 2250],
    'acumulables ganan el empate' => [[
        promocionMotor(1, ['acumulable' => true, 'tipoDescuento' => TipoDescuentoPromocion::MontoFijo, 'porcentaje' => null, 'montoCentavos' => 1500]),
        promocionMotor(2, ['tipoDescuento' => TipoDescuentoPromocion::MontoFijo, 'porcentaje' => null, 'montoCentavos' => 1500]),
    ], null, [0 => 1000, 1 => 500], 1500],
    'solo la mejor de dos no acumulables' => [[promocionMotor(1, ['porcentaje' => '10']), promocionMotor(2, ['porcentaje' => '20'])], null, [0 => 2000, 1 => 1000], 3000],
]);

test('ineligible promotions are rejected with a reason', function (PromocionEvaluable $promocion, string $motivo, ?int $cliente) {
    $resultado = evaluarMotor([$promocion], cliente: $cliente);

    expect($resultado->descuentoTotalCentavos)->toBe(0)
        ->and($resultado->aplicadas)->toBe([])
        ->and($resultado->rechazadas)->toHaveCount(1)
        ->and($resultado->rechazadas[0]->motivo)->toContain($motivo);
})->with([
    'otro canal' => [promocionMotor(1, ['canales' => [CanalPedido::TiendaEnLinea]]), 'canal', null],
    'aún no inicia' => [promocionMotor(1, ['iniciaEn' => instanteMotor()->addSecond()]), 'aún no inicia', null],
    'termina justo ahora (fin exclusivo)' => [promocionMotor(1, ['terminaEn' => instanteMotor()]), 'ya terminó', null],
    'requiere cupón' => [promocionMotor(1, ['requiereCupon' => true]), 'cupón', null],
    'cupón agotado' => [promocionMotor(1, ['requiereCupon' => true, 'cuponId' => 5, 'codigoCupon' => 'X', 'usosRestantes' => 0]), 'agotaron', null],
    'límite por cliente sin cliente' => [promocionMotor(1, ['limitaPorCliente' => true]), 'identificar al cliente', null],
    'límite por cliente alcanzado' => [promocionMotor(1, ['limitaPorCliente' => true, 'usosRestantesCliente' => 0]), 'límite de usos', 7],
    'mínimo de compra' => [promocionMotor(1, ['minimoCompraCentavos' => 15001]), 'mínimo de $150.01', null],
    'sin líneas elegibles' => [promocionMotor(1, ['alcance' => AlcancePromocion::Productos, 'objetivoIds' => [99]]), 'Ninguna línea', null],
    'porcentaje mayor que cien' => [promocionMotor(1, ['porcentaje' => '100.01']), 'Porcentaje inválido', null],
]);

test('the minimum purchase is met exactly at the threshold and the start instant is inclusive', function () {
    $resultado = evaluarMotor([promocionMotor(1, ['minimoCompraCentavos' => 15000, 'iniciaEn' => instanteMotor()])]);

    expect($resultado->descuentoTotalCentavos)->toBe(1500);
});

test('the losing promotion of a non stackable choice is reported', function () {
    $resultado = evaluarMotor([promocionMotor(1, ['porcentaje' => '10']), promocionMotor(2, ['porcentaje' => '20'])]);

    expect($resultado->aplicadas)->toHaveCount(1)
        ->and($resultado->aplicadas[0]->promocionId)->toBe(2)
        ->and($resultado->rechazadas[0]->promocionId)->toBe(1)
        ->and($resultado->rechazadas[0]->motivo)->toContain('acumulable');
});

test('the same input always yields the same output', function () {
    $promociones = [promocionMotor(1, ['acumulable' => true, 'porcentaje' => '33.33']), promocionMotor(2, ['acumulable' => true, 'porcentaje' => '7'])];
    $lineas = [new LineaPromocion(0, 9999), new LineaPromocion(1, 1), new LineaPromocion(2, 4321)];

    expect(evaluarMotor($promociones, $lineas))->toEqual(evaluarMotor($promociones, $lineas));
});
