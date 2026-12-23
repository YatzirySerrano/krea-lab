<?php

namespace App\Services\Comercial;

/**
 * Línea que el motor de promociones evalúa. `importeCentavos` es el importe en términos del precio de lista
 * (con impuesto si el producto lo incluye) menos el descuento manual de la línea, igual que los descuentos que
 * recibe `CalcularImportesPedido`.
 */
final readonly class LineaPromocion
{
    /**
     * @param  list<int>  $coleccionIds
     */
    public function __construct(
        public int $indice,
        public int $importeCentavos,
        public ?int $productoId = null,
        public ?int $categoriaId = null,
        public array $coleccionIds = [],
    ) {}
}
