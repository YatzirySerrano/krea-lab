<?php

namespace App\Actions\Finanzas;

use App\Enums\TipoMovimientoFinanciero;
use App\Models\CategoriaFinanciera;
use App\Models\CuentaFinanciera;
use App\Models\MovimientoFinanciero;
use App\Models\Pago;
use App\Models\PeriodoFinanciero;
use App\Models\TransferenciaInterna;
use App\Models\User;
use Carbon\CarbonInterface;

/**
 * Único escritor del libro `movimientos_financieros`. Solo lo invocan las Actions de pagos y transferencias,
 * dentro de su transacción. Un pago produce un movimiento; una transferencia, dos (único por origen y tipo).
 */
class RegistrarMovimientoFinanciero
{
    public function ejecutar(
        Pago|TransferenciaInterna $origen,
        CuentaFinanciera $cuenta,
        TipoMovimientoFinanciero $tipo,
        int $montoCentavos,
        CarbonInterface $fecha,
        CategoriaFinanciera $categoria,
        PeriodoFinanciero $periodo,
        ?MovimientoFinanciero $revierteA = null,
        ?User $usuario = null,
    ): MovimientoFinanciero {
        return MovimientoFinanciero::query()->forceCreate([
            'cuenta_financiera_id' => $cuenta->id,
            'tipo' => $tipo,
            'monto_centavos' => $montoCentavos,
            'fecha_movimiento' => $fecha,
            'origen_type' => $origen->getMorphClass(),
            'origen_id' => $origen->getKey(),
            'categoria_financiera_id' => $categoria->id,
            'periodo_financiero_id' => $periodo->id,
            'revierte_a_id' => $revierteA?->id,
            'creado_por' => $usuario?->id,
        ]);
    }
}
