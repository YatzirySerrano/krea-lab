<?php

namespace App\Services\Pagos;

/**
 * Cargo con token de Openpay.js. El servidor nunca recibe datos de la tarjeta: solo el token de un solo uso y el
 * identificador de sesión del dispositivo (antifraude).
 */
final readonly class SolicitudCargoTarjeta
{
    public function __construct(
        public string $ordenId,
        public int $montoCentavos,
        public string $descripcion,
        public string $tokenId,
        public string $idSesionDispositivo,
        public DatosClientePasarela $cliente,
        public string $ipCliente,
        public bool $usar3ds = false,
        public ?string $urlRegreso = null,
    ) {}
}
