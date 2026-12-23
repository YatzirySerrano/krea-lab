<?php

namespace App\Services\Pagos;

/**
 * Reembolso aplicado por la pasarela a un cargo con tarjeta.
 */
final readonly class ResultadoReembolso
{
    public function __construct(
        public string $idReembolsoPasarela,
        public string $idCargoPasarela,
        public int $montoCentavos,
        public string $estado,
    ) {}
}
