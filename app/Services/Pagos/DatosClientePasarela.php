<?php

namespace App\Services\Pagos;

/**
 * Datos del comprador que exige la pasarela en cargos a nivel comercio (objeto `customer`).
 */
final readonly class DatosClientePasarela
{
    public function __construct(
        public string $nombre,
        public string $apellidos,
        public string $correo,
        public ?string $telefono = null,
    ) {}

    /**
     * Separa un nombre completo en nombre y apellidos (la pasarela pide ambos campos).
     */
    public static function desdeNombreCompleto(string $nombreCompleto, string $correo, ?string $telefono = null): self
    {
        $partes = preg_split('/\s+/', trim($nombreCompleto)) ?: [];
        $nombre = array_shift($partes) ?? '';

        return new self($nombre !== '' ? $nombre : $nombreCompleto, implode(' ', $partes), $correo, $telefono);
    }
}
