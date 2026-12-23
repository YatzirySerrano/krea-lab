<?php

namespace App\Services\Comercial;

/**
 * Salida del motor de promociones. `descuentosPorLinea` (indice → centavos) es lo que se suma al descuento de cada
 * línea antes de calcular importes; nunca excede el importe de la línea.
 */
final readonly class ResultadoPromocion
{
    /**
     * @param  list<DescuentoAplicado>  $aplicadas
     * @param  list<PromocionRechazada>  $rechazadas
     * @param  array<int, int>  $descuentosPorLinea
     */
    public function __construct(
        public array $aplicadas,
        public array $rechazadas,
        public array $descuentosPorLinea,
        public int $descuentoTotalCentavos,
    ) {}

    public function descuentoDeLinea(int $indice): int
    {
        return $this->descuentosPorLinea[$indice] ?? 0;
    }
}
