<?php

namespace App\Services\Comercial;

/**
 * Promoción candidata que no se aplicó, con el motivo legible para el cajero o el cliente.
 */
final readonly class PromocionRechazada
{
    public function __construct(
        public int $promocionId,
        public string $nombre,
        public string $motivo,
        public ?string $codigoCupon = null,
    ) {}
}
