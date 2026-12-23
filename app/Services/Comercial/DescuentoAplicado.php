<?php

namespace App\Services\Comercial;

/**
 * Promoción aplicada: descuento total y su reparto por línea (`indice` → centavos; Σ = total).
 */
final readonly class DescuentoAplicado
{
    /**
     * @param  array<int, int>  $porLinea
     */
    public function __construct(
        public int $promocionId,
        public string $nombre,
        public int $descuentoCentavos,
        public array $porLinea,
        public ?int $cuponId = null,
        public ?string $codigoCupon = null,
    ) {}
}
