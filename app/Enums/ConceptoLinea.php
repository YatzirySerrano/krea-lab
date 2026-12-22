<?php

namespace App\Enums;

use App\Enums\Concerns\OpcionesEnum;

/**
 * Concepto de una línea comercial. El envío cobrado es ingreso separado (FINANCIAL_RULES §6).
 */
enum ConceptoLinea: string
{
    use OpcionesEnum;

    case Producto = 'producto';
    case Servicio = 'servicio';
    case Envio = 'envio';
    case CargoCancelacion = 'cargo_cancelacion';

    public function etiqueta(): string
    {
        return match ($this) {
            self::Producto => 'Producto',
            self::Servicio => 'Servicio',
            self::Envio => 'Envío',
            self::CargoCancelacion => 'Cargo por cancelación',
        };
    }
}
