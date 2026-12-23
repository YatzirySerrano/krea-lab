<?php

namespace App\Services\Pagos;

use RuntimeException;

/**
 * Error devuelto por la pasarela o de comunicación con ella. El mensaje nunca contiene llaves ni datos de tarjeta.
 * `recuperable` = no se sabe si el cargo se creó (timeout, red, 1000/1004): se consulta por `order_id` antes de
 * reintentar.
 */
class ErrorPasarela extends RuntimeException
{
    public function __construct(
        string $mensaje,
        public readonly ?string $codigoError = null,
        public readonly ?int $codigoHttp = null,
        public readonly ?string $idPeticion = null,
        public readonly bool $recuperable = false,
    ) {
        parent::__construct($mensaje);
    }

    /**
     * Mensaje genérico para el cliente; el detalle técnico queda en el intento (código y id de petición).
     */
    public function mensajeParaCliente(): string
    {
        return match (true) {
            in_array($this->codigoError, ['3001', '3002', '3003', '3004', '3005', '3009', '3010', '3011', '3012'], true) => 'El banco o el sistema antifraude no autorizó el cargo. Intenta con otra tarjeta u otro método de pago.',
            in_array($this->codigoError, ['2004', '2005', '2006'], true) => 'Revisa los datos de la tarjeta e inténtalo de nuevo.',
            default => 'No pudimos procesar el pago en este momento. Inténtalo de nuevo en unos minutos.',
        };
    }
}
