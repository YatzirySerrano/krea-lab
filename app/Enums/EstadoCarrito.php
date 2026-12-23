<?php

namespace App\Enums;

use App\Enums\Concerns\OpcionesEnum;

/**
 * Estado de un carrito de la tienda.
 */
enum EstadoCarrito: string
{
    use OpcionesEnum;

    case Activo = 'activo';
    case Fusionado = 'fusionado';
    case Convertido = 'convertido';
    case Abandonado = 'abandonado';

    public function etiqueta(): string
    {
        return match ($this) {
            self::Activo => 'Activo',
            self::Fusionado => 'Fusionado con la cuenta',
            self::Convertido => 'Convertido en pedido',
            self::Abandonado => 'Abandonado',
        };
    }
}
