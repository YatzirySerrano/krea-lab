<?php

namespace App\Enums;

use App\Enums\Concerns\OpcionesEnum;

/**
 * Tipo de resultado de una categoría financiera (FINANCIAL_RULES §2.3). Solo ingreso, costo, gasto operativo y gasto financiero entran al estado de resultados.
 */
enum TipoResultado: string
{
    use OpcionesEnum;

    case Ingreso = 'ingreso';
    case Costo = 'costo';
    case GastoOperativo = 'gasto_operativo';
    case GastoFinanciero = 'gasto_financiero';
    case Inventario = 'inventario';
    case ActivoFijo = 'activo_fijo';
    case Pasivo = 'pasivo';
    case Capital = 'capital';
    case Neutro = 'neutro';

    public function etiqueta(): string
    {
        return match ($this) {
            self::Ingreso => 'Ingreso',
            self::Costo => 'Costo',
            self::GastoOperativo => 'Gasto operativo',
            self::GastoFinanciero => 'Gasto financiero',
            self::Inventario => 'Inventario',
            self::ActivoFijo => 'Activo fijo',
            self::Pasivo => 'Pasivo',
            self::Capital => 'Capital',
            self::Neutro => 'Neutro',
        };
    }

    public function entraAResultados(): bool
    {
        return in_array($this, [self::Ingreso, self::Costo, self::GastoOperativo, self::GastoFinanciero], true);
    }

    /**
     * Tipos que se registran como documento por pagar desde la pantalla de gastos y compras.
     *
     * @return list<self>
     */
    public static function registrablesComoGasto(): array
    {
        return [self::GastoOperativo, self::GastoFinanciero, self::Inventario, self::ActivoFijo];
    }
}
