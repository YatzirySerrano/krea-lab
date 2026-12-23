<?php

namespace App\Enums;

use App\Enums\Concerns\OpcionesEnum;

/**
 * Origen de la orden de producción (PRODUCTION.md §1). El origen `muestra` (consumo a gasto) aún no se implementa.
 */
enum OrigenOrdenProduccion: string
{
    use OpcionesEnum;

    case LineaPedido = 'linea_pedido';
    case Stock = 'stock';
    case Retrabajo = 'retrabajo';

    public function etiqueta(): string
    {
        return match ($this) {
            self::LineaPedido => 'Pedido de cliente',
            self::Stock => 'Para inventario',
            self::Retrabajo => 'Retrabajo',
        };
    }
}
