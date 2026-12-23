<?php

namespace App\Enums;

use App\Enums\Concerns\OpcionesEnum;

/**
 * Tipo de método de envío. Solo la paquetería requiere dirección, zona y tarifa; recoger en tienda no tiene costo.
 */
enum TipoMetodoEnvio: string
{
    use OpcionesEnum;

    case Paqueteria = 'paqueteria';
    case RecogerEnTienda = 'recoger_en_tienda';

    public function etiqueta(): string
    {
        return match ($this) {
            self::Paqueteria => 'Envío a domicilio',
            self::RecogerEnTienda => 'Recoger en tienda',
        };
    }

    public function requiereDireccion(): bool
    {
        return $this === self::Paqueteria;
    }
}
