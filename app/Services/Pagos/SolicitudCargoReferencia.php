<?php

namespace App\Services\Pagos;

use Carbon\CarbonInterface;

/**
 * Cargo por referencia: pago en tienda (Paynet) o transferencia SPEI.
 */
final readonly class SolicitudCargoReferencia
{
    public function __construct(
        public string $ordenId,
        public int $montoCentavos,
        public string $descripcion,
        public DatosClientePasarela $cliente,
        public string $ipCliente,
        public ?CarbonInterface $venceEn = null,
    ) {}
}
