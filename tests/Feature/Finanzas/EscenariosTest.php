<?php

use Illuminate\Support\Carbon;
use Tests\Feature\Finanzas\Escenarios;
use Tests\Feature\Finanzas\MundoFinanciero;

/*
| FINANCIAL_SCENARIOS §4 y §5. Cada escenario se ejecuta con las Actions reales, compara registros y deltas de
| `IndicadoresFinancieros` contra su tabla y termina verificando las invariantes globales (G2, G3, G4).
| Los escenarios de producción (E05, E07-B, E19-T2, E20, E21-B, E22, R11) usan las Actions de producción y maquinaria.
*/

afterEach(fn () => Carbon::setTestNow());

test('escenario financiero', function (string $escenario) {
    $mundo = MundoFinanciero::crear();

    Escenarios::ejecutar($escenario, $mundo);

    $mundo->verificarInvariantes();
})->with([
    'venta_pos_contado',
    'venta_en_linea_pagada_openpay',
    'pedido_con_anticipo',
    'pedido_con_saldo_pendiente',
    'entrega_posterior_al_cobro_cruza_periodo',
    'cancelacion_antes_del_cobro',
    'cancelacion_despues_del_cobro',
    'cancelacion_con_cargo',
    'reembolso_total_antes_del_reconocimiento',
    'reembolso_total_por_devolucion',
    'devolucion_no_revendible',
    'reembolso_parcial_bonificacion',
    'reembolso_parcial_antes_de_entregar',
    'orden_de_compra_sin_efecto_financiero',
    'recepcion_de_materiales',
    'pago_posterior_al_proveedor',
    'comision_openpay_al_conciliar',
    'liquidacion_openpay_a_banco',
    'transferencia_interna',
    'aportacion_de_capital',
    'prestamo_recepcion_intereses_y_abono',
    'compra_de_maquinaria',
    'merma_de_almacen',
    'pedido_pagado_antes_de_fabricar',
    'cancelacion_con_produccion_en_proceso',
    'compra_de_maquinaria_y_depreciacion',
    'consumo_de_inventario_en_produccion',
    'merma_de_almacen_y_de_produccion',
    'produccion_terminada',
    'costo_de_produccion_capitalizable',
]);

test('conciliación entre escenarios', function (array $cadena, array $esperado) {
    $mundo = MundoFinanciero::crear();
    $antes = $mundo->indicadores();

    foreach ($cadena as $escenario) {
        Escenarios::ejecutar($escenario, $mundo);
    }

    expect($mundo->delta($antes))->toBe($esperado);
    $mundo->verificarInvariantes();
})->with([
    'conciliacion_r1' => [['venta_pos_contado'], ['VN' => 100000, 'Cob' => 116000, 'Fop' => 116000, 'UB' => 60000, 'Inv' => -40000]],
    'conciliacion_r2' => [['pedido_con_saldo_pendiente'], ['VN' => 100000, 'Cob' => 116000, 'Fop' => 116000, 'UB' => 60000, 'Inv' => -40000]],
    'conciliacion_r3' => [['venta_en_linea_pagada_openpay'], ['VN' => 100000, 'Cob' => 116000, 'Fop' => 116000, 'UB' => 60000, 'Inv' => -40000]],
    'conciliacion_r4' => [['entrega_posterior_al_cobro_cruza_periodo'], ['VN' => 100000, 'Cob' => 116000, 'Fop' => 116000, 'UB' => 60000, 'Inv' => -40000]],
    'conciliacion_r5' => [['reembolso_total_por_devolucion'], []],
    'conciliacion_r6' => [['reembolso_total_antes_del_reconocimiento'], []],
    'conciliacion_r7' => [['reembolso_parcial_bonificacion'], ['VN' => 70000, 'Cob' => 81200, 'Fop' => 81200, 'UB' => 30000, 'Inv' => -40000]],
    'conciliacion_r8' => [['reembolso_parcial_antes_de_entregar'], ['VN' => 70000, 'Cob' => 81200, 'Fop' => 81200, 'UB' => 30000, 'Inv' => -40000]],
    'conciliacion_r9' => [['liquidacion_openpay_a_banco'], ['VN' => 100000, 'Cob' => 116000, 'Fop' => 111808, 'UB' => 60000, 'GO' => 3614, 'Inv' => -40000]],
    'conciliacion_r10' => [['pago_posterior_al_proveedor'], ['Fop' => -406000, 'Inv' => 350000]],
    'conciliacion_r11' => [['consumo_de_inventario_en_produccion', 'produccion_terminada'], []],
    'conciliacion_r12' => [['transferencia_interna'], []],
]);
